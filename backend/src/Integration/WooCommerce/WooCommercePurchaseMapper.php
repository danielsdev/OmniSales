<?php

declare(strict_types=1);

namespace App\Integration\WooCommerce;

use App\Sales\Application\Command\ProcessPurchase\ProcessPurchaseCommand;
use App\Sales\Domain\ValueObject\Cpf;
use App\Sales\Domain\ValueObject\Money;
use App\Sales\Domain\ValueObject\PurchaseReference;
use App\Sales\Domain\ValueObject\Quantity;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use SensitiveParameter;
use stdClass;

/**
 * @phpstan-import-type CustomerData from ProcessPurchaseCommand
 * @phpstan-import-type ItemData from ProcessPurchaseCommand
 */
final readonly class WooCommercePurchaseMapper
{
    public function __construct(private string $storeId)
    {
        if (!preg_match('/\A[a-z0-9_-]{1,64}\z/', $storeId)) {
            throw new InvalidArgumentException('Invalid WooCommerce store identifier.');
        }
    }

    public function fromJson(#[SensitiveParameter] string $body): ?ProcessPurchaseCommand
    {
        $order = json_decode($body, flags: JSON_THROW_ON_ERROR);
        if (!$order instanceof stdClass || !is_int($order->id ?? null) || $order->id < 1) {
            throw new DomainException('Expected an order with a positive ID.');
        }

        if (!in_array($this->text($order->status ?? null), ['processing', 'completed'], true)) {
            return null;
        }

        $this->checkPricing($order);
        $notes = $this->text($order->customer_note ?? '');

        return new ProcessPurchaseCommand(
            new PurchaseReference("woocommerce:{$this->storeId}:{$order->id}"),
            $this->customer($order),
            array_map($this->item(...), $this->list($order->line_items ?? null)),
            $this->amount($order->discount_total ?? null)->toDecimal(),
            $this->amount($order->total ?? null)->toDecimal(),
            $this->createdAt($this->text($order->date_created_gmt ?? null)),
            $notes === '' ? null : $notes,
            'woocommerce',
        );
    }

    private function checkPricing(stdClass $order): void
    {
        $zero = Money::fromDecimal('0');
        if (($order->currency ?? null) !== 'BRL'
            || !$this->amount($order->shipping_total ?? null)->equals($zero)
            || !$this->amount($order->total_tax ?? null)->equals($zero)
            || ($order->fee_lines ?? null) !== []
            || ($order->refunds ?? null) !== []
        ) {
            throw new DomainException('Expected a BRL order without shipping costs, taxes, fees or refunds.');
        }
    }

    /** @return CustomerData */
    private function customer(stdClass $order): array
    {
        $billing = $order->billing ?? null;
        if (!$billing instanceof stdClass) {
            throw new DomainException('Missing billing details.');
        }

        $firstName = $this->text($billing->first_name ?? null);
        $lastName = $this->text($billing->last_name ?? null);

        return [
            'name' => mb_trim($firstName.' '.$lastName),
            'email' => $this->text($billing->email ?? null),
            'cpf' => $this->cpf($this->list($order->meta_data ?? null))->digits,
        ];
    }

    /** @param list<mixed> $metadata */
    private function cpf(array $metadata): Cpf
    {
        $fields = array_filter($metadata, static fn (mixed $field): bool => ($field->key ?? null) === '_wc_other/arctron/cpf');
        if (count($fields) !== 1) {
            throw new DomainException('Expected exactly one CPF field.');
        }

        return new Cpf($this->text(reset($fields)->value ?? null));
    }

    /** @return ItemData */
    private function item(mixed $line): array
    {
        if (!$line instanceof stdClass || !is_int($line->quantity ?? null)) {
            throw new DomainException('Expected a product with an integer quantity.');
        }

        $quantity = new Quantity($line->quantity);
        // The WooCommerce price can already include the discount. Only subtotal is gross.
        $subtotal = $this->amount($line->subtotal ?? null);

        return [
            'name' => $this->text($line->name ?? null),
            'quantity' => $quantity->value,
            'unit_price' => $subtotal->exactUnitPrice($quantity)->toDecimal(),
        ];
    }

    private function createdAt(string $value): DateTimeImmutable
    {
        $format = 'Y-m-d\TH:i:s';
        if (str_contains($value, "\0") || str_starts_with($value, '0000')) {
            throw new DomainException('Invalid order date.');
        }

        $date = DateTimeImmutable::createFromFormat('!'.$format, $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format($format) !== $value) {
            throw new DomainException('Invalid order date.');
        }

        return $date;
    }

    private function amount(mixed $value): Money
    {
        return Money::fromDecimal($this->text($value));
    }

    private function text(#[SensitiveParameter] mixed $value): string
    {
        if (!is_string($value)) {
            throw new DomainException('Missing or invalid text field in order.');
        }

        return $value;
    }

    /** @return list<mixed> */
    private function list(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new DomainException('Expected an array in order.');
        }

        return $value;
    }
}
