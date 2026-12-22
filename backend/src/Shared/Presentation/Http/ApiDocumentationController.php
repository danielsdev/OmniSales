<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ApiDocumentationController
{
    public function __construct(
        #[Autowire(param: 'kernel.project_dir')] private string $projectDir,
    ) {
    }

    #[Route('/api/docs/{asset}', name: 'api_docs', methods: ['GET'], env: 'dev')]
    public function __invoke(string $asset = 'index.html'): BinaryFileResponse
    {
        $dist = '/vendor/swagger-api/swagger-ui/dist/';
        [$path, $type] = match ($asset) {
            'index.html' => ['/resources/swagger/index.html', 'text/html; charset=UTF-8'],
            'init.js' => ['/resources/swagger/init.js', 'text/javascript'],
            'swagger-ui-bundle.js' => [$dist.'swagger-ui-bundle.js', 'text/javascript'],
            'swagger-ui.css' => [$dist.'swagger-ui.css', 'text/css'],
            'openapi.yaml' => ['/openapi.yaml', 'application/yaml'],
            default => throw new NotFoundHttpException(),
        };

        return new BinaryFileResponse($this->projectDir.$path, headers: [
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'",
        ]);
    }
}
