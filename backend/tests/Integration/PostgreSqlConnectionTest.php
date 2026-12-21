<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PostgreSqlConnectionTest extends KernelTestCase
{
    public function testKernelConnectsToAnIsolatedPostgreSqlDatabase(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);

        self::assertInstanceOf(Connection::class, $connection);
        self::assertInstanceOf(PostgreSQLPlatform::class, $connection->getDatabasePlatform());
        self::assertStringEndsWith('_test', $connection->fetchOne('SELECT current_database()'));
    }
}
