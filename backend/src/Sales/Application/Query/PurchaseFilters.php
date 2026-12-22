<?php

declare(strict_types=1);

namespace App\Sales\Application\Query;

use App\Sales\Domain\ValueObject\Cpf;
use App\Sales\Domain\ValueObject\Money;
use App\Sales\Domain\ValueObject\PurchaseReference;
use DomainException;

final readonly class PurchaseFilters
{
    /** @var array<string, string> */
    public array $values;

    /** @param array<string, mixed> $parameters */
    public function __construct(array $parameters)
    {
        $values = [];
        foreach ($parameters as $key => $value) {
            $values[$key] = self::normalize($key, $value);
        }

        if (isset($values['date_from'], $values['date_to']) && $values['date_from'] > $values['date_to']) {
            throw new DomainException('The start date must not exceed the end date.');
        }

        if (isset($values['min_amount'], $values['max_amount'])
            && Money::fromDecimal($values['min_amount'])->isGreaterThan(Money::fromDecimal($values['max_amount']))
        ) {
            throw new DomainException('The minimum amount must not exceed the maximum amount.');
        }

        $this->values = $values;
    }

    private static function normalize(string|int $key, mixed $input): string
    {
        if (!is_string($input) || !preg_match('/\A[^\p{Cc}]{1,255}\z/u', $input) || mb_trim($input) === '') {
            throw new DomainException('Expected a non-empty filter of at most 255 characters.');
        }

        $value = mb_trim($input);

        return match ($key) {
            'reference' => (new PurchaseReference($value))->value,
            'customer_cpf' => (new Cpf($value))->digits,
            'customer_name', 'customer_email' => $value,
            'date_from', 'date_to' => self::date($value),
            'min_amount', 'max_amount' => Money::fromDecimal($value)->toDecimal(),
            default => throw new DomainException('Unknown purchase filter.'),
        };
    }

    private static function date(string $value): string
    {
        if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        ) {
            throw new DomainException('Expected a valid date in YYYY-MM-DD format.');
        }

        return $value;
    }
}
