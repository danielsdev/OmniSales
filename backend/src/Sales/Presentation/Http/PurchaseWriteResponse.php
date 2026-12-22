<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Http;

use App\Sales\Application\Command\ProcessPurchase\ProcessPurchaseCommand;
use App\Sales\Application\Command\ProcessPurchase\ProcessPurchaseResult;
use Closure;
use DomainException;
use JsonException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

final class PurchaseWriteResponse
{
    use HandleTrait;

    public function __construct(MessageBusInterface $messageBus, private readonly LoggerInterface $logger)
    {
        $this->messageBus = $messageBus;
    }

    /** @param Closure(): ?ProcessPurchaseCommand $map */
    public function respond(Closure $map): JsonResponse
    {
        try {
            $command = $map();
            if ($command === null) {
                return new JsonResponse(['status' => 'ignored']);
            }

            $result = $this->dispatch($command);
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

    public function error(int $status, string $code, string $message): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message]], $status);
    }

    private function dispatch(ProcessPurchaseCommand $command): ProcessPurchaseResult
    {
        try {
            return $this->handle($command);
        } catch (HandlerFailedException $error) {
            throw $error->getPrevious() ?? $error;
        }
    }
}
