<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class OperationalApiTest extends KernelTestCase
{
    public function testHealthChecksDatabaseWithoutAuthenticationOrDiagnostics(): void
    {
        $response = $this->request('/health');
        self::assertSame(200, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString('{"status":"ok"}', (string) $response->getContent());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    #[WithEnvironmentVariable('POSTGRES_DB', 'unavailable_health_probe')]
    public function testHealthDoesNotDiscloseDatabaseErrors(): void
    {
        $response = $this->request('/health');
        self::assertSame(503, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString('{"status":"unavailable"}', (string) $response->getContent());
    }

    /** @return iterable<string, array{string, string}> */
    public static function privateEndpoints(): iterable
    {
        yield 'list' => ['/api/v1/purchases', 'GET'];
        yield 'detail' => ['/api/v1/purchases/42', 'GET'];
        yield 'summary' => ['/api/v1/analytics/summary', 'GET'];
        yield 'customers' => ['/api/v1/analytics/customers', 'GET'];
        yield 'products' => ['/api/v1/analytics/products', 'GET'];
        yield 'write' => ['/api/v1/purchases', 'POST'];
    }

    #[DataProvider('privateEndpoints')]
    public function testRequiresAuthorizationBeforeProcessing(string $path, string $method): void
    {
        $response = $this->request($path, $method);
        self::assertSame(401, $response->getStatusCode());
        self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertStringContainsString('unauthorized', (string) $response->getContent());
    }

    public function testSeparatesReadAndWritePermissions(): void
    {
        $read = 'Bearer '.$_ENV['API_READ_TOKEN'];
        $write = 'Bearer '.$_ENV['API_WRITE_TOKEN'];
        self::assertSame(403, $this->request('/api/v1/purchases', 'POST', $read)->getStatusCode());
        self::assertSame(403, $this->request('/api/v1/purchases', 'GET', $write)->getStatusCode());
        self::assertSame(200, $this->request('/api/v1/purchases', 'GET', $read)->getStatusCode());
        self::assertSame(401, $this->request('/api/v1/purchases', 'GET', 'Bearer incorrect')->getStatusCode());
        self::assertSame(401, $this->request('/api/v1/purchases?access_token='.$_ENV['API_READ_TOKEN'])->getStatusCode());
    }

    #[WithEnvironmentVariable('API_READ_TOKEN', '')]
    public function testMissingCredentialsDisablePrivateEndpoints(): void
    {
        self::assertSame(503, $this->request('/api/v1/purchases')->getStatusCode());
        self::assertSame(200, $this->request('/health')->getStatusCode());
    }

    public function testUnknownRouteDoesNotEchoSensitiveParameters(): void
    {
        $response = $this->request('/api/v1/unknown?customer_email=private-marker');
        self::assertSame(404, $response->getStatusCode());
        self::assertStringNotContainsString('private-marker', (string) $response->getContent());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
    }

    private function request(string $path, string $method = 'GET', ?string $authorization = null): Response
    {
        $kernel = self::$kernel ?? self::bootKernel();
        $server = $authorization === null ? [] : ['HTTP_AUTHORIZATION' => $authorization];

        return $kernel->handle(Request::create($path, $method, server: $server));
    }
}
