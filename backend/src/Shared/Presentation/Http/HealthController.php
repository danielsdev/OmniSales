<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class HealthController
{
    public function __construct(private Connection $database)
    {
    }

    #[Route('/health', name: 'health', methods: ['GET'], format: 'json')]
    public function __invoke(): JsonResponse
    {
        try {
            $ready = $this->database->fetchOne('SELECT 1') === 1;
        } catch (Exception) {
            $ready = false;
        }

        return new JsonResponse(
            ['status' => $ready ? 'ok' : 'unavailable'],
            $ready ? 200 : 503,
            ['Cache-Control' => 'no-store'],
        );
    }
}
