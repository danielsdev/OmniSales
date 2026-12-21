<?php

declare(strict_types=1);

namespace App\Sales\Application;

use Closure;

interface Transaction
{
    /** @param Closure(): void $write */
    public function run(Closure $write): void;
}
