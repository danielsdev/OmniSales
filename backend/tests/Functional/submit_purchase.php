<?php

declare(strict_types=1);

use App\Kernel;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpFoundation\Request;

$_SERVER['APP_ENV'] = 'test';
require dirname(__DIR__).'/bootstrap.php';

$kernel = new Kernel('test', true);
$kernel->boot();
$registry = $kernel->getContainer()->get('doctrine');
if (!$registry instanceof ManagerRegistry) {
    throw new RuntimeException('Doctrine registry not available.');
}

$connection = $registry->getConnection();
if (!$connection instanceof Connection || !str_ends_with($connection->fetchOne('SELECT current_database()'), '_test')) {
    throw new RuntimeException('Expected the test database.');
}

$connection->executeStatement('SET search_path TO '.$connection->quoteIdentifier($argv[1]));
$connection->executeStatement("SET lock_timeout = '10s'");
$request = Request::create(
    '/api/v1/purchases',
    'POST',
    server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$_ENV['API_WRITE_TOKEN']],
    content: stream_get_contents(STDIN),
);
$response = $kernel->handle($request);
echo $response->getStatusCode().' '.$response->getContent();
$kernel->terminate($request, $response);
