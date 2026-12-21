<?php

declare(strict_types=1);

namespace App\Sales\Domain\Repository;

use App\Sales\Domain\Model\Customer;

interface CustomerRepository
{
    /** Register once per CPF and preserve the first name and email, even under concurrent submissions. */
    public function resolveId(Customer $customer): int;
}
