<?php

declare(strict_types=1);

namespace App\Sales\Domain\ValueObject;

use DomainException;
use SensitiveParameter;

final readonly class Cpf
{
    public string $digits;

    public function __construct(#[SensitiveParameter] string $value)
    {
        $value = mb_trim($value);
        if (!preg_match('/\A(?:[0-9]{11}|[0-9]{3}\.[0-9]{3}\.[0-9]{3}-[0-9]{2})\z/', $value)) {
            throw new DomainException('Invalid CPF.');
        }

        $digits = str_replace(['.', '-'], '', $value);
        if ($digits === str_repeat($digits[0], 11)
            || (int) $digits[9] !== self::checkDigit($digits, 9)
            || (int) $digits[10] !== self::checkDigit($digits, 10)
        ) {
            throw new DomainException('Invalid CPF.');
        }

        $this->digits = $digits;
    }

    private static function checkDigit(#[SensitiveParameter] string $digits, int $length): int
    {
        $sum = 0;
        for ($index = 0; $index < $length; ++$index) {
            $sum += (int) $digits[$index] * ($length + 1 - $index);
        }

        $remainder = $sum % 11;

        return $remainder < 2 ? 0 : 11 - $remainder;
    }
}
