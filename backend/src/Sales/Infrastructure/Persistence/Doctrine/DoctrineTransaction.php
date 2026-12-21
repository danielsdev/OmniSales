<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine;

use App\Sales\Application\Transaction;
use Closure;
use Doctrine\DBAL\Connection;

final readonly class DoctrineTransaction implements Transaction
{
    public function __construct(private Connection $connection)
    {
    }

    public function run(Closure $write): void
    {
        $this->connection->transactional($write);
    }
}
