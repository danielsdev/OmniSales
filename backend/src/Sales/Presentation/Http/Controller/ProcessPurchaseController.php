<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Http\Controller;

use App\Sales\Application\Command\ProcessPurchase\ProcessPurchaseCommand;
use App\Sales\Application\Command\ProcessPurchase\ProcessPurchaseResult;
use App\Sales\Presentation\Http\Request\PurchaseRequest;
use DomainException;
use JsonException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Throwable;

final class ProcessPurchaseController
{
    use HandleTrait;

    public function __construct(
        MessageBusInterface $messageBus,
        private readonly ValidatorInterface $validator,
        private readonly LoggerInterface $logger,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/api/v1/purchases', name: 'sales_process_purchase', methods: ['POST'], format: 'json')]
    public function __invoke(Request $request): JsonResponse
    {
        if ($request->getContentTypeFormat() !== 'json') {
            return $this->error(415, 'unsupported_media_type', 'Expected application/json.');
        }

        try {
            $input = PurchaseRequest::fromJson($request->getContent());
            if (count($this->validator->validate($input)) !== 0) {
                return $this->error(422, 'invalid_purchase', 'Missing, unexpected or incorrectly typed fields.');
            }

            $result = $this->dispatch($input->toCommand());
        } catch (JsonException) {
            return $this->error(400, 'invalid_json', 'Malformed JSON body.');
        } catch (DomainException $error) {
            return $this->error(422, 'invalid_purchase', $error->getMessage());
        } catch (Throwable $error) {
            $this->logger->error('Purchase processing failed.', ['exception_class' => $error::class]);

            return $this->error(500, 'processing_failed', 'Unable to process the purchase.');
        }

        return new JsonResponse(['status' => $result->value], $result === ProcessPurchaseResult::Created ? 201 : 200);
    }

    private function dispatch(ProcessPurchaseCommand $command): ProcessPurchaseResult
    {
        try {
            return $this->handle($command);
        } catch (HandlerFailedException $error) {
            throw $error->getPrevious() ?? $error;
        }
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}
