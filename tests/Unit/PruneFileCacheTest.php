<?php

namespace Tests\Unit;

use App\Console\Commands\PruneFileCache;
use Illuminate\Cache\FileStore;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PruneFileCacheTest extends TestCase
{
    private Container $previous;
    private Application $app;
    private string $storage;
    private string $root;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $this->storage = sys_get_temp_dir().'/localio-prune-'.bin2hex(random_bytes(12));
        $this->root = $this->storage.'/framework/cache/data';
        mkdir($this->root.'/00/00', 0700, true);
        $this->app = (new Application())->useStoragePath($this->storage);
        $this->app->instance('env', 'testing');
        $this->app->instance('config', new Repository(['cache' => [
            'stores' => ['file' => ['driver' => 'file', 'path' => $this->root]],
            'prune' => ['scan' => 3000, 'delete' => 1200, 'seconds' => 2],
        ]]));
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
        (new Filesystem())->deleteDirectory($this->storage);
    }

    private function batch(array $options = [], int $status = 0): string
    {
        $command = new PruneFileCache();
        $command->setLaravel($this->app);
        $tester = new CommandTester($command);
        self::assertSame($status, $tester->execute($options), $tester->getDisplay());
        return $tester->getDisplay();
    }

    private function entry(int $id, ?string $header = null): string
    {
        $path = $this->root.'/00/00/'.sprintf('%040x', $id);
        file_put_contents($path, ($header ?? time() - 600).serialize('value'));
        touch($path, time() - 86400);
        return $path;
    }

    public function test_expiration_and_isolation(): void
    {
        $expired = $this->entry(1);
        $keep = [
            $this->entry(2, (string) (time() + 3600)),
            $this->entry(3, '9999999999'),
            $this->entry(4, 'invalid123'),
            $this->entry(5, (string) (time() - 5)),
            $this->entry(6),
            $this->entry(7),
            $this->entry(8),
        ];
        touch($keep[4]);
        $held = fopen($keep[5], 'r');
        self::assertTrue(flock($held, LOCK_EX));
        link($keep[6], $this->storage.'/hardlink');
        foreach (['framework/sessions', 'app/uploads'] as $dir) {
            mkdir($this->storage.'/'.$dir, 0700, true);
            $keep[] = $target = $this->storage.'/'.$dir.'/'.str_repeat('0', 40);
            copy($expired, $target);
            touch($target, time() - 86400);
        }
        symlink($target, dirname($expired).'/'.sprintf('%040x', 9));
        $keep[] = $external = dirname($target).'/0001'.str_repeat('0', 36);
        copy($expired, $external);
        touch($external, time() - 86400);
        symlink(dirname($target), $this->root.'/00/01');
        $keep[] = $other = dirname($expired).'/other.txt';
        copy($expired, $other);
        touch($other, time() - 86400);
        self::assertStringContainsString('"deleted":1', $this->batch());
        fclose($held);
        self::assertFileDoesNotExist($expired);
        foreach ($keep as $path) {
            self::assertFileExists($path);
        }
    }

    public function test_laravel_file_store_and_active_lock(): void
    {
        $store = new FileStore(new Filesystem(), $this->root);
        $store->put('expired', 'old', -900);
        $store->forever('permanent', 'value');
        $lock = $store->lock('active', 3600);
        self::assertTrue($lock->get());
        foreach (['expired', 'permanent', 'active'] as $key) {
            $path = $store->path($key);
            touch($path, time() - 3600);
            file_put_contents(dirname($this->root).'/.file-prune-cursor', substr(sha1($key), 0, 4));
            $this->batch();
        }
        self::assertFileDoesNotExist($store->path('expired'));
        self::assertSame('value', $store->get('permanent'));
        self::assertTrue($lock->release());
    }

    public function test_limits_dry_run_resume_and_wrap(): void
    {
        $this->entry(1, '9999999999');
        $first = $this->entry(2);
        $second = $this->entry(3);
        $state = dirname($this->root).'/.file-prune-cursor';
        self::assertStringContainsString('"expired":2', $this->batch(['--dry-run' => true]));
        self::assertFileDoesNotExist($state);
        $this->batch(['--scan' => 1]);
        self::assertFileExists($first);
        $this->batch(['--delete' => 1]);
        self::assertFileDoesNotExist($first);
        self::assertFileExists($second);
        $this->batch();
        self::assertFileDoesNotExist($second);
        file_put_contents($state, 'ffff');
        self::assertStringContainsString('"wrapped":true', $this->batch());
        self::assertSame('0000', file_get_contents($state));
    }

    public function test_overlap_invalid_limits_and_directory_pruning(): void
    {
        $path = $this->entry(1);
        $dir = $this->root.'/00/01';
        mkdir($dir);
        touch($dir, time() - 3600);
        $lock = fopen(dirname($this->root), 'r');
        self::assertTrue(flock($lock, LOCK_EX));
        self::assertStringContainsString('busy', $this->batch());
        fclose($lock);
        $this->batch(['--seconds' => 0], 2);
        $this->batch(['--scan' => -1], 2);
        $this->batch(['--delete' => 'invalid'], 2);
        self::assertFileExists($path);
        $this->batch(['--empty-dirs' => true, '--dry-run' => true]);
        self::assertDirectoryExists($dir);
        $this->batch(['--empty-dirs' => true]);
        self::assertDirectoryDoesNotExist($dir);
        self::assertDirectoryExists(dirname($path));
    }

    public function test_refreshed_entry_and_unsafe_paths_are_skipped(): void
    {
        $path = $this->entry(1);
        $this->batch(['--dry-run' => true]);
        file_put_contents($path, (time() + 3600).serialize('new'));
        touch($path, time() - 600);
        $this->batch();
        self::assertFileExists($path);
        config(['cache.stores.file.path' => $this->storage.'/framework/sessions']);
        $this->batch([], 1);
    }
}
