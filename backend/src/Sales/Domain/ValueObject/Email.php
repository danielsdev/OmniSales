<?php

declare(strict_types=1);

namespace App\Sales\Domain\ValueObject;

use DomainException;
use SensitiveParameter;

final readonly class Email
{
    public string $value;

    public function __construct(#[SensitiveParameter] string $value)
    {
        $value = mb_trim($value);
        if (strlen($value) > 254 || !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Invalid email address.');
        }

        $this->value = $value;
    }
}
