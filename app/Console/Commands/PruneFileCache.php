<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use RuntimeException;

final class PruneFileCache extends Command
{
    protected $signature = 'cache:prune-files
        {--scan= : Maximum entries examined}
        {--delete= : Maximum expired files to remove}
        {--seconds= : Wall-clock budget in seconds}
        {--dry-run : Report candidates without deleting or advancing progress}
        {--empty-dirs : Remove old empty hash directories only with writers stopped}';

    protected $description = 'Incrementally remove expired Laravel file cache entries';

    public function handle(): int
    {
        $limits = [];
        foreach (['scan' => 50000, 'delete' => 20000, 'seconds' => 30] as $key => $max) {
            $value = $this->option($key) ?? config("cache.prune.$key");
            $limits[$key] = filter_var($value, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => $max],
            ]);
            if (!$limits[$key]) {
                $this->error("Invalid $key limit (1-$max).");
                return self::INVALID;
            }
        }

        $root = storage_path('framework/cache/data');
        if (config('cache.stores.file.driver') !== 'file' || config('cache.stores.file.path') !== $root
            || realpath($root) !== $root || !is_dir($root)) {
            $this->error('Expected a real, dedicated storage/framework/cache/data directory.');
            return self::FAILURE;
        }

        // Stable directory inode outside the scanned tree. Also covers manual runs.
        $lock = @fopen(dirname($root), 'r');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB, $busy)) {
            if ($lock) {
                fclose($lock);
            }
            $this->warn('Cleanup lock busy or unavailable.');
            return !empty($busy) ? self::SUCCESS : self::FAILURE;
        }

        try {
            return $this->sweep($root, $limits);
        } finally {
            fclose($lock);
        }
    }

    private function sweep(string $root, array $limits): int
    {
        $cpu = $this->cpuMilliseconds();
        $start = hrtime(true);
        $deadline = $start + $limits['seconds'] * 1_000_000_000;
        $dry = $this->option('dry-run');
        $state = dirname($root).'/.file-prune-cursor';
        $cursor = file_exists($state) ? file_get_contents($state, false, null, 0, 46) : '0000';
        if (!is_string($cursor) || !preg_match('/\A([a-f0-9]{4})(?::(\1[a-f0-9]{36}))?\z/', $cursor, $parts)) {
            throw new RuntimeException('Invalid file cache cursor.');
        }
        $bucket = hexdec($parts[1]);
        $last = $parts[2] ?? '';
        $scanned = $expired = $deleted = $dirs = $errors = $visited = 0;
        $cutoff = time() - 300;

        // Laravel uses the first four SHA-1 characters as two directory levels.
        // Never enumerate the entire tree. Bound empty-bucket work separately.
        while ($bucket < 65536 && $visited++ < 1024 && hrtime(true) < $deadline) {
            $prefix = sprintf('%04x', $bucket);
            $parent = $root.'/'.substr($prefix, 0, 2);
            $leaf = $parent.'/'.substr($prefix, 2);
            if (is_dir($parent) && !is_link($parent) && is_dir($leaf) && !is_link($leaf)) {
                $names = @scandir($leaf, SCANDIR_SORT_NONE);
                if ($names === false) {
                    $errors++;
                    $names = [];
                }
                sort($names, SORT_STRING);
                foreach ($names as $name) {
                    if (!str_starts_with($name, $prefix) || !preg_match('/\A[a-f0-9]{40}\z/', $name)
                        || strcmp($name, $last) <= 0) {
                        continue;
                    }
                    if (hrtime(true) >= $deadline) {
                        break 2;
                    }
                    $scanned++;
                    $last = $name;
                    if ($this->expired($leaf.'/'.$name, $cutoff, $dry, $errors)) {
                        $expired++;
                        if (!$dry) {
                            $deleted++;
                        }
                    }
                    if ($scanned >= $limits['scan'] || $expired >= $limits['delete']) {
                        break 2;
                    }
                }
                // Never remove a directory just emptied by this batch.
                if (!$dry && $this->option('empty-dirs') && $names === ['.', '..']
                    && filemtime($leaf) < $cutoff && @rmdir($leaf)) {
                    $dirs++;
                }
            }
            if (!$dry && $this->option('empty-dirs') && $bucket % 256 === 255
                && is_dir($parent) && !is_link($parent) && filemtime($parent) < $cutoff && @rmdir($parent)) {
                $dirs++;
            }
            $last = '';
            $bucket++;
        }

        $next = sprintf('%04x', $bucket % 65536).($last === '' ? '' : ':'.$last);
        if (!$dry) {
            $tmp = tempnam(dirname($state), '.prune-');
            try {
                if (!$tmp || dirname($tmp) !== dirname($state)
                    || file_put_contents($tmp, $next) !== strlen($next) || !rename($tmp, $state)) {
                    throw new RuntimeException('Could not save file cache cursor.');
                }
            } finally {
                if ($tmp && file_exists($tmp)) {
                    unlink($tmp);
                }
            }
        }
        $endCpu = $this->cpuMilliseconds();
        $this->line(json_encode([
            'cpu_ms' => $cpu !== null && $endCpu !== null ? round($endCpu - $cpu, 1) : null,
            'dry_run' => $dry, 'scanned' => $scanned, 'expired' => $expired, 'deleted' => $deleted,
            'directories' => $dirs, 'errors' => $errors, 'next' => substr($next, 0, 4),
            'wrapped' => $bucket === 65536, 'ms' => round((hrtime(true) - $start) / 1e6),
        ]));

        return $errors ? self::FAILURE : self::SUCCESS;
    }

    private function cpuMilliseconds(): ?float
    {
        $usage = function_exists('getrusage') ? getrusage() : false;
        return $usage ? ($usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']) * 1000
            + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1000 : null;
    }

    private function expired(string $path, int $cutoff, bool $dry, int &$errors): bool
    {
        $before = @lstat($path);
        if (!$before || ($before['mode'] & 0170000) !== 0100000 || $before['nlink'] !== 1
            || $before['mtime'] > $cutoff) {
            return false;
        }
        $file = @fopen($path, 'rb');
        if (!$file) {
            if (file_exists($path)) {
                $errors++;
            }
            return false;
        }
        try {
            if (!flock($file, LOCK_EX | LOCK_NB, $busy)) {
                if (!$busy) {
                    $errors++;
                }
                return false;
            }
            $stat = fstat($file);
            $header = fread($file, 12);
            if (!$stat || $before['dev'] !== $stat['dev'] || $before['ino'] !== $stat['ino']
                || $stat['mtime'] > $cutoff || $stat['nlink'] !== 1
                || !preg_match('/\A([1-9][0-9]{9})(?:N;|[bidsaOCE]:)\z/', $header, $match)
                || $match[1] === '9999999999' || (int) $match[1] > $cutoff) {
                return false;
            }
            clearstatcache(true, $path);
            $current = @lstat($path);
            if (!$current || $current['dev'] !== $stat['dev'] || $current['ino'] !== $stat['ino']
                || $current['nlink'] !== 1 || $current['mtime'] !== $stat['mtime']) {
                return false;
            }
            if (!$dry && !@unlink($path)) {
                $errors++;
                return false;
            }
            return true;
        } finally {
            fclose($file);
        }
    }
}
