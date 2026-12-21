<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SalesSchemaTest extends KernelTestCase
{
    private Connection $database;
    private int $customerId;
    private int $productId;
    private int $purchaseId;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        self::assertStringEndsWith('_test', $connection->fetchOne('SELECT current_database()'));
        $this->database = $connection;
        $this->database->beginTransaction();

        $this->customerId = (int) $this->database->fetchOne(
            'INSERT INTO customers (name, email, cpf) VALUES (?, ?, ?) RETURNING id',
            ['Test Customer', 'test@example.invalid', '01234567890'],
        );
        $this->productId = (int) $this->database->fetchOne(
            "INSERT INTO products (name, normalized_name) VALUES ('Test Product', 'test product') RETURNING id",
        );
        $this->purchaseId = (int) $this->database->fetchOne(
            "INSERT INTO purchases (reference, customer_id, total_amount, discount_amount, purchased_at)
             VALUES ('schema-test', ?, '99999999999999999.99', 0, '2026-01-01T23:00:00-03:00') RETURNING id",
            [$this->customerId],
        );
        $this->database->executeStatement(
            "INSERT INTO purchase_items (purchase_id, product_id, quantity, unit_price)
             VALUES (?, ?, 3, '33333333333333333.33')",
            [$this->purchaseId, $this->productId],
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->database) && $this->database->isTransactionActive()) {
            $this->database->rollBack();
        }
        parent::tearDown();
    }

    public function testPreservesTheFullDecimalRangeAndTheInstantOfSale(): void
    {
        $row = $this->database->fetchAssociative(
            "SELECT p.total_amount, i.unit_price, i.quantity * i.unit_price AS subtotal,
                    to_char(p.purchased_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') AS utc
             FROM purchases p JOIN purchase_items i ON i.purchase_id = p.id WHERE p.id = ?",
            [$this->purchaseId],
        );

        self::assertSame([
            'total_amount' => '99999999999999999.99',
            'unit_price' => '33333333333333333.33',
            'subtotal' => '99999999999999999.99',
            'utc' => '2026-01-02 02:00:00',
        ], $row);
    }

    public function testTheReferenceIsUniqueEvenWhenSourceAndTotalDiffer(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage('uq_purchases_reference');
        $this->database->executeStatement(
            "INSERT INTO purchases (reference, customer_id, total_amount, discount_amount, purchased_at, source)
             VALUES ('schema-test', ?, 1, 0, now(), 'another_source')",
            [$this->customerId],
        );
    }

    public function testCannotRegisterTheSameCustomerTwice(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);
        $this->database->executeStatement(
            'INSERT INTO customers (name, email, cpf) VALUES (?, ?, ?)',
            ['Other', 'other@example.invalid', '01234567890'],
        );
    }

    public function testCannotRegisterTheSameNormalizedProductTwice(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);
        $this->database->executeStatement(
            "INSERT INTO products (name, normalized_name) VALUES ('TEST PRODUCT', 'test product')",
        );
    }

    #[DataProvider('invalidChanges')]
    public function testRejectsInvalidChanges(string $table, string $column, int|string $value, string $state): void
    {
        $criteria = $table === 'purchases' ? ['id' => $this->purchaseId] : ['purchase_id' => $this->purchaseId];

        try {
            $this->database->update($table, [$column => $value], $criteria);
            self::fail('The database accepted an invalid change.');
        } catch (DriverException $error) {
            self::assertSame($state, $error->getSQLState());
        }
    }

    /** @return iterable<string, array{string, string, int|string, string}> */
    public static function invalidChanges(): iterable
    {
        yield 'customer FK' => ['purchases', 'customer_id', -1, '23503'];
        yield 'product FK' => ['purchase_items', 'product_id', -1, '23503'];
        yield 'purchase FK' => ['purchase_items', 'purchase_id', -1, '23503'];
        yield 'empty reference' => ['purchases', 'reference', ' ', '23514'];
        yield 'negative total' => ['purchases', 'total_amount', '-0.01', '23514'];
        yield 'negative discount' => ['purchases', 'discount_amount', '-0.01', '23514'];
        yield 'invalid number' => ['purchases', 'total_amount', 'NaN', '23514'];
        yield 'excessive amount' => ['purchases', 'total_amount', '100000000000000000.00', '22003'];
        yield 'subtotal overflow' => ['purchases', 'discount_amount', '0.01', '23514'];
        yield 'negative price' => ['purchase_items', 'unit_price', '-0.01', '23514'];
        yield 'zero quantity' => ['purchase_items', 'quantity', 0, '23514'];
        yield 'line overflow' => ['purchase_items', 'quantity', 4, '23514'];
    }
}
