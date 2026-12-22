<?php

declare(strict_types=1);

namespace App\Analytics\Presentation\Http;

use App\Analytics\Application\Query\PurchaseMetrics;
use App\Sales\Application\Query\PurchaseFilters;
use App\Shared\Presentation\Http\ReadResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/analytics', methods: ['GET'], format: 'json')]
final readonly class AnalyticsController
{
    public function __construct(
        private PurchaseMetrics $metrics,
        private ReadResponse $response,
    ) {
    }

    #[Route('/summary', name: 'analytics_summary')]
    public function summary(Request $request): JsonResponse
    {
        return $this->response->respond(fn (): array => [
            'data' => $this->metrics->summary(new PurchaseFilters($request->query->all())),
        ]);
    }

    #[Route('/customers', name: 'analytics_customers')]
    public function customers(Request $request): JsonResponse
    {
        return $this->response->respond(fn (): array => [
            'data' => $this->metrics->customers(new PurchaseFilters($request->query->all())),
        ]);
    }

    #[Route('/products', name: 'analytics_products')]
    public function products(Request $request): JsonResponse
    {
        return $this->response->respond(fn (): array => [
            'data' => $this->metrics->products(new PurchaseFilters($request->query->all())),
        ]);
    }
}
