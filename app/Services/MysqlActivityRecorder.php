<?php

namespace App\Services;

use App\Models\UserActivity;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class MysqlActivityRecorder
{
    // MySQL is the source of truth. Eviction of a cache key must never admit a duplicate.
    public function record(array $activity, array $scores): ?bool
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql' || $db->transactionLevel() !== 0 || !$this->ready($db)) {
            return false;
        }

        $identity = [];
        foreach (['user_id', 'session_id', 'activity_type', 'product_id', 'category_id', 'business_id'] as $key) {
            $identity[$key] = isset($activity[$key]) ? (string) $activity[$key] : null;
        }
        $lock = hash('sha256', serialize(['localio.activity', $db->getDatabaseName(), $identity]));
        $held = false;
        try {
            // Acquire before the first table read (and therefore before the InnoDB snapshot).
            return $db->transaction(function () use ($db, $activity, $scores, $identity, $lock, &$held) {
                $held = (int) $db->selectOne('SELECT GET_LOCK(?, 1) AS acquired', [$lock], false)->acquired === 1;
                if (!$held) return false;

                $now = now();
                $query = $db->table('user_activities')->forceIndex('activity_session_window')
                    ->where('session_id', $identity['session_id'])
                    ->where('created_at', '>', $now->copy()->subSeconds(300));
                // The table collation can be case-insensitive, unlike the original signature.
                foreach ($identity as $field => $value) {
                    $query->whereRaw("CAST($field AS BINARY) <=> ?", [$value]);
                }
                if ($query->exists()) return null;

                unset($activity['timestamp']);
                UserActivity::create($activity);
                $rows = [];
                foreach ($scores as $type => $items) {
                    foreach ($items as $id => $score) {
                        if (!is_numeric($id) || $id <= 0 || $score <= 0.1) continue;
                        $rows[] = [
                            'user_id' => $activity['user_id'], 'interest_type' => $type, 'interest_id' => (string) $id,
                            'score' => $score, 'last_updated' => $now, 'created_at' => $now, 'updated_at' => $now,
                        ];
                    }
                }
                if ($rows) {
                    // Increment under the unique row lock, including concurrent events from other sessions.
                    $db->table('user_interests')->upsert($rows, ['user_id', 'interest_type', 'interest_id'], [
                        'score' => DB::raw('IF(last_updated <= VALUES(last_updated) - INTERVAL 30 DAY, 0, score) + VALUES(score)'),
                        'last_updated', 'updated_at',
                    ]);
                }
                return true;
            });
        } finally {
            // Connection locks survive commit/rollback. Release only after the transaction finishes.
            if ($held) $db->selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock], false);
        }
    }

    private function ready(Connection $db): bool
    {
        $key = 'activity:mysql:schema:v1:'.$db->getDatabaseName();
        return Cache::store('file')->remember($key, 300, static function () use ($db) {
            $indexes = $db->select(<<<'SQL'
                SELECT s.TABLE_NAME AS tbl, s.INDEX_NAME AS idx, s.NON_UNIQUE AS nonunique,
                       GROUP_CONCAT(s.COLUMN_NAME ORDER BY s.SEQ_IN_INDEX) AS cols
                FROM information_schema.STATISTICS s
                JOIN information_schema.TABLES t USING (TABLE_SCHEMA, TABLE_NAME)
                WHERE s.TABLE_SCHEMA = DATABASE() AND t.ENGINE = 'InnoDB'
                  AND s.TABLE_NAME IN ('user_activities', 'user_interests')
                GROUP BY s.TABLE_NAME, s.INDEX_NAME, s.NON_UNIQUE
                SQL, [], false);
            $activities = $interests = false;
            foreach ($indexes as $index) {
                if ($index->tbl === 'user_activities' && $index->idx === 'activity_session_window'
                    && $index->cols === 'session_id,created_at') $activities = true;
                if ($index->tbl === 'user_interests' && !$index->nonunique
                    && $index->cols === 'user_id,interest_type,interest_id') $interests = true;
            }
            if (!$activities || !$interests) {
                Log::warning('MySQL activity recording requires the indexed InnoDB tracking schema.');
                return false;
            }
            return true;
        });
    }
}
