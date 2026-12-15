<?php

namespace Tests\Feature;

use App\Http\Middleware\AdminCheck;
use App\Models\AiBatchJob;
use App\Models\AiContentQueue;
use App\Models\Business;
use App\Models\BusinessTranslation;
use App\Models\User;
use App\Services\BatchZipImportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class BatchJobsZipTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([AdminCheck::class]);
        $admin = User::where('user_type', 'admin')->first() ?? User::first();
        if ($admin) {
            $this->actingAs($admin)->withSession(['admin_2fa_verified' => true]);
        }
    }

    public function test_pending_download_excludes_processing_and_uses_two_phase_export_confirmation(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $biz = Business::create([
            'status'               => 0,
            'created_by'           => auth()->id() ?? 1,
            'active_all_countries' => 1,
        ]);
        BusinessTranslation::create([
            'business_id' => $biz->id,
            'lang_id'     => 1,
            'name'        => 'QA Batch Biz ' . $uid,
            'slug'        => 'qa-batch-biz-' . strtolower($uid),
            'status'      => 0,
        ]);

        $pendingBefore = AiBatchJob::where('provider', 'manual')->where('status', 'pending')->whereNull('exported_at')->count();
        $processingBefore = AiBatchJob::where('status', 'processing')->count();

        $pendingJob = AiBatchJob::create([
            'provider'     => 'manual',
            'batch_id'     => 'BATCH-MANUAL-PEND' . $uid,
            'prompt_type'  => 'short_description',
            'status'       => 'pending',
            'submitted_at' => now(),
            'total_items'  => 1,
        ]);
        $pendingUnsavedJob = AiBatchJob::create([
            'provider'     => 'manual',
            'batch_id'     => 'BATCH-MANUAL-UNSAV' . $uid,
            'prompt_type'  => 'short_description',
            'status'       => 'pending',
            'submitted_at' => now(),
            'total_items'  => 1,
        ]);
        $processingJob = AiBatchJob::create([
            'provider'     => 'manual',
            'batch_id'     => 'BATCH-MANUAL-PROC' . $uid,
            'prompt_type'  => 'short_description',
            'status'       => 'processing',
            'submitted_at' => now(),
            'total_items'  => 1,
        ]);

        foreach ([$pendingJob, $pendingUnsavedJob, $processingJob] as $j) {
            AiContentQueue::create([
                'batch_job_id'      => $j->id,
                'resource_type'     => 'business',
                'resource_id'       => $biz->id,
                'content_field'     => 'short_description',
                'openai_request_id' => "biz_{$biz->id}_short_description",
                'status'            => 'pending',
            ]);
        }

        // Index page reports separated pending (unexported) vs processing counts
        $indexRes = $this->get(route('content-gen.batch-jobs', ['tab' => 'pending']));
        $indexRes->assertStatus(200);
        $indexRes->assertViewHas('onlyPendingCount', $pendingBefore + 2);
        $indexRes->assertViewHas('processingCount', $processingBefore + 1);

        // Requesting bulk payloads for pending excludes processingJob AND keeps pending jobs pending until confirmed
        $payloadRes = $this->get(route('content-gen.batch-jobs.bulk-payloads', ['status' => 'pending']));
        $payloadRes->assertStatus(200);
        $batchIds = collect($payloadRes->json('items'))->pluck('batch_id')->all();
        $this->assertContains($pendingJob->batch_id, $batchIds);
        $this->assertContains($pendingUnsavedJob->batch_id, $batchIds);
        $this->assertNotContains($processingJob->batch_id, $batchIds);
        $exportToken = $payloadRes->json('export_token');
        $this->assertNotEmpty($exportToken);

        // Before confirmation, status remains pending & exported_at remains null (safe if browser crashes/cancels)
        $pendingJob->refresh();
        $pendingUnsavedJob->refresh();
        $this->assertSame('pending', $pendingJob->status);
        $this->assertNull($pendingJob->exported_at);
        $this->assertSame($exportToken, $pendingJob->last_export_token);

        // Partial confirmation marks ONLY the confirmed job as exported + processing; unsaved stays pending
        $confRes = $this->postJson(route('content-gen.batch-jobs.confirm-export'), [
            'export_token' => $exportToken,
            'job_ids'      => [$pendingJob->id],
        ]);
        $confRes->assertOk()->assertJsonPath('confirmed_count', 1);

        $pendingJob->refresh();
        $pendingUnsavedJob->refresh();
        $this->assertSame('processing', $pendingJob->status);
        $this->assertNotNull($pendingJob->exported_at);
        $this->assertSame(1, (int) $pendingJob->export_count);
        $this->assertSame('pending', $pendingUnsavedJob->status);
        $this->assertNull($pendingUnsavedJob->exported_at);

        // Dismissing clears unconfirmed token on unsaved job without hiding it from Download All Pending
        $this->postJson(route('content-gen.batch-jobs.dismiss-export'), [
            'export_token' => $exportToken,
        ])->assertOk();
        $pendingUnsavedJob->refresh();
        $this->assertNull($pendingUnsavedJob->last_export_token);

        // Next Download All Pending excludes pendingJob (already exported) and processingJob, includes pendingUnsavedJob
        $nextPendingRes = $this->get(route('content-gen.batch-jobs.bulk-payloads', ['status' => 'pending']));
        $nextIds = collect($nextPendingRes->json('items'))->pluck('batch_id')->all();
        $this->assertNotContains($pendingJob->batch_id, $nextIds);
        $this->assertNotContains($processingJob->batch_id, $nextIds);
        $this->assertContains($pendingUnsavedJob->batch_id, $nextIds);

        // Download All Jobs (status=all) includes ALL of them regardless of export state
        $allRes = $this->get(route('content-gen.batch-jobs.bulk-payloads', ['status' => 'all']));
        $allIds = collect($allRes->json('items'))->pluck('batch_id')->all();
        $this->assertContains($pendingJob->batch_id, $allIds);
        $this->assertContains($pendingUnsavedJob->batch_id, $allIds);
        $this->assertContains($processingJob->batch_id, $allIds);
    }

    public function test_chunked_zip_upload_background_processing_and_duplicate_idempotency(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $biz = Business::create([
            'status'               => 0,
            'created_by'           => auth()->id() ?? 1,
            'active_all_countries' => 1,
        ]);
        BusinessTranslation::create([
            'business_id' => $biz->id,
            'lang_id'     => 1,
            'name'        => 'QA Zip Biz ' . $uid,
            'slug'        => 'qa-zip-biz-' . strtolower($uid),
            'status'      => 0,
        ]);

        $job = AiBatchJob::create([
            'provider'     => 'manual',
            'batch_id'     => 'BATCH-MANUAL-ZIP' . $uid,
            'prompt_type'  => 'short_description,usps',
            'status'       => 'pending',
            'submitted_at' => now(),
            'total_items'  => 2,
        ]);
        AiContentQueue::create([
            'batch_job_id'      => $job->id,
            'resource_type'     => 'business',
            'resource_id'       => $biz->id,
            'content_field'     => 'short_description',
            'openai_request_id' => "biz_{$biz->id}_short_description",
            'status'            => 'pending',
        ]);
        AiContentQueue::create([
            'batch_job_id'      => $job->id,
            'resource_type'     => 'business',
            'resource_id'       => $biz->id,
            'content_field'     => 'usps',
            'openai_request_id' => "biz_{$biz->id}_usps",
            'status'            => 'pending',
        ]);

        $tmpZip = tempnam(sys_get_temp_dir(), 'bz_') . '.zip';
        $zip = new ZipArchive();
        $zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString("test_{$uid}.json", json_encode([
            'batch_id'   => $job->batch_id,
            'businesses' => [[
                'business_id'       => $biz->id,
                'business_name'     => 'QA Zip Biz ' . $uid,
                'short_description' => 'Fast reliable QA description.',
                'usps'              => ['USP One', 'USP Two'],
            ]],
        ]));
        $zip->close();

        try {
            $svc = app(BatchZipImportService::class);
            $importId = $svc->generateImportId();
            $chunkUpload = new UploadedFile($tmpZip, 'batch_test.zip', 'application/zip', null, true);

            $this->postJson(route('content-gen.batch-jobs.upload-zip-chunk'), [
                'import_id'   => $importId,
                'chunk_index' => 0,
                'chunk'       => $chunkUpload,
            ])->assertOk()->assertJsonPath('success', true);

            $this->postJson(route('content-gen.batch-jobs.start-zip-import'), [
                'import_id'    => $importId,
                'filename'     => 'batch_test.zip',
                'total_chunks' => 1,
            ])->assertOk()->assertJsonPath('total_files', 1);

            $status = $svc->processImport($importId);
            $this->assertSame('completed', $status['status']);
            $this->assertSame(1, $status['applied_files']);
            $this->assertSame(0, $status['failed_files']);

            $job->refresh();
            $this->assertSame('completed', $job->status);
            $this->assertSame(2, DB::table('business_usps')->where('business_id', $biz->id)->count());

            // Upload the exact same ZIP a second time -> must skip as duplicate cleanly
            $importId2 = $svc->generateImportId();
            $svc->initializeZipImportFromPath($importId2, $tmpZip, 'batch_test_dup.zip', auth()->id());
            $status2 = $svc->processImport($importId2);
            $this->assertSame(1, $status2['skipped_duplicates']);
            $this->assertSame(0, $status2['applied_files']);
            $this->assertSame(2, DB::table('business_usps')->where('business_id', $biz->id)->count());
        } finally {
            @unlink($tmpZip);
        }
    }

    public function test_zip_rejects_unsafe_paths_and_excessive_json_entry_count(): void
    {
        $svc = app(BatchZipImportService::class);

        $unsafeZip = tempnam(sys_get_temp_dir(), 'unsafe_') . '.zip';
        $zip = new ZipArchive();
        $zip->open($unsafeZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('../escape.json', json_encode(['batch_id' => 'X']));
        $zip->close();

        try {
            $this->expectException(\InvalidArgumentException::class);
            $svc->initializeZipImportFromPath($svc->generateImportId(), $unsafeZip, 'unsafe.zip', auth()->id());
        } finally {
            @unlink($unsafeZip);
        }
    }

    public function test_zip_exceeding_max_json_entries_is_rejected(): void
    {
        $svc = app(BatchZipImportService::class);
        $bigZip = tempnam(sys_get_temp_dir(), 'big_') . '.zip';
        $zip = new ZipArchive();
        $zip->open($bigZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $limit = BatchZipImportService::MAX_JSON_ENTRIES + 1;
        for ($i = 0; $i < $limit; $i++) {
            $zip->addFromString("item_{$i}.json", '{}');
        }
        $zip->close();

        try {
            $this->expectException(\InvalidArgumentException::class);
            $svc->initializeZipImportFromPath($svc->generateImportId(), $bigZip, 'too_many.zip', auth()->id());
        } finally {
            @unlink($bigZip);
        }
    }

    public function test_invalid_json_and_invalid_feature_references_fail_cleanly_without_corrupting_job(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $biz = Business::create(['status' => 0, 'created_by' => auth()->id() ?? 1, 'active_all_countries' => 1]);
        BusinessTranslation::create(['business_id' => $biz->id, 'lang_id' => 1, 'name' => 'BadRef ' . $uid, 'slug' => 'badref-' . strtolower($uid), 'status' => 0]);
        $job = AiBatchJob::create(['provider' => 'manual', 'batch_id' => 'BATCH-MANUAL-BAD' . $uid, 'prompt_type' => 'short_description', 'status' => 'pending', 'total_items' => 1]);
        AiContentQueue::create(['batch_job_id' => $job->id, 'resource_type' => 'business', 'resource_id' => $biz->id, 'content_field' => 'short_description', 'status' => 'pending']);

        $ctrl = app(\App\Http\Controllers\Admin\ContentGenerationController::class);
        $badJsonRes = $ctrl->processSingleBatchResultJson('{broken', null, 'broken.json');
        $this->assertFalse($badJsonRes['success']);

        $badFeatRes = $ctrl->processSingleBatchResultJson(json_encode([
            'batch_id' => $job->batch_id,
            'businesses' => [['business_id' => $biz->id, 'short_description' => 'Should rollback', 'features' => [999999999]]],
        ]), null, 'badfeat.json');
        $this->assertFalse($badFeatRes['success']);

        $job->refresh();
        $this->assertSame('pending', $job->status);
    }

    public function test_translation_sync_flags_outdated_once_per_business_and_canonical_duplicate_skips_reinsert(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $biz = Business::create(['status' => 0, 'created_by' => auth()->id() ?? 1, 'active_all_countries' => 1]);
        BusinessTranslation::create(['business_id' => $biz->id, 'lang_id' => 1, 'name' => 'SyncBiz ' . $uid, 'slug' => 'syncbiz-' . strtolower($uid), 'status' => 0]);

        \App\Models\EntitySectionTranslation::create([
            'entity_type' => 'business', 'entity_id' => $biz->id, 'field_key' => 'short_description', 'lang_id' => 1,
            'section_group' => 'business_content', 'source_headline' => 'SyncBiz ' . $uid,
            'source_subtext' => 'Old', 'source_hash' => hash('sha256', 'Old'),
            'translated_subtext' => 'Old', 'status' => \App\Models\EntitySectionTranslation::STATUS_COMPLETED,
        ]);
        $target = \App\Models\EntitySectionTranslation::create([
            'entity_type' => 'business', 'entity_id' => $biz->id, 'field_key' => 'short_description', 'lang_id' => 2,
            'section_group' => 'business_content', 'source_headline' => 'SyncBiz ' . $uid,
            'source_subtext' => 'Old', 'source_hash' => hash('sha256', 'Old'),
            'translated_subtext' => 'Alt', 'status' => \App\Models\EntitySectionTranslation::STATUS_COMPLETED,
        ]);

        $job = AiBatchJob::create(['provider' => 'manual', 'batch_id' => 'BATCH-MANUAL-SYN' . $uid, 'prompt_type' => 'short_description,usps', 'status' => 'pending', 'total_items' => 2]);
        $ctrl = app(\App\Http\Controllers\Admin\ContentGenerationController::class);

        $r1 = $ctrl->processSingleBatchResultJson(json_encode([
            'batch_id' => $job->batch_id,
            'businesses' => [['business_id' => $biz->id, 'short_description' => 'Updated ' . $uid, 'usps' => ['One', 'Two']]],
        ]));
        $this->assertTrue($r1['success']);

        $target->refresh();
        $this->assertSame(\App\Models\EntitySectionTranslation::STATUS_OUTDATED, $target->status);
        $job->refresh();
        $this->assertSame('completed', $job->status);

        // Key-reordered duplicate should skip cleanly
        $r2 = $ctrl->processSingleBatchResultJson(json_encode([
            'businesses' => [['usps' => ['One', 'Two'], 'short_description' => 'Updated ' . $uid, 'business_id' => $biz->id]],
            'batch_id' => $job->batch_id,
        ], JSON_PRETTY_PRINT));
        $this->assertTrue($r2['success']);
        $this->assertTrue($r2['already_applied'] ?? false);
    }

    public function test_staged_json_upload_background_processing_and_retry_failed_only(): void
    {
        $uid = strtoupper(substr(uniqid(), -6));
        $biz = Business::create(['status' => 0, 'created_by' => auth()->id() ?? 1, 'active_all_countries' => 1]);
        BusinessTranslation::create([
            'business_id' => $biz->id, 'lang_id' => 1, 'name' => 'StgUnit ' . $uid,
            'slug' => 'stgunit-' . strtolower($uid), 'status' => 0,
        ]);
        $job = AiBatchJob::create([
            'provider' => 'manual', 'batch_id' => 'BATCH-MANUAL-STG' . $uid,
            'prompt_type' => 'short_description', 'status' => 'pending', 'total_items' => 1,
        ]);

        $tmpOk = tempnam(sys_get_temp_dir(), 'su_ok_') . '.json';
        $tmpBad = tempnam(sys_get_temp_dir(), 'su_bad_') . '.json';
        file_put_contents($tmpOk, json_encode([
            'batch_id' => $job->batch_id,
            'businesses' => [['business_id' => $biz->id, 'short_description' => 'Staged unit OK ' . $uid]],
        ]));
        file_put_contents($tmpBad, '{invalid');

        $svc = app(BatchZipImportService::class);
        $importId = $svc->generateJsonImportId();

        try {
            $resStage = $this->postJson(route('content-gen.batch-jobs.stage-json'), [
                'import_id' => $importId,
                'result_files' => [
                    new UploadedFile($tmpOk, 'ok.json', 'application/json', null, true),
                    new UploadedFile($tmpBad, 'bad.json', 'application/json', null, true),
                ],
            ]);
            $resStage->assertOk()->assertJsonPath('staged_count', 2);

            // Business data must NOT be modified yet during HTTP staging
            $job->refresh();
            $this->assertSame('pending', $job->status);

            $dir = $svc->getImportDir($importId);
            $st = $svc->getStatus($importId);
            $st['status'] = 'queued';
            file_put_contents($dir . '/status.json', json_encode($st));

            $done = $svc->processImport($importId);
            $this->assertSame('completed', $done['status']);
            $this->assertSame(1, $done['applied_files']);
            $this->assertSame(1, $done['failed_files']);

            $job->refresh();
            $this->assertSame('completed', $job->status);
        } finally {
            @unlink($tmpOk);
            @unlink($tmpBad);
        }
    }
}
