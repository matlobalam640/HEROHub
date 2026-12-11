<?php

namespace App\Support;

use Illuminate\Http\Request;

final class ListingPerPage
{
    /** @var list<int> */
    public const OPTIONS = [25, 50, 100, 250];

    public const ALL = 'all';

    /** Safety cap when "All" is selected. */
    public const ALL_CAP = 10000;

    /**
     * Resolve a whitelist-safe page size from ?per_page=.
     *
     * @param  list<int>  $extraAllowed
     */
    public static function resolve(Request $request, int $default = 25, array $extraAllowed = []): int
    {
        $raw = strtolower(trim((string) $request->query('per_page', (string) $default)));
        if ($raw === self::ALL) {
            return self::ALL_CAP;
        }

        $allowed = array_values(array_unique(array_merge(self::OPTIONS, [$default], $extraAllowed)));
        $n = (int) $raw;
        if (in_array($n, $allowed, true) && $n > 0) {
            return $n;
        }

        return $default;
    }

    public static function selectedValue(Request $request, int $default = 25): string
    {
        $raw = strtolower(trim((string) $request->query('per_page', (string) $default)));
        if ($raw === self::ALL) {
            return self::ALL;
        }

        $n = (int) $raw;
        if ($n > 0) {
            return (string) $n;
        }

        return (string) $default;
    }

    public static function isAll(Request $request): bool
    {
        return strtolower(trim((string) $request->query('per_page', ''))) === self::ALL;
    }
}
