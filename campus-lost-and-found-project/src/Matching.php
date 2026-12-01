<?php
declare(strict_types=1);

// Matching rules: pure functions, no database or network, so they are easy to test.
final class Matching
{
    public static function words(string $title): array
    {
        $parts = preg_split('/\W+/u', mb_strtolower($title), -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_filter($parts, fn($w) => mb_strlen($w) > 3));
    }

    // Two items match when one is lost and the other found, both are still open,
    // they share a category, and they share a location or a word in the title.
    public static function isMatch(array $a, array $b): bool
    {
        if ($a['type'] === $b['type'] || !empty($a['done']) || !empty($b['done']) || $a['cat'] !== $b['cat']) {
            return false;
        }
        return $a['loc'] === $b['loc'] || count(array_intersect(self::words($b['title']), self::words($a['title']))) > 0;
    }

    public static function findMatches(array $item, array $others): array
    {
        return array_values(array_filter($others, fn($o) => $o['id'] !== $item['id'] && self::isMatch($item, $o)));
    }
}
