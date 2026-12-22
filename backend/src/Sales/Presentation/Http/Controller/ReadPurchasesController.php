<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Http\Controller;

use App\Sales\Application\Query\PurchaseListQuery;
use App\Sales\Application\Query\PurchaseReader;
use App\Shared\Presentation\Http\ReadResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/purchases', methods: ['GET'], format: 'json')]
final readonly class ReadPurchasesController
{
    public function __construct(
        private PurchaseReader $purchases,
        private ReadResponse $response,
    ) {
    }

    #[Route('', name: 'sales_list_purchases')]
    public function list(Request $request): JsonResponse
    {
        return $this->response->respond(
            fn (): array => $this->purchases->list(new PurchaseListQuery($request->query->all())),
        );
    }

    #[Route('/{id}', name: 'sales_get_purchase')]
    public function detail(string $id): JsonResponse
    {
        return $this->response->respond(function () use ($id): ?array {
            if ((int) $id < 1 || (string) (int) $id !== $id) {
                return null;
            }

            $purchase = $this->purchases->find((int) $id);

            return $purchase === null ? null : ['data' => $purchase];
        });
    }
}
