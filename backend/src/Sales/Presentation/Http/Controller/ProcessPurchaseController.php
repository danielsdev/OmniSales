<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Http\Controller;

use App\Sales\Application\Command\ProcessPurchase\ProcessPurchaseCommand;
use App\Sales\Presentation\Http\PurchaseWriteResponse;
use App\Sales\Presentation\Http\Request\PurchaseRequest;
use DomainException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class ProcessPurchaseController
{
    public function __construct(
        private ValidatorInterface $validator,
        private PurchaseWriteResponse $response,
    ) {
    }

    #[Route('/api/v1/purchases', name: 'sales_process_purchase', methods: ['POST'], format: 'json')]
    public function __invoke(Request $request): JsonResponse
    {
        if ($request->getContentTypeFormat() !== 'json') {
            return $this->response->error(415, 'unsupported_media_type', 'Expected application/json.');
        }

        return $this->response->respond(function () use ($request): ProcessPurchaseCommand {
            $input = PurchaseRequest::fromJson($request->getContent());
            if (count($this->validator->validate($input)) !== 0) {
                throw new DomainException('Missing, unexpected or incorrectly typed fields.');
            }

            return $input->toCommand();
        });
    }
}
