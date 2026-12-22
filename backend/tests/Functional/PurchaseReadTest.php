<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;

final class PurchaseReadTest extends KernelTestCase
{
    private KernelInterface $app;
    private Connection $database;

    protected function setUp(): void
    {
        $this->app = self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        self::assertStringEndsWith('_test', $connection->fetchOne('SELECT current_database()'));
        $this->database = $connection;
        $connection->beginTransaction();

        $this->record('A', '2026-01-01T00:00:00Z', '36', '4', [
            ['Pen', 2, '10'], ['PEN', 1, '8'], ['Book', 1, '12'],
        ]);
        $this->record('B', '2026-01-01T20:59:59-03:00', '24', '0', [['Pen', 3, '8']]);
        $this->record('C', '2026-01-02T00:00:00Z', '24', '3', [['Book', 2, '12'], ['Bag', 1, '3']], true);
    }

    protected function tearDown(): void
    {
        if (isset($this->database) && $this->database->isTransactionActive()) {
            $this->database->rollBack();
        }
        parent::tearDown();
    }

    public function testEachPurchaseContributesOnceToTheSummary(): void
    {
        self::assertSame([
            'purchase_count' => 3,
            'total_amount' => '84.00',
            'average_amount' => '28.00',
            'total_discount' => '7.00',
            'average_discount' => '2.33',
            'total_product_amount' => '91.00',
            'average_unit_price' => '9.10',
            'units_sold' => 10,
        ], $this->get('analytics/summary')['data']);
    }

    public function testCustomerAndProductAveragesUseDifferentDenominators(): void
    {
        $customers = $this->get('analytics/customers')['data'];
        self::assertSame(['Alice_100%', 'Bruno'], array_column($customers, 'customer_name'));
        self::assertSame([2, 1], array_column($customers, 'purchase_count'));
        self::assertSame(['60.00', '24.00'], array_column($customers, 'total_amount'));
        self::assertSame(['30.00', '24.00'], array_column($customers, 'average_amount'));
        self::assertArrayNotHasKey('cpf', $customers[0]);
        self::assertArrayNotHasKey('email', $customers[0]);

        $products = $this->get('analytics/products')['data'];
        self::assertSame(['Pen', 'Book', 'Bag'], array_column($products, 'product_name'));
        self::assertSame([2, 2, 1], array_column($products, 'purchase_count'));
        self::assertSame([6, 3, 1], array_column($products, 'units_sold'));
        self::assertSame(['52.00', '36.00', '3.00'], array_column($products, 'total_amount'));
        self::assertSame(['26.00', '18.00', '3.00'], array_column($products, 'average_amount'));
    }

    public function testTheSameCombinedFiltersApplyToAllReadModels(): void
    {
        $filters = [
            'customer_name' => 'LiCe',
            'customer_email' => 'ALICE@EXAMPLE',
            'customer_cpf' => '012.345.678-90',
            'date_from' => '2026-01-01',
            'date_to' => '2026-01-01',
            'min_amount' => '24',
            'max_amount' => '24.00',
        ];
        self::assertSame(['B'], array_column($this->get('purchases', $filters)['data'], 'reference'));
        $summary = $this->get('analytics/summary', $filters)['data'];
        self::assertSame(1, $summary['purchase_count']);
        self::assertSame('0.00', $summary['average_discount']);
        self::assertSame('8.00', $summary['average_unit_price']);
        self::assertSame(['24.00'], array_column($this->get('analytics/customers', $filters)['data'], 'total_amount'));
        self::assertSame(['Pen'], array_column($this->get('analytics/products', $filters)['data'], 'product_name'));
    }

    /** @param list<string> $expected */
    #[DataProvider('filters')]
    public function testFiltersAreLiteralAndUseUtcCalendarDays(string $key, string $value, array $expected): void
    {
        $result = $this->get('purchases', [$key => $value]);
        self::assertSame($expected, array_column($result['data'], 'reference'));
        self::assertSame(count($expected), $result['meta']['total']);
    }

