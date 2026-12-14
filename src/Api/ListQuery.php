<?php

declare(strict_types=1);

namespace SmileCore\Api;

use Psr\Http\Message\ServerRequestInterface;
use SmileCore\Database\Pagination\Paginator;
use SmileCore\Database\Query\QueryBuilder;

/**
 * Builds a list query from query-string parameters using explicit allowlists.
 *
 * Nothing from the request becomes an identifier unless the developer declared it in
 * `sortable`, `filterable`, or `searchable`; unknown keys are a 400 instead of being
 * silently ignored.
 */
final class ListQuery
{
    private const MAX_PER_PAGE = 100;

    private const MAX_SORT_COLUMNS = 3;

    private const MAX_FILTER_VALUES = 50;

    private const MAX_SEARCH_LENGTH = 100;

    /**
     * @param list<array{column: string, direction: string}> $sorts
     * @param array<string, mixed> $filters
     * @param list<string> $searchColumns
     */
    private function __construct(
        public readonly int $page,
        public readonly int $perPage,
        public readonly array $sorts,
        public readonly array $filters,
        public readonly ?string $search,
        private readonly array $searchColumns,
    ) {
    }

    /**
     * @param array{
     *     sortable?: list<string>,
     *     filterable?: list<string>,
     *     searchable?: list<string>,
     *     default_sort?: string,
     *     per_page?: int,
     *     max_per_page?: int
     * } $options
     */
    public static function fromRequest(ServerRequestInterface $request, array $options = []): self
    {
        $params = self::queryParams($request);
        $sortable = self::columnList($options['sortable'] ?? []);
        $filterable = self::columnList($options['filterable'] ?? []);
        $searchable = self::columnList($options['searchable'] ?? []);
        $maxPerPage = isset($options['max_per_page']) ? max(1, min(self::MAX_PER_PAGE, $options['max_per_page'])) : 25;
        $defaultPerPage = isset($options['per_page']) ? max(1, min($maxPerPage, $options['per_page'])) : 15;

        $page = self::intParam($params, 'page', 1, 1, 1_000_000);
        $perPage = self::intParam($params, 'per_page', $defaultPerPage, 1, $maxPerPage);
        $sorts = self::parseSorts(self::stringParam($params, 'sort'), $sortable, $options['default_sort'] ?? '');
        $filters = self::parseFilters($params['filter'] ?? null, $filterable);
        $search = self::parseSearch(self::stringParam($params, 'q'), $searchable);

        return new self($page, $perPage, $sorts, $filters, $search, $searchable);
    }

    public function apply(QueryBuilder $query): QueryBuilder
    {
        foreach ($this->filters as $column => $value) {
            if (is_array($value)) {
                /** @var list<mixed> $value */
                $query->whereIn($column, $value);

                continue;
            }

            $query->where($column, $value);
        }

        if ($this->search !== null && $this->searchColumns !== []) {
            $pattern = '%' . addcslashes($this->search, '%_\\') . '%';
            $conditions = [];

            foreach ($this->searchColumns as $column) {
                $conditions[] = [$column, 'like', $pattern];
            }

            $query->whereAny($conditions);
        }

        foreach ($this->sorts as $sort) {
            $query->orderBy($sort['column'], $sort['direction']);
        }

        return $query;
    }

    /**
     * @return Paginator<array<string, mixed>>
     */
    public function paginate(QueryBuilder $query): Paginator
    {
        return $this->apply($query)->paginate($this->perPage, $this->page);
    }

    /**
     * @param Paginator<mixed> $page
     *
     * @return array<string, mixed>
     */
    public function meta(Paginator $page): array
    {
        return [
            'pagination' => ApiResponse::pagination($page),
            'sort' => array_map(
                static fn (array $sort): string => ($sort['direction'] === 'desc' ? '-' : '') . $sort['column'],
                $this->sorts,
            ),
            'filters' => $this->filters,
            'search' => $this->search,
        ];
    }

