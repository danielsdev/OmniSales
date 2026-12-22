<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration;

use App\Integration\WooCommerce\WooCommercePurchaseMapper;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WooCommercePurchaseMapperTest extends TestCase
{
    private WooCommercePurchaseMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new WooCommercePurchaseMapper('shop-1');
    }

    public function testUsesOrderIdUtcDateAndPricesBeforeDiscount(): void
    {
        $command = $this->mapper->fromJson($this->order());
        self::assertNotNull($command);
        self::assertSame('woocommerce:shop-1:42', $command->reference->value);
        self::assertSame('woocommerce', $command->source);
        self::assertSame('2026-12-21T21:45:00+00:00', $command->purchasedAt->format(DATE_ATOM));
        self::assertSame('Store pickup', $command->notes);
        self::assertSame([
            'name' => 'Test Customer',
            'email' => 'test@example.invalid',
            'cpf' => '01234567890',
        ], $command->customer);
        self::assertSame([['name' => 'Notebook', 'quantity' => 2, 'unit_price' => '10.00']], $command->items);
        self::assertSame('1.50', $command->discountAmount);
        self::assertSame('18.50', $command->totalAmount);
    }

    public function testPreservesEveryCentAndAllLines(): void
    {
        $command = $this->mapper->fromJson($this->order([
            'status' => 'completed',
            'customer_note' => '',
            'line_items' => [
                ['name' => 'Large', 'quantity' => 2, 'subtotal' => '99999999999999999.98'],
                ['name' => 'Small', 'quantity' => 1, 'subtotal' => '0.01'],
            ],
            'discount_total' => '0',
            'total' => '99999999999999999.99',
        ]));
        self::assertNotNull($command);
        self::assertNull($command->notes);
        self::assertSame(['49999999999999999.99', '0.01'], array_column($command->items, 'unit_price'));
        self::assertSame('0.00', $command->discountAmount);
        self::assertSame('99999999999999999.99', $command->totalAmount);
    }

    #[TestWith(['checkout-draft'])]
    #[TestWith(['pending'])]
    #[TestWith(['on-hold'])]
    #[TestWith(['cancelled'])]
    #[TestWith(['refunded'])]
    public function testIgnoresIneligibleOrdersEvenWithoutBillingDetails(string $status): void
    {
        self::assertNull($this->mapper->fromJson(json_encode(['id' => 42, 'status' => $status], JSON_THROW_ON_ERROR)));
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('invalidOrders')]
    public function testRejectsInvalidOrUnsupportedOrders(array $changes): void
    {
        $this->expectException(DomainException::class);
        $this->mapper->fromJson($this->order($changes));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidOrders(): iterable
    {
        yield 'invalid id' => [['id' => 0]];
        yield 'missing status' => [['status' => null]];
        yield 'unknown currency' => [['currency' => 'USD']];
        yield 'shipping' => [['shipping_total' => '1.00']];
        yield 'tax' => [['total_tax' => '0.01']];
        yield 'fee' => [['fee_lines' => [['total' => '3.00']]]];
        yield 'partial refund' => [['refunds' => [['id' => 10]]]];
        yield 'fractional cent' => [['discount_total' => '1.501']];
        yield 'numeric total' => [['total' => 18.5]];
        yield 'invalid date' => [['date_created_gmt' => '2026-02-30T00:00:00']];
        yield 'malformed date' => [['date_created_gmt' => "2026-01-01T00:00:00\0"]];
        yield 'missing customer' => [['billing' => null]];
        yield 'missing CPF' => [['meta_data' => []]];
        $cpf = ['key' => '_wc_other/arctron/cpf', 'value' => '01234567890'];
        yield 'ambiguous CPF' => [['meta_data' => [$cpf, $cpf]]];
        yield 'invalid CPF' => [['meta_data' => [['key' => $cpf['key'], 'value' => '00000000000']]]];
        yield 'malformed notes' => [['customer_note' => ['test']]];
        yield 'malformed line' => [['line_items' => [false]]];
        yield 'indivisible subtotal' => [['line_items' => [['name' => 'A', 'quantity' => 3, 'subtotal' => '10.00']]]];
        yield 'zero quantity' => [['line_items' => [['name' => 'A', 'quantity' => 0, 'subtotal' => '1.00']]]];
        yield 'fractional quantity' => [['line_items' => [['name' => 'A', 'quantity' => 1.5, 'subtotal' => '3.00']]]];
    }

    /** @param array<string, mixed> $changes */
    private function order(array $changes = []): string
    {
        $json = (string) file_get_contents(__DIR__.'/../../Fixtures/woocommerce-order.json');
        $order = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return json_encode(array_replace($order, $changes), JSON_THROW_ON_ERROR);
    }
}