    /** @return iterable<string, array{string, string, list<string>}> */
    public static function filters(): iterable
    {
        yield 'reference' => ['reference', ' B ', ['B']];
        yield 'case sensitive reference' => ['reference', 'b', []];
        yield 'name' => ['customer_name', 'run', ['C']];
        yield 'literal wildcards' => ['customer_name', '_100%', ['B', 'A']];
        yield 'percent alone' => ['customer_name', '%', ['B', 'A']];
        yield 'literal quote' => ['customer_name', "O'Neil", []];
        yield 'email' => ['customer_email', 'BRUNO', ['C']];
        yield 'cpf' => ['customer_cpf', '01234567890', ['B', 'A']];
        yield 'first second' => ['date_from', '2026-01-02', ['C']];
        yield 'last second' => ['date_to', '2026-01-01', ['B', 'A']];
        yield 'lower bound' => ['min_amount', '24.01', ['A']];
        yield 'upper bound' => ['max_amount', '24', ['C', 'B']];
    }

    public function testPagesAreStableForTiedAmountsAndKeepTheTotalPastTheLastPage(): void
    {
        $query = ['per_page' => '1', 'sort' => 'total_amount'];
        foreach (['B', 'C', 'A'] as $offset => $reference) {
            $result = $this->get('purchases', $query + ['page' => (string) ($offset + 1)]);
            self::assertSame([$reference], array_column($result['data'], 'reference'));
        }

        $last = $this->get('purchases', $query + ['page' => '4']);
        self::assertSame([], $last['data']);
        self::assertSame(['page' => 4, 'per_page' => 1, 'total' => 3, 'total_pages' => 3], $last['meta']);
        $descending = $this->get('purchases', ['sort' => '-total_amount']);
        self::assertSame(['A', 'C', 'B'], array_column($descending['data'], 'reference'));
    }

    public function testDetailsPreserveHistoricalLinesAndContactDataIsRestrictedToDetails(): void
    {
        $list = $this->get('purchases', ['sort' => 'reference'])['data'];
        self::assertSame(['A', 'B', 'C'], array_column($list, 'reference'));
        self::assertSame('2026-01-01T23:59:59Z', $list[1]['purchased_at']);
        self::assertSame('Alice_100%', $list[0]['customer_name']);
        self::assertArrayNotHasKey('customer_email', $list[0]);
        self::assertArrayNotHasKey('customer_cpf', $list[0]);
        $purchase = $this->get('purchases/'.$list[0]['id'])['data'];
        self::assertSame('A', $purchase['reference']);
        self::assertSame('36.00', $purchase['total_amount']);
        self::assertSame('4.00', $purchase['discount_amount']);
        self::assertSame('manual', $purchase['source']);
        self::assertSame('Test note', $purchase['notes']);
        self::assertSame('01234567890', $purchase['customer']['cpf']);
        self::assertSame('alice@example.invalid', $purchase['customer']['email']);
        self::assertSame(['Pen', 'Pen', 'Book'], array_column($purchase['items'], 'name'));
        self::assertSame([2, 1, 1], array_column($purchase['items'], 'quantity'));
        self::assertSame(['10.00', '8.00', '12.00'], array_column($purchase['items'], 'unit_price'));
        self::assertSame(['20.00', '8.00', '12.00'], array_column($purchase['items'], 'line_total'));
        self::assertSame('purchase_not_found', $this->get('purchases/9223372036854775807', [], 404)['error']['code']);
    }

    public function testNoMatchesAreReportedAsZerosAndEmptyLists(): void
    {
        $filters = ['reference' => 'not-found'];
        $summary = $this->get('analytics/summary', $filters)['data'];
        self::assertSame(0, $summary['purchase_count']);
        self::assertSame(0, $summary['units_sold']);
        unset($summary['purchase_count'], $summary['units_sold']);
        self::assertSame(array_fill(0, 6, '0.00'), array_values($summary));
        self::assertSame([], $this->get('analytics/products', $filters)['data']);
        self::assertSame([], $this->get('analytics/customers', $filters)['data']);
        $list = $this->get('purchases', $filters);
        self::assertSame([], $list['data']);
        self::assertSame(0, $list['meta']['total_pages']);
    }

