<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales;

use App\Sales\Application\Command\ProcessPurchase\ProcessPurchaseCommand;
use App\Sales\Application\Command\ProcessPurchase\ProcessPurchaseHandler;
use App\Sales\Application\Command\ProcessPurchase\ProcessPurchaseResult;
use App\Sales\Application\Transaction;
use App\Sales\Domain\Exception\DuplicatePurchaseReference;
use App\Sales\Domain\Model\Product;
use App\Sales\Domain\Model\Purchase;
use App\Sales\Domain\Repository\CustomerRepository;
use App\Sales\Domain\Repository\ProductRepository;
use App\Sales\Domain\Repository\PurchaseRepository;
use App\Sales\Domain\ValueObject\PurchaseReference;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ProcessPurchaseHandlerTest extends TestCase
{
    public function testExistingReferenceSkipsTheEntireTransaction(): void
    {
        $purchases = $this->createStub(PurchaseRepository::class);
        $purchases->method('contains')->willReturn(true);
        $transaction = $this->createMock(Transaction::class);
        $transaction->expects(self::never())->method('run');

        $handler = new ProcessPurchaseHandler(
            $purchases,
            $this->createStub(CustomerRepository::class),
            $this->createStub(ProductRepository::class),
            $transaction,
        );

        self::assertSame(ProcessPurchaseResult::Duplicate, $handler($this->command()));
    }

    public function testResolvesUniqueProductsInStableOrderAndKeepsTheOriginalLines(): void
    {
        $customers = $this->createStub(CustomerRepository::class);
        $customers->method('resolveId')->willReturn(7);
        $products = $this->createMock(ProductRepository::class);
        $names = [];
        $products->expects(self::exactly(2))->method('resolveId')->willReturnCallback(
            static function (Product $product) use (&$names): int {
                $names[] = $product->name;

                return count($names);
            },
        );
        $purchases = $this->createMock(PurchaseRepository::class);
        $purchases->expects(self::once())->method('contains')->willReturn(false);
        $purchases->expects(self::once())->method('add')->willReturnCallback(static function (Purchase $purchase): void {
            self::assertSame(7, $purchase->customerId);
            self::assertSame([2, 1, 2], array_column(iterator_to_array($purchase->items), 'productId'));
        });
        $transaction = $this->createMock(Transaction::class);
        $transaction->expects(self::once())->method('run')->willReturnCallback(static fn (Closure $write) => $write());
        $handler = new ProcessPurchaseHandler($purchases, $customers, $products, $transaction);

        self::assertSame(ProcessPurchaseResult::Created, $handler($this->command()));
        self::assertSame(['Alpha', 'Beta'], $names);
    }

    public function testConflictAtTheTransactionBoundaryIsADuplicate(): void
    {
        $purchases = $this->createStub(PurchaseRepository::class);
        $purchases->method('contains')->willReturn(false);
        $transaction = $this->createMock(Transaction::class);
        $transaction->expects(self::once())->method('run')->willThrowException(new DuplicatePurchaseReference());
        $handler = new ProcessPurchaseHandler(
            $purchases,
            $this->createStub(CustomerRepository::class),
            $this->createStub(ProductRepository::class),
            $transaction,
        );

        self::assertSame(ProcessPurchaseResult::Duplicate, $handler($this->command()));
    }

    private function command(): ProcessPurchaseCommand
    {
        return new ProcessPurchaseCommand(
            new PurchaseReference('unit'),
            ['name' => 'Customer', 'email' => 'test@example.invalid', 'cpf' => '01234567890'],
            [
                ['name' => 'Beta', 'quantity' => 1, 'unit_price' => '1'],
                ['name' => 'Alpha', 'quantity' => 2, 'unit_price' => '1'],
                ['name' => 'BETA', 'quantity' => 1, 'unit_price' => '2'],
            ],
            '1',
            '4',
            new DateTimeImmutable('2026-01-01T00:00:00Z'),
        );
    }
}
