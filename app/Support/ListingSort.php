<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class ListingSort
{
    /**
     * Apply a whitelist-safe sort from query params.
     *
     * @param  array<string, string|\Closure(Builder, string): void>  $columns
     * @return array{sort: string, direction: string}
     */
    public static function apply(
        Builder $query,
        Request $request,
        array $columns,
        string $defaultSort,
        string $defaultDirection = 'desc',
        string $tieBreaker = 'id',
    ): array {
        $requestedSort = (string) $request->query('sort', $defaultSort);
        $sort = array_key_exists($requestedSort, $columns) ? $requestedSort : $defaultSort;
        $usingDefaultSort = $sort === $defaultSort && $requestedSort !== $defaultSort;

        $direction = strtolower((string) $request->query('direction', $defaultDirection));
        if (! in_array($direction, ['asc', 'desc'], true) || $usingDefaultSort) {
            $direction = $defaultDirection;
        }

        $column = $columns[$sort];
        if ($column instanceof \Closure) {
            $column($query, $direction);
        } else {
            $query->orderBy($column, $direction);
        }

        if ($tieBreaker !== '') {
            $orderedByTie = is_string($column) && $column === $tieBreaker;
            if (! $orderedByTie && $sort !== $tieBreaker) {
                $query->orderBy($tieBreaker, $direction === 'asc' ? 'asc' : 'desc');
            }
        }

        return [
            'sort' => $sort,
            'direction' => $direction,
        ];
    }

    /**
     * Params to preserve in listing-search / filter forms.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, string>
     */
    public static function preserveParams(Request $request, array $extra = []): array
    {
        $params = array_merge([
            'sort' => $request->query('sort'),
            'direction' => $request->query('direction'),
        ], $extra);

        $out = [];
        foreach ($params as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $out[(string) $key] = is_scalar($value) ? (string) $value : '';
        }

        return $out;
    }
}
