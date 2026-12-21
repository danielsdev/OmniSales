<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Repository;

use App\Sales\Domain\Model\Product;
use App\Sales\Domain\Repository\ProductRepository;
use Doctrine\DBAL\Connection;
use RuntimeException;

final readonly class DoctrineProductRepository implements ProductRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function resolveId(Product $product): int
    {
        $id = $this->connection->fetchOne(
            'INSERT INTO products (name, normalized_name) VALUES (?, ?)
             ON CONFLICT ON CONSTRAINT uq_products_normalized_name DO NOTHING RETURNING id',
            [$product->name, $product->normalizedName],
        );

        if ($id !== false) {
            return (int) $id;
        }

        $existing = $this->connection->fetchOne(
            'SELECT id FROM products WHERE normalized_name = ?',
            [$product->normalizedName],
        );
        if ($existing === false) {
            throw new RuntimeException('Could not resolve the existing product.');
        }

        return (int) $existing;
    }
}
