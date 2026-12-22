<?php

declare(strict_types=1);

namespace App\Integration\WooCommerce;

use App\Sales\Application\Command\ProcessPurchase\ProcessPurchaseCommand;
use App\Sales\Presentation\Http\PurchaseWriteResponse;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class WooCommerceWebhookController
{
    public function __construct(
        #[SensitiveParameter] private string $secret,
        private WooCommercePurchaseMapper $mapper,
        private PurchaseWriteResponse $response,
    ) {
    }

    #[Route('/api/v1/webhooks/woocommerce', name: 'woocommerce_webhook', methods: ['POST'], format: 'json')]
    public function __invoke(Request $request): Response
    {
        if (trim($this->secret) === '') {
            return $this->response->error(503, 'webhook_unavailable', 'Webhook is not configured.');
        }

        $body = $request->getContent();
        // Activation is an unsigned form. Never dispatch a command for a ping.
        if ($request->getContentTypeFormat() === 'form' && preg_match('/\Awebhook_id=[1-9][0-9]*\z/', $body)) {
            return new Response(status: 204);
        }

        if ($request->getContentTypeFormat() !== 'json') {
            return $this->response->error(415, 'unsupported_media_type', 'Expected application/json.');
        }

        $expected = base64_encode(hash_hmac('sha256', $body, $this->secret, true));
        if (!hash_equals($expected, $request->headers->get('X-WC-Webhook-Signature') ?? '')) {
            return $this->response->error(401, 'invalid_signature', 'Invalid webhook signature.');
        }

        $topic = $request->headers->get('X-WC-Webhook-Topic');
        if (!in_array($topic, ['order.created', 'order.updated'], true)) {
            return $this->response->error(422, 'unsupported_topic', 'Unsupported webhook topic.');
        }

        return $this->response->respond(fn (): ?ProcessPurchaseCommand => $this->mapper->fromJson($body));
    }
}
