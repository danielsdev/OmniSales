<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine\Repository;

use App\Sales\Domain\Exception\DuplicatePurchaseReference;
use App\Sales\Domain\Model\Purchase;
use App\Sales\Domain\Repository\PurchaseRepository;
use App\Sales\Domain\ValueObject\PurchaseReference;
use App\Sales\Infrastructure\Persistence\Doctrine\Record\PurchaseItemRecord;
use App\Sales\Infrastructure\Persistence\Doctrine\Record\PurchaseRecord;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use Throwable;

final readonly class DoctrinePurchaseRepository implements PurchaseRepository
{
    public function __construct(
        private Connection $connection,
        private ManagerRegistry $registry,
    ) {
    }

    public function contains(PurchaseReference $reference): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT 1 FROM purchases WHERE reference = ?',
            [$reference->value],
        );
    }

    public function add(Purchase $purchase): void
    {
        $manager = $this->registry->getManager();
        $record = new PurchaseRecord($purchase);
        $manager->persist($record);
        foreach ($purchase->items as $item) {
            $manager->persist(new PurchaseItemRecord($record, $item));
        }

        try {
            $manager->flush();
        } catch (Throwable $error) {
            // A failed flush closes the manager. Never reuse it for the next command.
            $this->registry->resetManager();
            if ($error instanceof UniqueConstraintViolationException && $this->isReferenceConflict($error)) {
                throw new DuplicatePurchaseReference();
            }

            throw $error;
        }
    }

    private function isReferenceConflict(UniqueConstraintViolationException $error): bool
    {
        // PDO exposes the constraint name in the first PostgreSQL error line, before any row details.
        $firstLine = explode("\n", $error->getMessage(), 2)[0];

        return str_ends_with(rtrim($firstLine), '"uq_purchases_reference"');
    }
}
