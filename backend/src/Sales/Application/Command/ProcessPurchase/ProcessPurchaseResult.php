<?php

declare(strict_types=1);

namespace App\Sales\Application\Command\ProcessPurchase;

enum ProcessPurchaseResult: string
{
    case Created = 'created';
    case Duplicate = 'duplicate';
}
