<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

trait Searchable
{
    /**
     * Scope a query to search for a term across one or more columns.
     *
     * Supports multi-word token matching (e.g. "joao silva" matches "João Pedro da Silva"),
     * accent-insensitive search via PostgreSQL's unaccent(), typo tolerance via pg_trgm's
     * word_similarity(), and relevance ordering via similarity().
     * Falls back to multi-token LIKE matching on non-PostgreSQL drivers.
     */
    public function scopeSearch(
        Builder $query,
        ?string $term,
        array|string $columns,
        bool $prioritizeRelevance = true
    ): Builder {
        $trimmed = trim((string) $term);

        if ($trimmed === '' || blank($columns)) {
            return $query;
        }

        $columns = array_values((array) $columns);
        $tokens = preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($tokens === []) {
            return $query;
        }

        $isPgsql = $query->getConnection()->getDriverName() === 'pgsql';

        $query->where(function (Builder $q) use ($columns, $tokens, $trimmed, $isPgsql) {
            $q->where(function (Builder $tokenGroup) use ($columns, $tokens, $isPgsql) {
                foreach ($tokens as $token) {
                    $escaped = $this->escapeLike($token);

                    $tokenGroup->where(function (Builder $colGroup) use ($columns, $escaped, $isPgsql) {
                        foreach ($columns as $column) {
                            if ($isPgsql) {
                                $colGroup->orWhereRaw(
                                    "unaccent(COALESCE({$column}, '')) ILIKE unaccent(?) ESCAPE '\\'",
                                    ["%{$escaped}%"]
                                );
                            } else {
                                $colGroup->orWhereRaw(
                                    "LOWER(COALESCE({$column}, '')) LIKE ? ESCAPE '\\'",
                                    ['%'.mb_strtolower($escaped).'%']
                                );
                            }
                        }
                    });
                }
            });

            if ($isPgsql && mb_strlen($trimmed) >= 3) {
                foreach ($columns as $column) {
                    $q->orWhereRaw(
                        "word_similarity(unaccent(?), unaccent(COALESCE({$column}, ''))) >= 0.45",
                        [$trimmed]
                    );
                }
            }
        });

        if (! $isPgsql) {
            return $query;
        }

        $similarityOrder = $this->buildSimilarityOrder($columns);
        $similarityBindings = array_fill(0, count($columns), $trimmed);

        if ($prioritizeRelevance) {
            $baseQuery = $query->getQuery();
            $existingOrders = $baseQuery->orders ?? [];
            $existingOrderBindings = $baseQuery->bindings['order'] ?? [];

            $query->reorder()->orderByRaw($similarityOrder, $similarityBindings);

            foreach ($existingOrders as $order) {
                $baseQuery->orders[] = $order;
            }
            foreach ($existingOrderBindings as $binding) {
                $baseQuery->bindings['order'][] = $binding;
            }

            return $query;
        }

        return $query->orderByRaw($similarityOrder, $similarityBindings);
    }

    /**
     * Escape LIKE wildcard characters so user input is matched literally.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Build the ORDER BY clause using pg_trgm similarity.
     *
     * For multiple columns, uses GREATEST() to rank by the best match.
     */
    private function buildSimilarityOrder(array $columns): string
    {
        $expressions = array_map(
            fn (string $column) => "similarity(unaccent(COALESCE({$column}, '')), unaccent(?))",
            $columns
        );

        return count($expressions) > 1
            ? 'GREATEST('.implode(', ', $expressions).') DESC'
            : $expressions[0].' DESC';
    }
}
