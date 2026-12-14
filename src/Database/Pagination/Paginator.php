<?php

declare(strict_types=1);

namespace SmileCore\Database\Pagination;

/**
 * One page of rows plus the metadata a list view needs.
 *
 * Page numbers are 1-based. `lastPage()` is at least 1 so an empty result still renders
 * "halaman 1 dari 1" instead of a zero range.
 *
 * @template T
 */
final class Paginator
{
    /**
     * @param list<T> $items
     */
    public function __construct(
        private readonly array $items,
        private readonly int $total,
        private readonly int $perPage,
        private readonly int $currentPage,
    ) {
    }

    /**
     * @return list<T>
     */
    public function items(): array
    {
        return $this->items;
    }

    public function total(): int
    {
        return $this->total;
    }

    public function perPage(): int
    {
        return $this->perPage;
    }

    public function currentPage(): int
    {
        return $this->currentPage;
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / max(1, $this->perPage)));
    }

    public function hasPages(): bool
    {
        return $this->lastPage() > 1;
    }

    public function hasPrevious(): bool
    {
        return $this->currentPage > 1;
    }

    public function hasNext(): bool
    {
        return $this->currentPage < $this->lastPage();
    }

    public function previousPage(): int
    {
        return max(1, $this->currentPage - 1);
    }

    public function nextPage(): int
    {
        return min($this->lastPage(), $this->currentPage + 1);
    }

    /**
     * 1-based index of the first row on this page (0 when there are no rows).
     */
    public function from(): int
    {
        return $this->items === [] ? 0 : ($this->currentPage - 1) * $this->perPage + 1;
    }

    /**
     * 1-based index of the last row on this page (0 when there are no rows).
     */
    public function to(): int
    {
        return $this->items === [] ? 0 : $this->from() + count($this->items) - 1;
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }
}
