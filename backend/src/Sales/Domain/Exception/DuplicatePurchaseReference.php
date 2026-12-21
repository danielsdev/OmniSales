<?php

declare(strict_types=1);

namespace App\Sales\Domain\Exception;

use DomainException;

final class DuplicatePurchaseReference extends DomainException
{
    public function __construct()
    {
        parent::__construct('Purchase reference already exists.');
    }
}
