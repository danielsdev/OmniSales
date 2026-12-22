<?php

declare(strict_types=1);

namespace App\Sales\Application\Query;

use DomainException;

final readonly class PurchaseListQuery
{
    public PurchaseFilters $filters;
    public int $page;
    public int $perPage;
    public string $sortBy;
    public bool $descending;

    /** @param array<string, mixed> $parameters */
    public function __construct(array $parameters)
    {
        $this->page = self::positiveInteger($parameters['page'] ?? '1', 2_147_483_647);
        $this->perPage = self::positiveInteger($parameters['per_page'] ?? '20', 100);
        $sort = $parameters['sort'] ?? '-purchased_at';
        if (!is_string($sort) || !preg_match('/\A-?(purchased_at|reference|total_amount|discount_amount)\z/', $sort, $parts)) {
            throw new DomainException('Unknown purchase sort order.');
        }

        $this->sortBy = $parts[1];
        $this->descending = str_starts_with($sort, '-');
        unset($parameters['page'], $parameters['per_page'], $parameters['sort']);
        $this->filters = new PurchaseFilters($parameters);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    private static function positiveInteger(mixed $value, int $maximum): int
    {
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/', $value) || (int) $value > $maximum) {
            throw new DomainException('Invalid page or page size.');
        }

        return (int) $value;
    }
}
