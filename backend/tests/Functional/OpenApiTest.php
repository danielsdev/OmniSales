<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

final class OpenApiTest extends KernelTestCase
{
    public function testDevelopmentDocsServeTheLocalContractAndOnlyKnownAssets(): void
    {
        $kernel = self::bootKernel(['environment' => 'dev', 'debug' => true]);
        $paths = [
            '/api/docs' => 'text/html',
            '/api/docs/swagger-ui.css' => 'text/css',
            '/api/docs/swagger-ui-bundle.js' => 'text/javascript',
            '/api/docs/init.js' => 'text/javascript',
            '/api/docs/openapi.yaml' => 'application/yaml',
        ];
        foreach ($paths as $path => $type) {
            $response = $kernel->handle(Request::create($path));
            self::assertSame(200, $response->getStatusCode(), $path);
            self::assertStringStartsWith($type, (string) $response->headers->get('Content-Type'));
        }

        self::assertInstanceOf(BinaryFileResponse::class, $response);
        self::assertFileEquals($kernel->getProjectDir().'/openapi.yaml', $response->getFile()->getPathname());
        self::assertSame(404, $kernel->handle(Request::create('/api/docs/composer.json'))->getStatusCode());
        self::assertSame(401, $kernel->handle(Request::create('/api/v1/purchases'))->getStatusCode());
    }

    public function testDocumentationDoesNotExistInProduction(): void
    {
        $kernel = self::bootKernel(['environment' => 'prod', 'debug' => true]);
        foreach (['/api/docs', '/api/docs/openapi.yaml', '/api/docs/swagger-ui-bundle.js'] as $path) {
            self::assertSame(404, $kernel->handle(Request::create($path))->getStatusCode(), $path);
        }
    }

    public function testContractCoversAllRoutesAndTheirAccessRequirements(): void
    {
        $kernel = self::bootKernel();
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $document = Yaml::parseFile($kernel->getProjectDir().'/openapi.yaml');
        self::assertSame('/', $document['servers'][0]['url']);
        // Swagger UI pre-fills both amount filters if their shared schema has an example.
        self::assertArrayNotHasKey('example', $document['components']['schemas']['Amount']);
        $paths = $document['paths'];
        foreach ($router->getRouteCollection() as $name => $route) {
            foreach ($route->getMethods() as $method) {
                $path = $route->getPath();
                $verb = strtolower($method);
                self::assertArrayHasKey($path, $paths);
                self::assertArrayHasKey($verb, $paths[$path]);
                $operation = $paths[$path][$verb];
                self::assertSame($name, $operation['operationId']);
                $expected = match ($name) {
                    'health' => [],
                    'woocommerce_webhook' => [['WooSignature' => []], []],
                    'sales_process_purchase' => [['WriteToken' => []]],
                    default => [['ReadToken' => []]],
                };
                self::assertSame($expected, $operation['security']);
                unset($paths[$path][$verb]);
            }
        }

        self::assertSame([], array_filter($paths), 'Undeclared Symfony routes in OpenAPI.');
    }
}
