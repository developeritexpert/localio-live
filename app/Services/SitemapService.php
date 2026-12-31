<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PDO;
use RuntimeException;

final class SitemapService
{
    private PDO $db;
    private string $root;
    private array $state;
    private int $queries = 0;
    private int $chunks = 0;
    private int $operations = 0;
    private int $localSql = 0;
    private float $start;
    private float $cpu;
    private $languages;

    public function __construct(private SitemapEligibility $eligibility)
    {
        $this->root = config('sitemaps.root');
    }

    public static function due(): bool
    {
        $dir = config('sitemaps.root');
        if (!is_file("$dir/next") || is_file("$dir/paused")) {
            return false;
        }
        clearstatcache();
        $next = (int)file_get_contents("$dir/next");
        if ($next === PHP_INT_MAX) {
            return config('sitemaps.publish');
        }
        if ($next <= time()) {
            return true;
        }
        foreach (SitemapChanges::SOURCES as $key => $_) {
            if (is_file("$dir/$key.pending") && filemtime("$dir/$key.pending") <= time()-300) {
                return true;
            }
        }
        return false;
    }

    public static function cpu(): float
    {
        $r = getrusage();
        return $r['ru_utime.tv_sec'] + $r['ru_stime.tv_sec']
            + ($r['ru_utime.tv_usec'] + $r['ru_stime.tv_usec']) / 1e6;
    }

    private function sql(string $sql, array $parameters = []): \PDOStatement
    {
        $this->localSql++;
        $query = $this->db->prepare($sql);
        $query->execute($parameters);
        return $query;
    }

    private function budget(): bool
    {
        return self::cpu()-$this->cpu < .34 && microtime(true)-$this->start < 2.4
            && memory_get_usage(true) < 68*1048576 && $this->queries < 21
            && $this->chunks < 4 && $this->operations < 64;
    }

