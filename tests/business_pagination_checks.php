<?php

use App\Services\BusinessPaginator;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Http\Request;

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__.'/../vendor/autoload.php';

$db = new Manager();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
Container::setInstance($db->getContainer());
$db->getContainer()->instance('request', Request::create('/en-us/top-rated?sortBy=most_reviewed'));
$conn = $db->getConnection();
$conn->statement('CREATE TABLE ranked (id INTEGER PRIMARY KEY)');
$conn->table('ranked')->insert(array_map(fn ($id) => ['id' => $id], range(1, 100)));
$conn->enableQueryLog();

foreach ([4, 10] as $size) {
    foreach ([0, 1, 4, 5, 8, 10, 11, 28, 29, 70, 71, 100] as $count) {
        $ordered = $count ? range($count, 1) : [];
        $last = (int) ceil($count / $size);
        for ($page = 1; $page <= $last + 1; $page++) {
            $conn->flushQueryLog();
            $query = $conn->table('ranked')->where('id', '<=', $count)->orderByDesc('id');
            foreach ([$query, collect($ordered)] as $source) {
                $p = BusinessPaginator::window($source, $page, $size);
                $expected = array_slice($ordered, ($page - 1) * $size, $size);
                $end = max(1, $page - 3) + 6;
                if ($p->items() !== $expected || $p->hasMorePages() !== ($page < $last)
                    || $p->continues !== ($last > $end)
                    || $p->windowEnd !== max($page, min($last, $end))) {
                    throw new RuntimeException("Invalid page $page, size $size, count $count");
                }
            }
            $log = $conn->getQueryLog();
            $limit = ($end - $page + 1) * $size + 1;
            if (count($log) !== 1 || !str_contains($log[0]['query'], "limit $limit ")
                || str_contains(strtolower($log[0]['query']), 'count(')) {
                throw new RuntimeException('Expected a single bounded query without a total');
            }
        }
    }
}
echo "Business pagination checks passed.\n";
