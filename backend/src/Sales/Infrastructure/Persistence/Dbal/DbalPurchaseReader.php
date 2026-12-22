<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Dbal;

use App\Sales\Application\Query\PurchaseListQuery;
use App\Sales\Application\Query\PurchaseReader;
use Doctrine\DBAL\Connection;

final readonly class DbalPurchaseReader implements PurchaseReader
{
    public function __construct(private Connection $connection)
    {
    }

    public function list(PurchaseListQuery $query): array
    {
        $selection = new PurchaseSelection($query->filters);
        $direction = $query->descending ? 'DESC' : 'ASC';
        $order = "p.{$query->sortBy} $direction, p.id $direction";

        // Both counts and rows use one snapshot, even for a page beyond the last match.
        $rows = $this->connection->fetchAllAssociative(<<<SQL
            WITH filtered AS NOT MATERIALIZED ($selection->sql),
            page AS (
                SELECT p.* FROM filtered p ORDER BY $order LIMIT :limit OFFSET :offset
            )
            SELECT totals.matches, p.id, p.reference, c.name AS customer_name, p.total_amount, p.discount_amount,
                   to_char(p.purchased_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS purchased_at
            FROM (SELECT count(*) AS matches FROM filtered) totals
            LEFT JOIN page p ON true
            LEFT JOIN customers c ON c.id = p.customer_id
            ORDER BY $order
            SQL, $selection->parameters + ['limit' => $query->perPage, 'offset' => $query->offset()]);

        $total = (int) $rows[0]['matches'];
        $purchases = [];
        foreach ($rows as $row) {
            if ($row['id'] === null) {
                continue;
            }

            unset($row['matches']);
            $purchases[] = $row;
        }

        return [
            'data' => $purchases,
            'meta' => [
                'page' => $query->page,
                'per_page' => $query->perPage,
                'total' => $total,
                'total_pages' => intdiv($total + $query->perPage - 1, $query->perPage),
            ],
        ];
    }

    public function find(int $id): ?array
    {
        $purchase = $this->connection->fetchAssociative(<<<'SQL'
            SELECT p.id, p.reference, p.total_amount, p.discount_amount, p.notes, p.source,
                   to_char(p.purchased_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS purchased_at,
                   c.id AS customer_id, c.name, c.email, c.cpf
            FROM purchases p
            JOIN customers c ON c.id = p.customer_id
            WHERE p.id = ?
            SQL, [$id]);

        if ($purchase === false) {
            return null;
        }

        $purchase['customer'] = [
            'id' => $purchase['customer_id'],
            'name' => $purchase['name'],
            'email' => $purchase['email'],
            'cpf' => $purchase['cpf'],
        ];
        unset($purchase['customer_id'], $purchase['name'], $purchase['email'], $purchase['cpf']);
        $purchase['items'] = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT i.product_id, p.name, i.quantity, i.unit_price, i.quantity * i.unit_price AS line_total
            FROM purchase_items i
            JOIN products p ON p.id = i.product_id
            WHERE i.purchase_id = ?
            ORDER BY i.id
            SQL, [$id]);

        return $purchase;
    }
}
