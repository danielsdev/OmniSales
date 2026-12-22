<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Dbal;

use App\Sales\Application\Query\PurchaseFilters;

final readonly class PurchaseSelection
{
    private const array CONDITIONS = [
        'reference' => 'p.reference = :reference',
        'customer_name' => 'strpos(lower(c.name), lower(:customer_name)) > 0',
        'customer_email' => 'strpos(lower(c.email), lower(:customer_email)) > 0',
        'customer_cpf' => 'c.cpf = :customer_cpf',
        'date_from' => "p.purchased_at >= (CAST(:date_from AS date)::timestamp AT TIME ZONE 'UTC')",
        'date_to' => "p.purchased_at < ((CAST(:date_to AS date) + 1)::timestamp AT TIME ZONE 'UTC')",
        'min_amount' => 'p.total_amount >= :min_amount',
        'max_amount' => 'p.total_amount <= :max_amount',
    ];

    public string $sql;
    /** @var array<string, string> */
    public array $parameters;

    public function __construct(PurchaseFilters $filters)
    {
        $this->parameters = $filters->values;
        $conditions = array_intersect_key(self::CONDITIONS, $this->parameters);
        $sql = 'SELECT p.id, p.reference, p.customer_id, p.purchased_at, p.total_amount, p.discount_amount FROM purchases p';
        if (array_intersect(['customer_name', 'customer_email', 'customer_cpf'], array_keys($conditions))) {
            $sql .= ' JOIN customers c ON c.id = p.customer_id';
        }

        $this->sql = $conditions === [] ? $sql : $sql.' WHERE '.implode(' AND ', $conditions);
    }
}
