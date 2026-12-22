<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

final class OpenApiTest extends KernelTestCase
{
    public function testContractCoversAllRoutesAndTheirAccessRequirements(): void
    {
        $kernel = self::bootKernel();
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $document = Yaml::parseFile($kernel->getProjectDir().'/openapi.yaml');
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
