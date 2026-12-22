<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use SensitiveParameter;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;

#[AsEventListener(priority: 16)]
final readonly class ApiAccessListener
{
    public function __construct(
        #[SensitiveParameter] private string $readToken,
        #[SensitiveParameter] private string $writeToken,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        // The docs route is registered only in dev. The webhook verifies its own signature.
        if (in_array($request->attributes->get('_route'), ['health', 'api_docs', 'woocommerce_webhook'], true)) {
            return;
        }

        if (!$this->configured()) {
            $event->setResponse($this->error(503, 'access_unavailable', 'Access is not configured.'));

            return;
        }

        $authorization = $request->headers->get('Authorization') ?? '';
        $token = preg_match('/\ABearer +([a-f0-9]{64})\z/i', $authorization, $match) ? $match[1] : '';
        $canRead = hash_equals($this->readToken, $token);
        $canWrite = hash_equals($this->writeToken, $token);
        if (!$canRead && !$canWrite) {
            $response = $this->error(401, 'unauthorized', 'Valid credentials are required.');
            $response->headers->set('WWW-Authenticate', 'Bearer');
            $event->setResponse($response);

            return;
        }

        $allowed = match ($request->getMethod()) {
            'GET', 'HEAD' => $canRead,
            'POST' => $canWrite && $request->attributes->get('_route') === 'sales_process_purchase',
            default => false,
        };

        if (!$allowed) {
            $event->setResponse($this->error(403, 'forbidden', 'Insufficient permissions.'));
        }
    }

    private function configured(): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/i', $this->readToken) === 1
            && preg_match('/\A[a-f0-9]{64}\z/i', $this->writeToken) === 1
            && !hash_equals($this->readToken, $this->writeToken);
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message]], $status, [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
