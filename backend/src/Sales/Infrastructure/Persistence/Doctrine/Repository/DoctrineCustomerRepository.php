<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Repository;

use App\Sales\Domain\Model\Customer;
use App\Sales\Domain\Repository\CustomerRepository;
use Doctrine\DBAL\Connection;
use RuntimeException;

final readonly class DoctrineCustomerRepository implements CustomerRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function resolveId(Customer $customer): int
    {
        $id = $this->connection->fetchOne(
            'INSERT INTO customers (name, email, cpf) VALUES (?, ?, ?)
             ON CONFLICT ON CONSTRAINT uq_customers_cpf DO NOTHING RETURNING id',
            [$customer->name, $customer->email->value, $customer->cpf->digits],
        );

        if ($id !== false) {
            return (int) $id;
        }

        // A separate statement at READ COMMITTED sees the concurrent winner.
        $existing = $this->connection->fetchOne('SELECT id FROM customers WHERE cpf = ?', [$customer->cpf->digits]);
        if ($existing === false) {
            throw new RuntimeException('Could not resolve the existing customer.');
        }

        return (int) $existing;
    }
}
