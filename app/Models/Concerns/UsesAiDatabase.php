<?php

namespace App\Models\Concerns;

use InvalidArgumentException;

trait UsesAiDatabase
{
    public function getTable(): string
    {
        $table = parent::getTable();
        $database = config('database.ai_database');

        if ($database === null || $database === '') {
            return $table;
        }

        if (!is_string($database) || !preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $database)) {
            throw new InvalidArgumentException('Invalid AI_DB_DATABASE identifier.');
        }

        // Eloquent newInstance() copies the resolved table via setTable().
        // Respect explicitly qualified table assignments as well.
        return str_contains($table, '.') ? $table : $database.'.'.$table;
    }
}
