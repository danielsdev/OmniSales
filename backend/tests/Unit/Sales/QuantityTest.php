<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales;

use App\Sales\Domain\ValueObject\Quantity;
use DomainException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    #[TestWith([0])]
    #[TestWith([-1])]
    #[TestWith([2147483648])]
    public function testRejectsValuesOutsideThePositiveIntegerRange(int $value): void
    {
        $this->expectException(DomainException::class);
        new Quantity($value);
    }
}
