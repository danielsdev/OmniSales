<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class PurchaseWriteTestCase extends KernelTestCase
{
    protected Connection $database;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        self::assertStringEndsWith('_test', $connection->fetchOne('SELECT current_database()'));
        $this->database = $connection;
        $this->database->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->database) && $this->database->isTransactionActive()) {
            $this->database->rollBack();
        }

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    protected function counts(): array
    {
        $counts = $this->database->fetchAssociative(
            'SELECT (SELECT count(*) FROM purchases) AS purchases, (SELECT count(*) FROM purchase_items) AS items,
                    (SELECT count(*) FROM customers) AS customers, (SELECT count(*) FROM products) AS products',
        );
        self::assertIsArray($counts);

        return $counts;
    }
}