    public function testTotalsCanExceedThePerPurchaseLimitAndHalfCentsRoundUp(): void
    {
        $this->record('D', '2026-01-03T00:00:00Z', '99999999999999999.99', '0', [['Large', 1, '99999999999999999.99']]);
        $this->record('E', '2026-01-03T00:00:00Z', '99999999999999999.98', '0', [['Large', 1, '99999999999999999.98']]);
        $summary = $this->get('analytics/summary', ['date_from' => '2026-01-03'])['data'];
        self::assertSame('199999999999999999.97', $summary['total_amount']);
        self::assertSame('99999999999999999.99', $summary['average_amount']);
        self::assertSame('99999999999999999.99', $summary['average_unit_price']);
    }

    public function testAZeroNetAmountStillContributesItsUnitsAndGrossValue(): void
    {
        $this->record('Free', '2026-01-02T00:00:00Z', '0', '6', [['Bag', 2, '3']]);
        $filters = ['max_amount' => '0'];
        self::assertSame(['Free'], array_column($this->get('purchases', $filters)['data'], 'reference'));
        $summary = $this->get('analytics/summary', $filters)['data'];
        self::assertSame(1, $summary['purchase_count']);
        self::assertSame('0.00', $summary['total_amount']);
        self::assertSame('6.00', $summary['total_discount']);
        self::assertSame('6.00', $summary['total_product_amount']);
        self::assertSame(2, $summary['units_sold']);
    }

    public function testInvalidAnalyticsFiltersDoNotEchoInputsOrReturnPartialReports(): void
    {
        foreach (['summary', 'customers', 'products'] as $report) {
            $error = $this->get('analytics/'.$report, ['customer_cpf' => 'invalid-input'], 422);
            self::assertSame('invalid_query', $error['error']['code']);
            self::assertStringNotContainsString('invalid-input', $error['error']['message']);
            self::assertArrayNotHasKey('data', $error);
        }
    }

    /** @param array<string,mixed> $filters */
    #[DataProvider('invalidFilters')]
    public function testInvalidFiltersAreRejected(array $filters): void
    {
        self::assertSame('invalid_query', $this->get('purchases', $filters, 422)['error']['code']);
    }

    /** @return iterable<string, array{array<string,mixed>}> */
    public static function invalidFilters(): iterable
    {
        yield 'unknown' => [['unknown' => 'x']];
        yield 'empty' => [['reference' => ' ']];
        yield 'array' => [['reference' => ['A']]];
        yield 'invalid cpf' => [['customer_cpf' => '00000000000']];
        yield 'invalid date' => [['date_to' => '2026-02-30']];
        yield 'reversed dates' => [['date_from' => '2026-02-01', 'date_to' => '2026-01-01']];
        yield 'reversed amounts' => [['min_amount' => '1.01', 'max_amount' => '1']];
        yield 'fractional cent' => [['min_amount' => '0.001']];
        yield 'negative' => [['max_amount' => '-1']];
        yield 'page zero' => [['page' => '0']];
        yield 'page overflow' => [['page' => '9223372036854775808']];
        yield 'too large' => [['per_page' => '101']];
        yield 'invalid sort' => [['sort' => 'total_amount desc']];
    }

    /** @param list<array{string, int, string}> $lines */
    private function record(string $reference, string $date, string $total, string $discount, array $lines, bool $secondCustomer = false): void
    {
        $payload = [
            'reference' => $reference,
            'purchased_at' => $date,
            'total_amount' => $total,
            'discount_amount' => $discount,
            'customer' => $secondCustomer
                ? ['name' => 'Bruno', 'email' => 'bruno@example.invalid', 'cpf' => '12345678909']
                : ['name' => 'Alice_100%', 'email' => 'alice@example.invalid', 'cpf' => '01234567890'],
            'items' => array_map(static fn (array $line): array => [
                'name' => $line[0], 'quantity' => $line[1], 'unit_price' => $line[2],
            ], $lines),
            'notes' => 'Test note',
        ];
        $response = $this->app->handle(Request::create(
            '/api/v1/purchases', 'POST',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$_ENV['API_WRITE_TOKEN']],
            content: json_encode($payload, JSON_THROW_ON_ERROR),
        ));
        self::assertSame(201, $response->getStatusCode());
    }

    /**
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    private function get(string $path, array $query = [], int $status = 200): array
    {
        $response = $this->app->handle(Request::create('/api/v1/'.$path, 'GET', $query, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$_ENV['API_READ_TOKEN'],
        ]));
        self::assertSame($status, $response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));

        return json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
