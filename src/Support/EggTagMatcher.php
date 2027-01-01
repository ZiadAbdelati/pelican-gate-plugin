<?php

namespace ZiadAbdelati\GateSync\Support;

class EggTagMatcher
{
    /** @var list<string> */
    public const DEFAULT_TAGS = ['minecraft', 'gate'];

    /**
     * Parse the configured allowed egg tags into a normalized, deduplicated
     * list of lowercase tag names.
     *
     * - `null` falls back to {@see self::DEFAULT_TAGS}.
     * - An empty string, empty array, or `false` returns `[]` (no restriction;
     *   all servers are allowed).
     *
     * @return list<string>
     */
    public static function parseAllowedTags(mixed $configured): array
    {
        if ($configured === null) {
            return self::DEFAULT_TAGS;
        }

        if ($configured === false) {
            return [];
        }

        $items = is_array($configured) ? $configured : [$configured];

        return self::normalizeList($items);
    }

    /**
     * Serialize a list of tags into a comma-separated string suitable for
     * storing in the panel's `.env` file.
     */
    public static function serializeTags(mixed $tags): string
    {
        return implode(',', self::parseAllowedTags($tags));
    }

    /**
     * Return true when an egg's tags overlap with the configured allowed tags,
     * or when no tag filter is configured (empty allowed list).
     *
     * @param  array<int|string, mixed>|null  $eggTags
     */
    public static function matches(?array $eggTags, mixed $configuredAllowedTags): bool
    {
        $allowed = self::parseAllowedTags($configuredAllowedTags);

        if ($allowed === []) {
            return true;
        }

        if ($eggTags === null || $eggTags === []) {
            return false;
        }

        $normalizedEggTags = self::normalizeList($eggTags);

        return array_intersect($allowed, $normalizedEggTags) !== [];
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @return list<string>
     */
    private static function normalizeList(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (!is_string($item) && !is_int($item) && !is_float($item)) {
                continue;
            }

            foreach (explode(',', (string) $item) as $part) {
                $clean = strtolower(trim($part));
                if ($clean !== '') {
                    $normalized[] = $clean;
                }
            }
        }

        return array_values(array_unique($normalized));
    }
}
