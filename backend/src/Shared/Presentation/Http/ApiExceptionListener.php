<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

#[AsEventListener(priority: 32)]
final readonly class ApiExceptionListener
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        // Routing exceptions may include the full request URI. Never log the exception message.
        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
        if ($status >= 500) {
            $this->logger->error('Unhandled API error.', ['exception_class' => $exception::class]);
        }

        $event->setResponse(new JsonResponse([
            'error' => ['code' => 'request_failed', 'message' => 'Unable to complete the request.'],
        ], $status, ['Cache-Control' => 'private, no-store'] + $headers));
    }
}
