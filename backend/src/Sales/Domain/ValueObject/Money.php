<?php

declare(strict_types=1);

namespace App\Sales\Domain\ValueObject;

use DomainException;

final readonly class Money
{
    private const string MAXIMUM = '99999999999999999.99';
    private const int SCALE = 2;

    /** @param numeric-string $amount */
    private function __construct(private string $amount)
    {
        if (bccomp($amount, '0', self::SCALE) < 0 || bccomp($amount, self::MAXIMUM, self::SCALE) > 0) {
            throw new DomainException('Amount is outside the supported BRL range.');
        }
    }

    public static function fromDecimal(string $amount): self
    {
        if (!preg_match('/\A[0-9]{1,17}(?:\.[0-9]{1,2})?\z/', $amount)) {
            throw new DomainException('Expected a non-negative BRL amount with at most two decimal places.');
        }

        /** @var numeric-string $amount */
        return new self(bcadd($amount, '0', self::SCALE));
    }

    public function add(self $other): self
    {
        return new self(bcadd($this->amount, $other->amount, self::SCALE));
    }

    public function subtract(self $other): self
    {
        return new self(bcsub($this->amount, $other->amount, self::SCALE));
    }

    public function multiply(Quantity $quantity): self
    {
        return new self(bcmul($this->amount, (string) $quantity->value, self::SCALE));
    }

    public function exactUnitPrice(Quantity $quantity): self
    {
        $price = new self(bcdiv($this->amount, (string) $quantity->value, self::SCALE));
        if (!$price->multiply($quantity)->equals($this)) {
            throw new DomainException('The unit price must be exact to the cent.');
        }

        return $price;
    }

    public function equals(self $other): bool
    {
        return $this->amount === $other->amount;
    }

    public function isGreaterThan(self $other): bool
    {
        return bccomp($this->amount, $other->amount, self::SCALE) > 0;
    }

    public function toDecimal(): string
    {
        return $this->amount;
    }
}
