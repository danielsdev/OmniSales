<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class PurchaseApiTest extends KernelTestCase
{
    private Connection $database;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        self::assertStringEndsWith('_test', $connection->fetchOne('SELECT current_database()'));
        $this->database = $connection;
        $this->database->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->database) && $this->database->isTransactionActive()) {
            $this->database->rollBack();
        }

        parent::tearDown();
    }

    public function testCreatesOnceAndIgnoresDivergentReplays(): void
    {
        $payload = self::payload();
        $response = $this->post($payload);
        self::assertSame(201, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString('{"status":"created"}', (string) $response->getContent());

        $payload['reference'] = ' api-01 ';
        $payload['customer'] = ['name' => 'Another', 'email' => 'other@example.invalid', 'cpf' => '12345678909'];
        $payload['items'] = [['name' => 'Different', 'quantity' => 1, 'unit_price' => '100.00']];
        $payload['total_amount'] = '99.50';
        $payload['notes'] = 'Changed';
        $duplicate = $this->post($payload);
        self::assertSame(200, $duplicate->getStatusCode());
        self::assertJsonStringEqualsJsonString('{"status":"duplicate"}', (string) $duplicate->getContent());

        $row = $this->database->fetchAssociative(
            "SELECT total_amount, discount_amount, notes, source,
                    to_char(purchased_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') AS utc
             FROM purchases WHERE reference = 'api-01'",
        );
        self::assertSame([
            'total_amount' => '12.00',
            'discount_amount' => '0.50',
            'notes' => 'Original',
            'source' => 'manual',
            'utc' => '2026-01-02 02:00:00',
        ], $row);
        self::assertSame(['5.00', '2.50'], $this->database->fetchFirstColumn(
            "SELECT i.unit_price FROM purchase_items i JOIN purchases p ON i.purchase_id = p.id
             WHERE p.reference = 'api-01' ORDER BY i.id",
        ));
        self::assertSame(0, $this->database->fetchOne("SELECT count(*) FROM products WHERE name = 'Different'"));
        self::assertSame(0, $this->database->fetchOne("SELECT count(*) FROM customers WHERE name = 'Another'"));
    }

    public function testReusesCustomerAndProductWithoutChangingFirstRegistration(): void
    {
        $payload = self::payload();
        self::assertSame(201, $this->post($payload)->getStatusCode());
        $payload['reference'] = 'api-02';
        $payload['customer']['name'] = 'Updated';
        $payload['customer']['cpf'] = '01234567890';
        unset($payload['notes']);
        self::assertSame(201, $this->post($payload)->getStatusCode());
        self::assertSame(['Test Customer'], $this->database->fetchFirstColumn(
            "SELECT DISTINCT c.name FROM customers c JOIN purchases p ON p.customer_id = c.id
             WHERE p.reference IN ('api-01', 'api-02')",
        ));
        self::assertSame(['Test product'], $this->database->fetchFirstColumn(
            "SELECT name FROM products WHERE normalized_name = 'test product'",
        ));
    }

    public function testMaximumAmountSurvivesTheEntireWritePath(): void
    {
        $payload = self::payload();
        $payload['total_amount'] = '99999999999999999.99';
        $payload['discount_amount'] = '0';
        $payload['items'] = [['name' => 'Large', 'quantity' => 3, 'unit_price' => '33333333333333333.33']];
        self::assertSame(201, $this->post($payload)->getStatusCode());
        self::assertSame('99999999999999999.99', $this->database->fetchOne(
            "SELECT total_amount FROM purchases WHERE reference = 'api-01'",
        ));
    }

    public function testBadJsonAndUnsupportedContentType(): void
    {
        $response = $this->request('{');
        self::assertSame(400, $response->getStatusCode());
        self::assertSame(415, $this->request('{}', 'text/plain')->getStatusCode());
    }

    /** @param array<string,mixed> $changes */
    #[DataProvider('invalidPurchases')]
    public function testRejectsInvalidDataWithoutPartialWritesOrPersonalDetails(array $changes): void
    {
        $before = $this->counts();
        $response = $this->post(array_replace(self::payload(), $changes));
        self::assertSame(422, $response->getStatusCode());
        $body = (string) $response->getContent();
        self::assertArrayHasKey('error', json_decode($body, true, flags: JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('@', $body);
        self::assertStringNotContainsString('012.345', $body);
        self::assertSame($before, $this->counts());
    }

    /** @return iterable<string, array{array<string,mixed>}> */
    public static function invalidPurchases(): iterable
    {
        yield 'blank reference' => [['reference' => ' ']];
        yield 'missing customer fields' => [['customer' => ['name' => 'Test']]];
        yield 'invalid cpf' => [['customer' => array_replace(self::payload()['customer'], ['cpf' => '012.345.678-91'])]];
        yield 'invalid email' => [['customer' => array_replace(self::payload()['customer'], ['email' => 'test@'])]];
        yield 'missing items' => [['items' => []]];
        yield 'null item' => [['items' => [null]]];
        yield 'fractional quantity' => [['items' => [['name' => 'X', 'quantity' => 1.5, 'unit_price' => '1']]]];
        yield 'numeric amount' => [['total_amount' => 12]];
        yield 'fractional cent' => [['discount_amount' => '0.501']];
        yield 'inconsistent total' => [['total_amount' => '12.01']];
        yield 'invalid calendar date' => [['purchased_at' => '2026-02-30T00:00:00Z']];
        yield 'missing zone' => [['purchased_at' => '2026-01-02T00:00:00']];
        yield 'unauthorized source' => [['source' => 'other']];
    }

    public function testUnrelatedUniqueFailureRollsBackAllTablesAndDoesNotPoisonNextWrite(): void
    {
        $this->database->executeStatement(
            'CREATE UNIQUE INDEX test_conflict ON purchase_items (purchase_id, product_id)',
        );
        $before = $this->counts();
        $response = $this->post(self::payload());
        self::assertSame(500, $response->getStatusCode());
        self::assertStringNotContainsString('test_conflict', (string) $response->getContent());
        self::assertSame($before, $this->counts());

        $this->database->executeStatement('DROP INDEX test_conflict');
        self::assertSame(201, $this->post(self::payload())->getStatusCode());
    }

    /** @return array<string, mixed> */
    private function counts(): array
    {
        $counts = $this->database->fetchAssociative(
            'SELECT (SELECT count(*) FROM purchases) AS purchases, (SELECT count(*) FROM purchase_items) AS items,
                    (SELECT count(*) FROM customers) AS customers, (SELECT count(*) FROM products) AS products',
        );
        self::assertIsArray($counts);

        return $counts;
    }

    /** @return array<string, mixed> */
    private static function payload(): array
    {
        return [
            'reference' => 'api-01',
            'total_amount' => '12.00',
            'discount_amount' => '0.50',
            'purchased_at' => '2026-01-01T23:00:00-03:00',
            'customer' => ['name' => 'Test Customer', 'email' => 'test@example.invalid', 'cpf' => '012.345.678-90'],
            'items' => [
                ['name' => 'Test product', 'quantity' => 2, 'unit_price' => '5.00'],
                ['name' => ' TEST  PRODUCT ', 'quantity' => 1, 'unit_price' => '2.50'],
            ],
            'notes' => 'Original',
        ];
    }

    /** @param array<string, mixed> $payload */
    private function post(array $payload): Response
    {
        return $this->request(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function request(string $body, string $contentType = 'application/json'): Response
    {
        $request = Request::create('/api/v1/purchases', 'POST', server: ['CONTENT_TYPE' => $contentType], content: $body);

        self::assertNotNull(self::$kernel);

        return self::$kernel->handle($request);
    }
}
