<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Closure;
use DomainException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

final readonly class ReadResponse
{
    private const array HEADERS = ['Cache-Control' => 'private, no-store'];

    public function __construct(private LoggerInterface $logger)
    {
    }

    /** @param Closure(): (array<string, mixed>|null) $read */
    public function respond(Closure $read): JsonResponse
    {
        try {
            $payload = $read();
            if ($payload === null) {
                return $this->error(404, 'purchase_not_found', 'Purchase not found.');
            }

            return new JsonResponse($payload, 200, self::HEADERS);
        } catch (DomainException $error) {
            return $this->error(422, 'invalid_query', $error->getMessage());
        } catch (Throwable $error) {
            $this->logger->error('Purchase query failed.', ['exception_class' => $error::class]);

            return $this->error(500, 'query_failed', 'Unable to retrieve purchase data.');
        }
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message]], $status, self::HEADERS);
    }
}
