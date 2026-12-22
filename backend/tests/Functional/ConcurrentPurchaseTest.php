<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Process\Process;

final class ConcurrentPurchaseTest extends KernelTestCase
{
    private Connection $database;
    private string $schema;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        self::assertStringEndsWith('_test', $connection->fetchOne('SELECT current_database()'));
        $this->database = $connection;

        // Both sessions must be able to commit. Isolate the test in its own schema.
        $this->schema = 'purchase_test_'.bin2hex(random_bytes(8));
        $connection->executeStatement('CREATE SCHEMA '.$this->schema);
        $connection->executeStatement('SET search_path TO '.$this->schema);
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $input = new ArrayInput(['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $output = new BufferedOutput();
        self::assertSame(0, $application->run($input, $output), $output->fetch());
        self::assertSame($this->schema, $connection->fetchOne('SELECT current_schema()'));
    }

    protected function tearDown(): void
    {
        if (isset($this->schema)) {
            if ($this->database->isTransactionActive()) {
                $this->database->rollBack();
            }
            $this->database->executeStatement('RESET search_path');
            $this->database->executeStatement('DROP SCHEMA '.$this->schema.' CASCADE');
        }

        parent::tearDown();
    }

    /** @return iterable<string, array{bool, bool, bool}> */
    public static function conflicts(): iterable
    {
        yield 'same reference, different customer and product' => [true, false, false];
        yield 'distinct purchases sharing a customer' => [false, true, false];
        yield 'distinct purchases sharing a product' => [false, false, true];
    }

    #[DataProvider('conflicts')]
    public function testOverlappingTransactions(bool $sameReference, bool $sameCustomer, bool $sameProduct): void
    {
        $this->database->beginTransaction();
        $request = Request::create(
            '/api/v1/purchases',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$_ENV['API_WRITE_TOKEN']],
            content: $this->payload('first', '01234567890', 'Original', '10.00'),
        );
        self::assertNotNull(self::$kernel);
        self::assertSame(201, self::$kernel->handle($request)->getStatusCode());

        $other = new Process([PHP_BINARY, __DIR__.'/submit_purchase.php', $this->schema]);
        $other->setTimeout(15);
        $other->setInput($this->payload(
            $sameReference ? 'first' : 'second',
            $sameCustomer ? '01234567890' : '12345678909',
            $sameProduct ? 'ORIGINAL' : 'Other',
            '20.00',
        ));
        $other->start();
        try {
            $this->waitForBlockedWriter($other);
            $this->database->commit();
            self::assertSame(0, $other->wait(), $other->getErrorOutput());
            self::assertSame(
                $sameReference ? '200 {"status":"duplicate"}' : '201 {"status":"created"}',
                $other->getOutput(),
            );
        } finally {
            $other->stop(0);
        }

        self::assertSame('10.00', $this->database->fetchOne("SELECT total_amount FROM purchases WHERE reference = 'first'"));
        self::assertSame($sameReference ? 1 : 2, $this->database->fetchOne('SELECT count(*) FROM purchases'));
        self::assertSame($sameReference ? 1 : 2, $this->database->fetchOne('SELECT count(*) FROM purchase_items'));
        self::assertSame($sameReference || $sameCustomer ? 1 : 2, $this->database->fetchOne('SELECT count(*) FROM customers'));
        self::assertSame($sameReference || $sameProduct ? 1 : 2, $this->database->fetchOne('SELECT count(*) FROM products'));
    }

    private function waitForBlockedWriter(Process $other): void
    {
        $deadline = microtime(true) + 8;
        do {
            $blocked = $this->database->fetchOne(
                'SELECT count(*) FROM pg_locks WHERE NOT granted AND pg_backend_pid() = ANY(pg_blocking_pids(pid))',
            );
            if ($blocked > 0) {
                return;
            }

            usleep(10_000);
        } while ($other->isRunning() && microtime(true) < $deadline);

        self::fail('Second writer never waited for the first transaction. '.$other->getErrorOutput());
    }

    private function payload(string $reference, string $cpf, string $product, string $price): string
    {
        return json_encode([
            'reference' => $reference,
            'customer' => ['name' => 'Test', 'email' => 'test@example.invalid', 'cpf' => $cpf],
            'items' => [['name' => $product, 'quantity' => 1, 'unit_price' => $price]],
            'total_amount' => $price,
            'discount_amount' => '0',
            'purchased_at' => '2026-01-02T01:00:00Z',
        ], JSON_THROW_ON_ERROR);
    }
}
