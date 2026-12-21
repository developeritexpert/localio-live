<?php

namespace App\Services;

use App\Http\Controllers\Admin\ContentGenerationController;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class BusinessImportQueue
{
    public function enqueue(array $items, int $userId, ?int $category, bool $update, array $invalidLines = []): int
    {
        $payload = [$userId, $category, $update, $items];
        if ($invalidLines) {
            $payload[] = $invalidLines;
        }
        $key = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function () use ($items, $userId, $category, $update, $key, $invalidLines) {
                $skipped = count($invalidLines);
                $examples = array_map(fn ($line) => "JSONL line {$line} (invalid business object)", array_slice($invalidLines, 0, 10));
                $id = DB::table('business_imports')->insertGetId([
                    'user_id' => $userId, 'category_id' => $category, 'update_existing' => $update,
                    'active_key' => $key, 'total' => count($items) + $skipped,
                    'processed' => $skipped, 'skipped' => $skipped,
                    'skip_examples' => $examples ? json_encode($examples, JSON_THROW_ON_ERROR) : null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach (array_chunk($items, 10) as $chunk) {
                    DB::table('business_import_chunks')->insert([
                        'import_id' => $id, 'payload' => json_encode($chunk, JSON_THROW_ON_ERROR),
                    ]);
                }
                return $id;
            });
        } catch (QueryException $exception) {
            // Simultaneous submissions share the active import.
            $id = DB::table('business_imports')->where('active_key', $key)->value('id');
            if (!$id) {
                throw $exception;
            }
            return $id;
        }
    }

    public function runNext(ContentGenerationController $controller): bool
    {
        $query = DB::table('business_imports')->where('status', 'queued')->orderBy('id');
        $id = $query->value('id');
        if (!$id) {
            return false;
        }

        // Persist attempts outside the transaction to bound retries after worker crashes.
        $job = DB::table('business_imports')->where('id', $id);
        $job->increment('attempts', 1, ['updated_at' => now()]);
        try {
            DB::transaction(function () use ($job, $id, $controller) {
                $row = (clone $job)->lockForUpdate()->first();
                if ($row->attempts > 3) {
                    throw new \RuntimeException('Worker restart limit reached.');
                }
                $chunk = DB::table('business_import_chunks')->where('import_id', $id)->orderBy('id')->first();
                if (!$chunk) {
                    throw new \RuntimeException('Missing business import chunk.');
                }
                $items = json_decode($chunk->payload, true, 512, JSON_THROW_ON_ERROR);
                $result = $controller->importBusinessRows($items, $row->category_id,
                    (bool) $row->update_existing, $row->user_id, $row->processed);
                $handled = $result['createdCount'] + $result['updatedCount'] + $result['skippedCount'];
                if ($handled < 1 || $handled > count($items)) {
                    throw new \RuntimeException('Invalid business import progress.');
                }
                $processed = $row->processed + $handled;
                $examples = array_merge(json_decode($row->skip_examples ?? '[]', true), $result['skippedBusinesses']);
                $done = $processed === (int) $row->total;
                $job->update([
                    'processed' => $processed, 'attempts' => 0, 'updated_at' => now(),
                    'status' => $done ? 'completed' : 'queued',
                    'active_key' => $done ? null : $row->active_key,
                    'created' => $row->created + $result['createdCount'],
                    'updated' => $row->updated + $result['updatedCount'],
                    'skipped' => $row->skipped + $result['skippedCount'],
                    'skip_examples' => json_encode(array_slice($examples, 0, 10), JSON_THROW_ON_ERROR),
                ]);
                $pending = DB::table('business_import_chunks')->where('id', $chunk->id);
                if ($handled < count($items)) {
                    $pending->update(['payload' => json_encode(array_slice($items, $handled), JSON_THROW_ON_ERROR)]);
                } else {
                    $pending->delete();
                }
            });
        } catch (\Throwable $e) {
            Log::error('Business import chunk rolled back', ['import_id' => $id, 'exception' => $e]);
            if ($job->value('attempts') >= 3) {
                $job->update(['status' => 'failed', 'active_key' => null, 'updated_at' => now()]);
            }
        }
        return true;
    }
}