    public function run(string $action = 'tick', bool $includeBootstrap = false): array
    {
        if (!config('sitemaps.enabled')) {
            throw new RuntimeException('Sitemaps disabled');
        }
        clearstatcache();
        $this->start = microtime(true);
        $this->cpu = self::cpu();
        if ($includeBootstrap) {
            $this->start = $_SERVER['REQUEST_TIME_FLOAT'] ?? $this->start;
            $this->cpu = 0;
        }
        $this->queries = $this->chunks = $this->operations = $this->localSql = 0;
        $this->languages = null;
        $root = $this->root;
        File::ensureDirectoryExists($root);
        $lock = fopen("$root/generation.lock", 'c');
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            return ['phase'=>'busy'];
        }
        try {
            if ($action !== 'init' && !is_file("$root/state.sqlite")) {
                throw new RuntimeException('Initialize sitemap state first');
            }
            $this->db = new PDO("sqlite:$root/state.sqlite", null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            $this->db->exec('PRAGMA cache_size=-2048; PRAGMA temp_store=FILE; PRAGMA max_page_count=131072');
            if ($action === 'init') {
                $this->db->exec('CREATE TABLE IF NOT EXISTS state (id INTEGER PRIMARY KEY, data TEXT);
                    CREATE TABLE IF NOT EXISTS paths (kind TEXT, path TEXT, PRIMARY KEY(kind,path)) WITHOUT ROWID;
                    CREATE TABLE IF NOT EXISTS files (name TEXT PRIMARY KEY, grp TEXT, stamp TEXT, hash TEXT, n INTEGER, expires INTEGER, changed INTEGER);
                    CREATE INDEX IF NOT EXISTS by_group ON files(grp,expires);
                    CREATE TABLE IF NOT EXISTS purge (name TEXT PRIMARY KEY);');
            }
            $this->state = json_decode($this->sql('SELECT data FROM state')->fetchColumn() ?: '{}', true, 32, JSON_THROW_ON_ERROR);
            $s = &$this->state;
            if ($action === 'status') {
                return [
                    'phase'=>$s['phase'] ?? 'uninitialized', 'remaining'=>count($s['queue'] ?? []),
                    'paused'=>is_file("$root/paused"), 'live'=>$s['live'] ?? null,
                    'draft'=>$s['draft'] ?? null, 'previous'=>$s['old'] ?? null,
                    'pending'=>array_values(array_filter(array_keys(SitemapChanges::SOURCES),
                        fn ($key) => is_file("$root/$key.pending") || is_file("$root/$key.claim"))),
                    'purges_queued'=>(int)$this->sql('SELECT COUNT(*) FROM purge')->fetchColumn(),
                ];
            }
            if ($action === 'restore') {
                if (empty($s['rolledBack'])) {
                    throw new RuntimeException('Not rolled back');
                }
                $this->pointTo($s['live']);
                unset($s['rolledBack']);
                $this->db->beginTransaction();
                $this->save();
                return ['phase'=>'restored, paused'];
            }
            if ($action === 'rollback') {
                if (!empty($s['rolledBack'])) {
                    throw new RuntimeException('Already rolled back');
                }
                $this->rollback();
            } elseif ($action === 'resume') {
                if (!$s || !empty($s['rolledBack'])) {
                    throw new RuntimeException('Restore the current version before resuming');
                }
                if (is_file("$root/paused")) {
                    unlink("$root/paused");
                }
            } elseif ($action === 'init') {
                if ($s || is_link(config('sitemaps.link'))) {
                    throw new RuntimeException('Already initialized');
                }
                $s = ['phase'=>'idle','queue'=>[], 'day'=>date('Y-m-d'), 'rotate'=>0, 'live'=>null, 'old'=>null];
                foreach (SitemapChanges::SOURCES as $key=>$_) {
                    SitemapChanges::mark($key);
                }
            } elseif (!$s || is_file("$root/paused")) {
                throw new RuntimeException('Sitemap service is paused or not initialized');
            }
            if ($action === 'rollback') {
                return ['phase'=>'paused'];
            }
            if (disk_free_space($root) < 128*1048576) {
                throw new RuntimeException('Insufficient sitemap working space');
            }
            $logging = DB::logging();
            DB::connection()->enableQueryLog();
            $initial = count(DB::getQueryLog());
            if (DB::getDriverName() === 'mysql') {
                DB::statement('SET SESSION MAX_EXECUTION_TIME=350');
            }
            file_put_contents("$root/next", '0', LOCK_EX);
            $this->db->beginTransaction();
            $claimed = [];
            if ($s['phase'] === 'idle') {
                $claimed = $this->plan($action === 'init');
            }
            // Persist the generation id before creating files. Never orphan a draft on a retry.
            if ($claimed || ($s['phase'] === 'scan' && !isset($s['started']))) {
                $s['started'] = true;
                $this->save();
                foreach ($claimed as $path) {
                    unlink($path);
                }
                $this->db->beginTransaction();
            }
            while ($this->budget() && $s['phase'] !== 'idle') {
                $this->operations++;
                $activating = $s['phase'] === 'ready' && !empty($s['verified']);
                match ($s['phase']) {
                    'scan' => $this->scan(),
                    'write' => $this->write(false),
                    'finish' => $this->finish(),
                    'expire' => $this->expire(),
                    'published' => $this->published(),
                    'link' => $this->linkFiles(),
                    'index' => $this->write(true),
                    'ready' => $this->activate(),
                    'verify' => $this->verifyFiles(),
                    'gc' => $this->cleanup(),
                };
                $this->queries = count(DB::getQueryLog())-$initial;
                if ($activating || in_array($s['phase'], ['ready','gc'], true)) {
                    break;
                }
            }
            if (!$s || memory_get_usage(true) >= 80*1048576 || self::cpu()-$this->cpu >= .49
                || microtime(true)-$this->start >= 2.95) {
                throw new RuntimeException('Sitemap slice exceeded safety margin');
            }
            $this->save();
            $next = $s['phase'] === 'idle' ? strtotime('tomorrow 04:00') : 0;
            if ($s['phase'] === 'ready' && !config('sitemaps.publish')) {
                $next = PHP_INT_MAX;
            }
            if (config('sitemaps.purge') && $this->sql('SELECT 1 FROM purge LIMIT 1')->fetchColumn()) {
                $next = min($next, $this->purge());
            }
            file_put_contents("$root/next", (string)$next, LOCK_EX);
            if (is_file("$root/failures")) {
                unlink("$root/failures");
            }
            return ['phase'=>$s['phase'], 'remaining'=>count($s['queue']), 'chunks'=>$this->chunks,
                'queries'=>count(DB::getQueryLog())-$initial, 'private_statements'=>$this->localSql,
                'cpu_ms'=>round(1000*(self::cpu()-$this->cpu),2),'wall_ms'=>round(1000*(microtime(true)-$this->start),2),
                'peak_bytes'=>memory_get_peak_usage(true)];
        } catch (\Throwable $e) {
            if (isset($this->db) && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($action === 'tick' && !is_file("$root/paused")) {
                $n = is_file("$root/failures") ? (int)file_get_contents("$root/failures") : 0;
                file_put_contents("$root/failures", (string)++$n);
                if ($n >= 3) {
                    touch("$root/paused");
                }
            }
            throw $e;
        } finally {
            if (isset($logging) && !$logging) {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            unset($this->db);
            fclose($lock);
        }
    }

    private function save(): void
    {
        $this->sql('REPLACE INTO state VALUES(1,?)', [json_encode($this->state, JSON_THROW_ON_ERROR)]);
        $this->db->commit();
    }

    private function plan(bool $initial): array
    {
        $s = &$this->state;
        $claimed = [];
        $families = array_keys(SitemapChanges::SOURCES);
        SitemapChanges::locked(function () use ($families, $initial, &$claimed) {
            clearstatcache();
            foreach ($families as $key) {
                $path = "$this->root/$key";
                if (!is_file("$path.claim") && is_file("$path.pending") && ($initial || filemtime("$path.pending") <= time()-300)) {
                    rename("$path.pending", "$path.claim");
                }
                if (is_file("$path.claim")) {
                    $claimed[$key] = "$path.claim";
                }
            }
        });
        if (!$claimed && $s['day'] === date('Y-m-d')) {
            return [];
        }
        $this->languages = $this->eligibility->languages();
        $codes = $this->languages->keys()->all();
        $available = $this->eligibility->available($this->languages);
        $existing = array_fill_keys($this->sql('SELECT DISTINCT grp FROM files WHERE expires=0')->fetchAll(PDO::FETCH_COLUMN), true);
        $targets = [];
        foreach ($claimed as $family => $path) {
            $scope = json_decode(file_get_contents($path), true);
            if (isset($scope['review'])) {
                $scope['business'] = DB::table('reviews')->whereIn('id', $scope['review'])->pluck('business_id')->all();
            }
            if (isset($scope['business'])) {
                $targets[$family] = DB::table('business_translations')
                    ->whereIn('business_id', $scope['business'])->distinct()->limit(251)->pluck('lang_id')->all();
                if (count($targets[$family]) > 250) {
                    unset($targets[$family]);
                }
            } elseif (isset($scope['lang'])) {
                $targets[$family] = $scope['lang'];
            }
        }
        $all = array_unique(array_merge($codes, $s['codes'] ?? []));
        foreach ($all as $code) {
            foreach ($families as $family) {
                // An empty source with a previous map must still retire that map.
                if ($family !== 'page' && !isset($existing["$family:$code"])
                    && empty($available[$this->languages[$code]->id ?? 0]->{$family})) {
                    continue;
                }
                $affected = isset($claimed[$family]) && (!isset($targets[$family])
                    || in_array($this->languages[$code]->id ?? null, $targets[$family]));
                if ($affected || !in_array($code, $s['codes'] ?? [], true) || !isset($this->languages[$code])) {
                    $s['queue'][] = "$family:$code";
                }
            }
        }
        if ($s['day'] !== date('Y-m-d')) {
            // Rotate through existing and potential groups without a daily rebuild.
            $rotation = [];
            foreach ($codes as $code) {
                foreach ($families as $family) {
                    if ($family === 'page' || isset($existing["$family:$code"])
                        || !empty($available[$this->languages[$code]->id ?? 0]->{$family})) {
                        $rotation[] = "$family:$code";
                    }
                }
            }
            for ($i=0; $i<min(5, count($rotation)); $i++) {
                $s['queue'][] = $rotation[$s['rotate']++ % count($rotation)];
            }
            $s['day'] = date('Y-m-d');
        }
        $s['codes'] = $codes;
        $s['queue'] = array_values(array_unique($s['queue']));
        unset($s['started']);
        $s['draft'] = bin2hex(random_bytes(10));
        $s['phase'] = $s['queue'] ? 'scan' : 'idle';
        $s['cursor'] = [];
        $s['changed'] = false;
        $s['xml'] = [];
        return $claimed;
    }

    private function scan(): void
    {
        $s = &$this->state;
        [$family, $code] = explode(':', $s['queue'][0]);
        $this->languages ??= $this->eligibility->languages();
        $values = [];
        $flush = function () use (&$values) {
            if ($values) {
                $this->sql('INSERT OR IGNORE INTO paths VALUES '.implode(',', array_fill(0, count($values)/2, '(?,?)')), $values);
                $values = [];
            }
        };
        $this->chunks++;
        $cursor = isset($this->languages[$code])
            ? $this->eligibility->scan($family, $this->languages[$code], $s['cursor'], function ($type,$path) use (&$values, $flush) {
                $values[] = $type;
                $values[] = $path;
                if (count($values) >= 500) {
                    $flush();
                }
            }) : null;
        $flush();
        $s['cursor'] = $cursor ?? [];
        if (!$cursor) {
            $s['phase'] = $this->sql('SELECT 1 FROM paths LIMIT 1')->fetchColumn() ? 'write' : 'finish';
        }
    }

    private function write(bool $index): void
    {
        $s = &$this->state;
        $xml = &$s['xml'];
        $dir = "$this->root/".$s['draft'];
        File::ensureDirectoryExists($dir);
        $rows = $index
            ? $this->sql('SELECT name AS path FROM files WHERE expires=0 AND name>? ORDER BY name LIMIT 250', [$xml['last'] ?? ''])
            : $this->sql('SELECT kind,path FROM paths ORDER BY kind,path LIMIT 250');
        $rows = $rows->fetchAll(PDO::FETCH_OBJ);
        $this->chunks++;
        $buffer = '';
        $end = SitemapXml::end($index);
        $seal = count($rows) < 250;
        foreach ($rows as $row) {
            if (!isset($xml['name'])) {
                if ($index) {
                    $name = 'sitemap.xml';
                } else {
                    $code = explode(':', $s['queue'][0])[1];
                    $seq = ($xml['kind'] ?? '') === $row->kind ? $xml['seq']+1 : 1;
                    $name = sprintf('sitemap-%s-%s-%03d.xml', $row->kind, $code, $seq);
                }
                $xml = ['name'=>$name, 'kind'=>$row->kind ?? '', 'seq'=>$seq ?? 1, 'bytes'=>0, 'count'=>0];
                $buffer = SitemapXml::header($index);
            }
            $line = SitemapXml::entry($row->path, $index);
            if ((!$index && ($row->kind !== $xml['kind'] || $xml['count'] >= SitemapXml::URLS))
                || $xml['bytes']+strlen($buffer)+strlen($line)+strlen($end) > SitemapXml::BYTES) {
                if ($index) {
                    throw new RuntimeException('Sitemap index exceeds size limit');
                }
                $seal = true;
                break;
            }
            if ($index && $xml['count'] >= SitemapXml::MAPS) {
                throw new RuntimeException('Sitemap index exceeds 50,000 entries');
            }
            $buffer .= $line;
            $xml['last'] = $row->path;
            $xml['count']++;
        }
        if (!isset($xml['name'])) {
            if ($index) {
                throw new RuntimeException('Refusing an empty index');
            }
            $s['phase'] = 'finish';
            return;
        }
        $file = "$dir/".$xml['name'];
        $buffer .= $seal ? $end : '';
        $prior = "$this->root/".$s['live'].'/'.$xml['name'];
        if (!$index && $s['live'] && !isset($xml['different']) && is_file($prior)
            && ($xml['bytes'] || $this->sql('SELECT 1 FROM files WHERE name=? AND expires=0', [$xml['name']])->fetchColumn())) {
            $same = file_get_contents($prior, false, null, $xml['bytes'], strlen($buffer)) === $buffer;
            if (!$same || ($seal && filesize($prior) !== $xml['bytes'] + strlen($buffer))) {
                // Copy the matching prefix once, only if a later chunk differs.
                if ($xml['bytes']) {
                    $input = fopen($prior, 'rb');
                    $output = fopen($file, 'wb');
                    try {
                        if (stream_copy_to_stream($input, $output, $xml['bytes']) !== $xml['bytes']) {
                            throw new RuntimeException('Failed copying sitemap prefix');
                        }
                    } finally {
                        fclose($input);
                        fclose($output);
                    }
                }
                $xml['different'] = true;
            }
        } else {
            $xml['different'] = true;
        }
        if (isset($xml['different'])) {
            SitemapXml::append($file, $xml['bytes'], $buffer);
        }
        $xml['bytes'] += strlen($buffer);
        if (!$index) {
            $this->sql('DELETE FROM paths WHERE kind=? AND path<=?', [$xml['kind'], $xml['last']]);
        }
        if (!$seal) {
            return;
        }
        if (!isset($xml['different'])) {
            $this->sql('UPDATE files SET stamp=?, changed=0, expires=0 WHERE name=? AND grp=?',
                [$s['draft'], $xml['name'], $s['queue'][0]]);
            if (!$this->sql('SELECT 1 FROM files WHERE name=? AND stamp=?', [$xml['name'],$s['draft']])->fetchColumn()) {
                throw new RuntimeException('Missing manifest entry');
            }
            $xml = ['kind'=>$xml['kind'], 'seq'=>$xml['seq']];
            return;
        }
        $hash = SitemapXml::validate($file, $xml['count'], $index);
        if ($index) {
            if ($xml['count'] >= 40000) {
                logger()->warning('Sitemap index approaching capacity', ['maps'=>$xml['count']]);
            }
            $s['phase'] = 'ready';
            $s['indexHash'] = $hash;
            $s['verified'] = false;
            $s['after'] = '';
            return;
        }
        $s['changed'] = true;
        if ((int)$this->sql('SELECT COUNT(*) FROM files')->fetchColumn() >= 100000) {
            throw new RuntimeException('Sitemap working set capacity reached');
        }
        $this->sql('REPLACE INTO files VALUES(?,?,?,?,?,0,1)',
            [$xml['name'], $s['queue'][0], $s['draft'], $hash, $xml['count']]);
        $xml = ['kind'=>$xml['kind'], 'seq'=>$xml['seq']];
    }

    private function finish(): void
    {
        $s = &$this->state;
        $retired = $this->sql('UPDATE files SET expires=-1,changed=0 WHERE name IN
            (SELECT name FROM files WHERE grp=? AND stamp<>? AND expires=0 LIMIT 250)',
            [$s['queue'][0], $s['draft']]);
        $s['changed'] = $s['changed'] || $retired->rowCount() > 0;
        if ($retired->rowCount()) {
            $this->chunks++;
            return;
        }
        array_shift($s['queue']);
        $s['xml'] = [];
        if ($s['queue']) {
            $s['phase'] = 'scan';
            return;
        }
        $s['phase'] = 'expire';
    }

    private function expire(): void
    {
        $s = &$this->state;
        $expired = $this->sql('DELETE FROM files WHERE name IN
            (SELECT name FROM files WHERE expires>0 AND expires<? LIMIT 250)', [time()]);
        if ($expired->rowCount()) {
            $this->chunks++;
            $s['changed'] = true;
            return;
        }
        if (!$s['changed']) {
            if (!$s['live']) {
                throw new RuntimeException('Refusing an empty initial generation');
            }
            // Only an empty draft remains. Its removal is safe to replay.
            if (is_dir("$this->root/".$s['draft'])) {
                rmdir("$this->root/".$s['draft']);
            }
            $s['phase'] = 'idle';
            return;
        }
        File::ensureDirectoryExists("$this->root/".$s['draft']);
        $s['after'] = '';
        $s['phase'] = 'link';
    }

    private function linkFiles(): void
    {
        $s = &$this->state;
        $this->chunks++;
        $rows = $this->sql('SELECT name,stamp,changed FROM files WHERE name>? ORDER BY name LIMIT 100', [$s['after']])->fetchAll(PDO::FETCH_OBJ);
        foreach ($rows as $row) {
            $file = "$this->root/".$s['draft'].'/'.$row->name;
            if ($row->stamp !== $s['draft'] || !$row->changed) {
                $source = "$this->root/".$s['live'].'/'.$row->name;
                if (!is_file($file) && !link($source, $file)) {
                    throw new RuntimeException('Cannot reuse immutable sitemap');
                }
                if (fileinode($source) !== fileinode($file)) {
                    throw new RuntimeException('Unexpected staging file');
                }
            }
            if (!is_file($file)) {
                throw new RuntimeException('Missing child sitemap');
            }
            $s['after'] = $row->name;
        }
        if (count($rows) < 100) {
            $s['phase'] = 'index';
        }
    }

    private function pointTo(string $version): void
    {
        $target = "$this->root/$version";
        $link = config('sitemaps.link');
        if (!preg_match('/^[0-9a-f]{20}$/D', $version) || !is_file("$target/sitemap.xml") || (file_exists($link) && !is_link($link))) {
            throw new RuntimeException('Invalid sitemap switch');
        }
        if (is_link("$link.next")) {
            unlink("$link.next");
        }
        if (!symlink($target, "$link.next") || !rename("$link.next", $link)) {
            throw new RuntimeException('Cannot switch sitemap symlink');
        }
    }

    private function verifyFiles(): void
    {
        $s = &$this->state;
        $this->chunks++;
        $rows = $this->sql('SELECT name,hash,changed,stamp FROM files WHERE name>? ORDER BY name LIMIT 100',
            [$s['after']])->fetchAll(PDO::FETCH_OBJ);
        $bytes = 0;
        foreach ($rows as $row) {
            $path = "$this->root/".$s['draft'].'/'.$row->name;
            if (!is_file($path) || ($row->stamp === $s['draft'] && $row->changed && hash_file('sha256', $path) !== $row->hash)) {
                throw new RuntimeException('Staged child missing or changed');
            }
            $s['after'] = $row->name;
            $bytes += filesize($path);
            if ($bytes >= 4000000 || !$this->budget()) {
                return;
            }
        }
        if (count($rows) < 100) {
            $s['verified'] = true;
            $s['phase'] = 'ready';
        }
    }

    private function activate(): void
    {
        if (!config('sitemaps.publish')) {
            return;
        }
        $s = &$this->state;
        if (!$s['verified']) {
            $s['phase'] = 'verify';
            return;
        }
        if (hash_file('sha256', "$this->root/".$s['draft'].'/sitemap.xml') !== $s['indexHash']) {
            throw new RuntimeException('Staged index changed');
        }
        // This step runs only after the ready checkpoint. A crash can replay the same switch.
        $s['retireAt'] = time()+7*86400;
        $s['after'] = '';
        $this->pointTo($s['draft']);
        if (config('sitemaps.purge')) {
            $s['enqueue'] = true;
            $this->sql("INSERT OR IGNORE INTO purge VALUES('sitemap.xml')");
        }
        $s['garbage'] = $s['old'];
        $s['old'] = $s['live'];
        $s['live'] = $s['draft'];
        $s['phase'] = 'published';
    }

    // Never enqueue purges before the public pointer has actually switched.
    private function published(): void
    {
        $s = &$this->state;
        $this->chunks++;
        $names = $this->sql('SELECT name FROM files WHERE name>? ORDER BY name LIMIT 250',
            [$s['after']])->fetchAll(PDO::FETCH_COLUMN);
        if ($names) {
            $to = end($names);
            $this->sql('UPDATE files SET expires=? WHERE name>? AND name<=? AND expires=-1',
                [$s['retireAt'], $s['after'], $to]);
            if (!empty($s['enqueue'])) {
                $this->sql('INSERT OR IGNORE INTO purge SELECT name FROM files
                    WHERE name>? AND name<=? AND stamp=? AND changed=1', [$s['after'], $to, $s['live']]);
            }
            $s['after'] = $to;
        }
        if (count($names)<250) {
            unset($s['enqueue']);
            $s['phase'] = 'gc';
        }
    }

    private function cleanup(): void
    {
        $s = &$this->state;
        if ($s['garbage']) {
            $dir = "$this->root/".$s['garbage'];
            if (is_dir($dir)) {
                $count = 0;
                foreach (new \FilesystemIterator($dir) as $file) {
                    if (++$count > 100) {
                        return;
                    }
                    if (!preg_match('/^sitemap(-[a-z0-9-]+)?\.xml$/D', $file->getFilename())) {
                        throw new RuntimeException('Unexpected file in retired generation');
                    }
                    unlink($file->getPathname());
                }
                rmdir($dir);
            }
        }
        $s['phase'] = 'idle';
    }

    private function rollback(): void
    {
        $s = &$this->state;
        touch("$this->root/paused");
        if (!empty($s['live']) && is_link(config('sitemaps.link'))
            && readlink(config('sitemaps.link')) !== "$this->root/".$s['live']) {
            // A crash between rename and the SQLite commit left the draft visible.
            $this->pointTo($s['live']);
        } elseif (!empty($s['old'])) {
            $this->pointTo($s['old']);
        } elseif (is_link(config('sitemaps.link')) && is_file(dirname(config('sitemaps.link')).'/sitemap.xml')) {
            unlink(config('sitemaps.link'));
        } else {
            throw new RuntimeException('No previous generation');
        }
        $s['rolledBack'] = true;
        $this->db->beginTransaction();
        $this->save();
    }

    private function purge(): int
    {
        $retry = "$this->root/purge-after";
        if (is_file($retry) && (int)file_get_contents($retry) > time()) {
            return (int)file_get_contents($retry);
        }
        if (!$this->budget() || microtime(true)-$this->start > 1.7) {
            return 0;
        }
        $names = $this->sql('SELECT name FROM purge ORDER BY name LIMIT 30')->fetchAll(PDO::FETCH_COLUMN);
        $response = null;
        $zone = config('public_pages.zone');
        try {
            if (!$zone || !config('public_pages.purge_token')) {
                throw new RuntimeException('Missing Cloudflare credentials');
            }
            $response = Http::withToken(config('public_pages.purge_token'))->timeout(1)->connectTimeout(1)
                ->post("https://api.cloudflare.com/client/v4/zones/$zone/purge_cache", [
                    'files'=>array_map(fn ($name) => SitemapXml::BASE.$name, $names),
                ]);
            if ($response->successful() && $response->json('success') === true) {
                $this->sql('DELETE FROM purge WHERE name IN (SELECT name FROM purge ORDER BY name LIMIT 30)');
                return 0;
            }
        } catch (\Throwable $e) {
            // Never log credentials or raw upstream error bodies.
        }
        $after = time()+max(900, (int)($response?->header('Retry-After') ?? 0));
        file_put_contents($retry, (string)$after);
        logger()->warning('Targeted sitemap purge deferred');
        return $after;
    }
}
