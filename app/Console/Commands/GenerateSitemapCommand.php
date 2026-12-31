<?php

namespace App\Console\Commands;

use App\Services\SitemapService;
use Illuminate\Console\Command;

class GenerateSitemapCommand extends Command
{
    protected $signature = 'sitemap:generate {action=tick : init, tick, status, resume, rollback or restore}';
    protected $description = 'Advance one bounded sitemap checkpoint';

    public function handle(SitemapService $service): int
    {
        $action = $this->argument('action');
        if (!in_array($action, ['init','tick','status','resume','rollback','restore'], true)) {
            $this->error('Unknown sitemap operation');
            return self::FAILURE;
        }
        if (ini_set('memory_limit', '80M') === false) {
            throw new \RuntimeException('Cannot enforce sitemap memory limit');
        }
        $result = $service->run($action, PHP_SAPI === 'cli' && !app()->runningUnitTests());
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
