<?php

declare(strict_types=1);

namespace App\Analytics\Infrastructure\Persistence;

use App\Analytics\Application\Query\PurchaseMetrics;
use App\Sales\Application\Query\PurchaseFilters;
use App\Sales\Infrastructure\Persistence\Dbal\PurchaseSelection;
use Doctrine\DBAL\Connection;
use RuntimeException;

final readonly class DbalPurchaseMetrics implements PurchaseMetrics
{
    public function __construct(private Connection $connection)
    {
    }

    public function summary(PurchaseFilters $filters): array
    {
        $selection = new PurchaseSelection($filters);
        // Aggregate the headers and lines separately so a multi-line purchase contributes only once.
        $row = $this->connection->fetchAssociative(<<<SQL
            WITH filtered AS ($selection->sql),
            headers AS (
                SELECT count(*) AS purchase_count,
                       coalesce(sum(total_amount), 0.00) AS total_amount,
                       coalesce(sum(discount_amount), 0.00) AS total_discount
                FROM filtered
            ),
            lines AS (
                SELECT coalesce(sum(i.quantity * i.unit_price), 0.00) AS total_product_amount,
                       coalesce(sum(i.quantity), 0) AS units_sold
                FROM filtered p JOIN purchase_items i ON i.purchase_id = p.id
            )
            SELECT * FROM headers CROSS JOIN lines
            SQL, $selection->parameters);

        if ($row === false) {
            throw new RuntimeException('Missing purchase summary.');
        }

        return [
            'purchase_count' => $row['purchase_count'],
            'total_amount' => $row['total_amount'],
            'average_amount' => self::average($row['total_amount'], $row['purchase_count']),
            'total_discount' => $row['total_discount'],
            'average_discount' => self::average($row['total_discount'], $row['purchase_count']),
            'total_product_amount' => $row['total_product_amount'],
            'average_unit_price' => self::average($row['total_product_amount'], $row['units_sold']),
            'units_sold' => $row['units_sold'],
        ];
    }

    public function customers(PurchaseFilters $filters): array
    {
        $selection = new PurchaseSelection($filters);
        $rows = $this->connection->fetchAllAssociative(<<<SQL
            WITH filtered AS ($selection->sql)
            SELECT c.id AS customer_id, c.name AS customer_name, count(*) AS purchase_count,
                   sum(p.total_amount) AS total_amount
            FROM filtered p JOIN customers c ON c.id = p.customer_id
            GROUP BY c.id
            ORDER BY total_amount DESC, c.id
            SQL, $selection->parameters);

        return array_map(self::withAverage(...), $rows);
    }

    public function products(PurchaseFilters $filters): array
    {
        $selection = new PurchaseSelection($filters);
        $rows = $this->connection->fetchAllAssociative(<<<SQL
            WITH filtered AS ($selection->sql)
            SELECT product.id AS product_id, product.name AS product_name,
                   count(DISTINCT i.purchase_id) AS purchase_count, sum(i.quantity) AS units_sold,
                   sum(i.quantity * i.unit_price) AS total_amount
            FROM filtered p
            JOIN purchase_items i ON i.purchase_id = p.id
            JOIN products product ON product.id = i.product_id
            GROUP BY product.id
            ORDER BY total_amount DESC, product.id
            SQL, $selection->parameters);

        return array_map(self::withAverage(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, int|string>
     */
    private static function withAverage(array $row): array
    {
        $row['average_amount'] = self::average($row['total_amount'], $row['purchase_count']);

        return $row;
    }

    /** @param numeric-string $total */
    private static function average(string $total, int $count): string
    {
        if ($count === 0) {
            return '0.00';
        }

        // Keep the first fractional cent and round once, including for totals above the per-sale limit.
        return bcround(bcdiv($total, (string) $count, 3), 2);
    }
}
