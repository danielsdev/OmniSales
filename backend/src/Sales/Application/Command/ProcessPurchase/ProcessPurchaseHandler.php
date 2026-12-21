<?php

declare(strict_types=1);

namespace App\Sales\Application\Command\ProcessPurchase;

use App\Sales\Application\Transaction;
use App\Sales\Domain\Exception\DuplicatePurchaseReference;
use App\Sales\Domain\Model\Customer;
use App\Sales\Domain\Model\Product;
use App\Sales\Domain\Model\Purchase;
use App\Sales\Domain\Model\PurchaseItem;
use App\Sales\Domain\Model\PurchaseItems;
use App\Sales\Domain\Repository\CustomerRepository;
use App\Sales\Domain\Repository\ProductRepository;
use App\Sales\Domain\Repository\PurchaseRepository;
use App\Sales\Domain\ValueObject\Cpf;
use App\Sales\Domain\ValueObject\Email;
use App\Sales\Domain\ValueObject\Money;
use App\Sales\Domain\ValueObject\Quantity;

final readonly class ProcessPurchaseHandler
{
    public function __construct(
        private PurchaseRepository $purchases,
        private CustomerRepository $customers,
        private ProductRepository $products,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(ProcessPurchaseCommand $command): ProcessPurchaseResult
    {
        if ($this->purchases->contains($command->reference)) {
            return ProcessPurchaseResult::Duplicate;
        }

        try {
            $this->transaction->run(function () use ($command): void {
                $this->register($command);
            });
        } catch (DuplicatePurchaseReference) {
            // Only acknowledge a losing writer after its transaction has rolled back.
            return ProcessPurchaseResult::Duplicate;
        }

        return ProcessPurchaseResult::Created;
    }

    private function register(ProcessPurchaseCommand $command): void
    {
        $customer = new Customer(
            $command->customer['name'],
            new Email($command->customer['email']),
            new Cpf($command->customer['cpf']),
        );
        $customerId = $this->customers->resolveId($customer);
        $this->purchases->add(new Purchase(
            $command->reference,
            $customerId,
            $this->resolveItems($command),
            Money::fromDecimal($command->discountAmount),
            Money::fromDecimal($command->totalAmount),
            $command->purchasedAt,
            $command->notes,
            $command->source,
        ));
    }

    private function resolveItems(ProcessPurchaseCommand $command): PurchaseItems
    {
        $products = [];
        $keys = [];
        foreach ($command->items as $line) {
            $product = new Product($line['name']);
            $products[$product->normalizedName] ??= $product;
            $keys[] = $product->normalizedName;
        }

        // Concurrent purchases must acquire product keys in the same order.
        ksort($products, SORT_STRING);
        $ids = array_map($this->products->resolveId(...), $products);
        $items = [];
        foreach ($command->items as $index => $line) {
            $items[] = new PurchaseItem(
                $ids[$keys[$index]],
                new Quantity($line['quantity']),
                Money::fromDecimal($line['unit_price']),
            );
        }

        return new PurchaseItems(...$items);
    }
}
