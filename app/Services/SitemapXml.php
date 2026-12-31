<?php

namespace App\Services;

final class SitemapXml
{
    public const BYTES = 50000000;
    public const URLS = 10000;
    public const MAPS = 50000;
    public const BASE = 'https://localio.com/';
    private const NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    public static function header(bool $index): string
    {
        $tag = $index ? 'sitemapindex' : 'urlset';
        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<$tag xmlns=\"".self::NS."\">\n";
    }

    public static function end(bool $index): string
    {
        return $index ? "</sitemapindex>\n" : "</urlset>\n";
    }

    public static function entry(string $path, bool $index): string
    {
        $tag = $index ? 'sitemap' : 'url';
        $loc = htmlspecialchars(self::BASE.$path, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        return "  <$tag><loc>$loc</loc></$tag>\n";
    }

    public static function append(string $path, int $offset, string $bytes): void
    {
        // A crash can leave an uncommitted tail. Never truncate a published hard link.
        $stream = fopen($path, 'c+b');
        try {
            $stat = fstat($stream);
            if ($stat['nlink'] !== 1 || $stat['size'] < $offset || !ftruncate($stream, $offset)
                || fseek($stream, $offset) !== 0 || fwrite($stream, $bytes) !== strlen($bytes) || !fflush($stream)) {
                throw new \RuntimeException('Sitemap checkpoint write failed');
            }
        } finally {
            fclose($stream);
        }
    }

    public static function validate(string $path, int $expected, bool $index): string
    {
        clearstatcache(true, $path);
        if (!$expected || $expected > ($index ? self::MAPS : self::URLS) || filesize($path) > self::BYTES) {
            throw new \RuntimeException('Invalid sitemap limits');
        }
        $reader = new \XMLReader();
        if (!$reader->open($path, 'UTF-8', LIBXML_NONET)) {
            throw new \RuntimeException('Unreadable XML');
        }
        $count = 0;
        $end = false;
        $root = $index ? 'sitemapindex' : 'urlset';
        while ($reader->read()) {
            if ($reader->depth === 0 && ($reader->name !== $root || $reader->namespaceURI !== self::NS)) {
                throw new \RuntimeException('Unexpected sitemap root');
            }
            if ($reader->nodeType === \XMLReader::ELEMENT && $reader->depth === 1
                && $reader->name !== ($index ? 'sitemap' : 'url')) {
                throw new \RuntimeException('Unexpected sitemap entry');
            }
            if ($reader->nodeType === \XMLReader::ELEMENT && $reader->name === 'loc') {
                $count++;
            }
            if ($reader->depth === 0 && $reader->nodeType === \XMLReader::END_ELEMENT) {
                $end = true;
            }
        }
        $reader->close();
        if (!$end || $count !== $expected) {
            throw new \RuntimeException('Incomplete XML');
        }
        return hash_file('sha256', $path);
    }
}