    /**
     * Requests built by PHP populate query params from the URI; a manually constructed
     * PSR-7 request may not, so parse the query string as a fallback.
     *
     * @return array<string, mixed>
     */
    private static function queryParams(ServerRequestInterface $request): array
    {
        $params = $request->getQueryParams();

        if ($params !== []) {
            return $params;
        }

        $query = $request->getUri()->getQuery();

        if ($query === '') {
            return [];
        }

        parse_str($query, $parsed);
        $normalized = [];

        foreach ($parsed as $key => $value) {
            if (is_string($key)) {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function intParam(array $params, string $key, int $default, int $min, int $max): int
    {
        $value = $params[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        if (!is_string($value) || preg_match('/^\d{1,7}$/', $value) !== 1) {
            throw new ApiException('invalid_query_parameter', sprintf('Parameter "%s" harus bilangan bulat positif.', $key), 400);
        }

        return max($min, min($max, (int) $value));
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function stringParam(array $params, string $key): ?string
    {
        $value = $params[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            throw new ApiException('invalid_query_parameter', sprintf('Parameter "%s" harus string.', $key), 400);
        }

        return $value;
    }

    /**
     * @param list<string> $sortable
     *
     * @return list<array{column: string, direction: string}>
     */
    private static function parseSorts(?string $sort, array $sortable, string $default): array
    {
        $value = trim($sort ?? $default);

        if ($value === '') {
            return [];
        }

        $parts = array_values(array_filter(
            array_map('trim', explode(',', $value)),
            static fn (string $part): bool => $part !== '',
        ));

        if (count($parts) > self::MAX_SORT_COLUMNS) {
            throw new ApiException(
                'invalid_sort',
                sprintf('Maksimal %d kolom sort.', self::MAX_SORT_COLUMNS),
                400,
                ['allowed' => $sortable],
            );
        }

        $sorts = [];

        foreach ($parts as $part) {
            $direction = 'asc';

            if (str_starts_with($part, '-')) {
                $direction = 'desc';
                $part = substr($part, 1);
            }

            if (!in_array($part, $sortable, true)) {
                throw new ApiException(
                    'invalid_sort',
                    sprintf('Kolom sort "%s" tidak diizinkan.', $part),
                    400,
                    ['allowed' => $sortable],
                );
            }

            $sorts[$part] = ['column' => $part, 'direction' => $direction];
        }

        return array_values($sorts);
    }

    /**
     * @param list<string> $filterable
     *
     * @return array<string, mixed>
     */
    private static function parseFilters(mixed $raw, array $filterable): array
    {
        if ($raw === null) {
            return [];
        }

        if (!is_array($raw)) {
            throw new ApiException('invalid_filter', 'Parameter "filter" harus object.', 400, ['allowed' => $filterable]);
        }

        $filters = [];

        foreach ($raw as $column => $value) {
            if (!is_string($column) || !in_array($column, $filterable, true)) {
                throw new ApiException(
                    'invalid_filter',
                    sprintf('Filter "%s" tidak diizinkan.', is_string($column) ? $column : (string) $column),
                    400,
                    ['allowed' => $filterable],
                );
            }

            $filters[$column] = self::filterValue($column, $value);
        }

        return $filters;
    }

    private static function filterValue(string $column, mixed $value): mixed
    {
        if (is_int($value) || is_float($value) || is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            $value = trim($value);

            if ($value === '' || strlen($value) > 200) {
                throw new ApiException('invalid_filter', sprintf('Nilai filter "%s" tidak valid.', $column), 400);
            }

            if (!str_contains($value, ',')) {
                return $value;
            }

            $values = array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $item): bool => $item !== ''));
        } elseif (is_array($value)) {
            $values = [];

            foreach ($value as $item) {
                if (!is_scalar($item)) {
                    throw new ApiException('invalid_filter', sprintf('Nilai filter "%s" harus skalar.', $column), 400);
                }

                $values[] = is_bool($item) ? (string) (int) $item : (string) $item;
            }
        } else {
            throw new ApiException('invalid_filter', sprintf('Nilai filter "%s" harus skalar atau daftar.', $column), 400);
        }

        if ($values === [] || count($values) > self::MAX_FILTER_VALUES) {
            throw new ApiException(
                'invalid_filter',
                sprintf('Filter "%s" harus berisi 1–%d nilai.', $column, self::MAX_FILTER_VALUES),
                400,
            );
        }

        return $values;
    }

    /**
     * @param list<string> $searchable
     */
    private static function parseSearch(?string $search, array $searchable): ?string
    {
        $search = $search === null ? null : trim($search);

        if ($search === null || $search === '') {
            return null;
        }

        if ($searchable === []) {
            throw new ApiException('invalid_search', 'Endpoint ini tidak mendukung pencarian (?q).', 400);
        }

        if (mb_strlen($search) > self::MAX_SEARCH_LENGTH) {
            throw new ApiException('invalid_search', sprintf('Pencarian maksimal %d karakter.', self::MAX_SEARCH_LENGTH), 400);
        }

        return $search;
    }

    /**
     * @param mixed $value
     *
     * @return list<string>
     */
    private static function columnList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, static fn (mixed $column): bool => is_string($column) && $column !== ''));
    }
}
