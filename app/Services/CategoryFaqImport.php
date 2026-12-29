<?php

namespace App\Services;

use DomainException;
use JsonException;

final class CategoryFaqImport
{
    public const MAX_BYTES = 262144;
    public const MAX_ROWS = 500;

    /** Validate the entire bounded batch before taking the translation lock. */
    public static function parse(mixed $input): array
    {
        if (!is_string($input) || $input === '') {
            throw new DomainException('Choose a JSON file or paste a JSON array first.');
        }
        if (strlen($input) > self::MAX_BYTES) {
            throw new DomainException('The FAQ import exceeds 256 KiB. Split it into smaller files.');
        }

        try {
            $rows = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $input), false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new DomainException('Invalid JSON: '.$e->getMessage());
        }
        if (!is_array($rows) || !$rows || count($rows) > self::MAX_ROWS) {
            throw new DomainException('Expected a JSON array containing 1 to 500 FAQs.');
        }

        $items = [];
        foreach ($rows as $index => $row) {
            $prefix = 'FAQ '.($index + 1).': ';
            if (!is_object($row) || array_diff(array_keys((array) $row), ['category', 'question', 'answer'])) {
                throw new DomainException($prefix.'use an object with question, answer and optional category only.');
            }
            $item = (array) $row + ['category' => 'General'];
            foreach (['category' => 100, 'question' => 500, 'answer' => 5000] as $field => $limit) {
                $value = $item[$field] ?? null;
                if (!is_string($value) || !preg_match('/\S/u', $value) || mb_strlen($value) > $limit
                    || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
                    throw new DomainException($prefix."$field must be non-empty text up to $limit characters.");
                }
                $item[$field] = trim($value);
            }

            // Public FAQ views render answers as HTML. Accept only basic formatting without attributes.
            if (preg_match('~<(?!(?:/?(?:p|b|strong|em|i|ul|ol|li)>|br\s*/?>|[0-9\s]))~i', $item['answer'])
                || !preg_match('/\S/u', html_entity_decode(strip_tags($item['answer'])))) {
                throw new DomainException($prefix.'use a visible answer with plain text or basic formatting without attributes.');
            }
            $items[] = $item;
        }

        return $items;
    }

    private static function key(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)), 'UTF-8');
    }

    /** Preserve original order, spelling, answers and any existing rating keys. */
    public static function merge(array $faqs, array $groups, array $items): array
    {
        $seen = [];
        $names = ['general' => 'General'];
        $added = 0;
        foreach ($groups as $name) {
            $names[self::key($name)] = $name;
        }
        foreach ($faqs as $faq) {
            $seen[self::key($faq['question'])] = true;
            $name = $faq['category'] ?? 'General';
            $names[self::key($name)] ??= $name;
        }
        foreach ($items as $item) {
            $question = self::key($item['question']);
            if (isset($seen[$question])) {
                continue;
            }
            $seen[$question] = true;
            $key = self::key($item['category']);
            if (!isset($names[$key])) {
                $groups[] = $names[$key] = $item['category'];
            }
            $item['category'] = $names[$key];
            $faqs[] = $item;
            $added++;
        }

        return [$faqs, $groups, $added];
    }
}
