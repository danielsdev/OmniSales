<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[WithEnvironmentVariable('WOOCOMMERCE_WEBHOOK_SECRET', self::SECRET)]
#[WithEnvironmentVariable('WOOCOMMERCE_STORE_ID', 'test-store')]
final class WooCommerceWebhookTest extends PurchaseWriteTestCase
{
    private const string SECRET = 'test-only-signing-key';
    private const string FORM = 'application/x-www-form-urlencoded';

    public function testAcceptsSignedOrderAndIgnoresDivergentUpdateAndRedelivery(): void
    {
        $body = $this->order();
        $created = $this->signed($body);
        self::assertSame(201, $created->getStatusCode());
        self::assertJsonStringEqualsJsonString('{"status":"created"}', (string) $created->getContent());

        $update = str_replace(['processing', 'Store pickup', 'Notebook'], ['completed', 'Changed', 'Another item'], $body);
        foreach ([$this->signed($update, 'order.updated'), $this->signed($body)] as $duplicate) {
            self::assertSame(200, $duplicate->getStatusCode());
            self::assertJsonStringEqualsJsonString('{"status":"duplicate"}', (string) $duplicate->getContent());
        }

        $rows = $this->database->fetchAllAssociative(
            "SELECT p.source, p.notes, p.total_amount, p.discount_amount, i.unit_price, i.quantity, pr.name
             FROM purchases p JOIN purchase_items i ON i.purchase_id = p.id JOIN products pr ON pr.id = i.product_id
             WHERE p.reference = 'woocommerce:test-store:42'",
        );
        self::assertSame([[
            'source' => 'woocommerce', 'notes' => 'Store pickup', 'total_amount' => '18.50',
            'discount_amount' => '1.50', 'unit_price' => '10.00', 'quantity' => 2, 'name' => 'Notebook',
        ]], $rows);
    }

    public function testAnIgnoredOrderCanBeAcceptedOnUpdate(): void
    {
        $before = $this->counts();
        $ignored = $this->signed('{"id":42,"status":"pending"}');
        self::assertSame(200, $ignored->getStatusCode());
        self::assertJsonStringEqualsJsonString('{"status":"ignored"}', (string) $ignored->getContent());
        self::assertSame($before, $this->counts());

        $body = str_replace('processing', 'completed', $this->order());
        self::assertSame(201, $this->signed($body, 'order.updated')->getStatusCode());
        self::assertSame(200, $this->signed('{"id":42,"status":"cancelled"}', 'order.updated')->getStatusCode());
        self::assertSame(1, $this->database->fetchOne("SELECT count(*) FROM purchases WHERE reference = 'woocommerce:test-store:42'"));
    }

    public function testAuthenticatesTheOriginalBytesBeforeParsing(): void
    {
        $before = $this->counts();
        $body = $this->order();
        self::assertSame(401, $this->post($body)->getStatusCode());
        self::assertSame(401, $this->post('{', 'wrong')->getStatusCode());
        self::assertSame(401, $this->post($body.' ', $this->signature($body))->getStatusCode());
        self::assertSame(400, $this->signed('{')->getStatusCode());
        self::assertSame(422, $this->signed($body, 'product.created')->getStatusCode());
        self::assertSame(415, $this->post($body, $this->signature($body), type: 'text/plain')->getStatusCode());
        self::assertSame($before, $this->counts());
    }

    #[WithEnvironmentVariable('WOOCOMMERCE_WEBHOOK_SECRET', '')]
    public function testEmptySecretDisablesTheEndpoint(): void
    {
        $before = $this->counts();
        $body = $this->order();
        self::assertSame(503, $this->post($body, $this->signature($body, ''))->getStatusCode());
        self::assertSame(503, $this->post('webhook_id=1', type: self::FORM)->getStatusCode());
        self::assertSame($before, $this->counts());
    }

    public function testOnlyAcceptsActivationFormWithAPositiveWebhookId(): void
    {
        $before = $this->counts();
        $ping = $this->post('webhook_id=12', type: self::FORM);
        self::assertSame(204, $ping->getStatusCode());
        self::assertSame('', $ping->getContent());
        self::assertSame(415, $this->post('webhook_id=0', type: self::FORM)->getStatusCode());
        self::assertSame(415, $this->post('webhook_id=12&data=test', type: self::FORM)->getStatusCode());
        self::assertSame(401, $this->post('{"webhook_id":12}')->getStatusCode());
        self::assertSame($before, $this->counts());
    }

    public function testInvalidPayloadsAndInconsistentTotalsLeaveNoData(): void
    {
        $before = $this->counts();
        $body = $this->order();
        foreach (['[]', str_replace('arctron/cpf', 'other', $body), str_replace('18.50', '18.51', $body)] as $invalid) {
            $response = $this->signed($invalid);
            self::assertSame(422, $response->getStatusCode());
            self::assertStringNotContainsString('@', (string) $response->getContent());
            self::assertStringNotContainsString('012.345', (string) $response->getContent());
            self::assertSame($before, $this->counts());
        }
        self::assertSame(201, $this->signed($body)->getStatusCode());
    }

    private function order(): string
    {
        return (string) file_get_contents(__DIR__.'/../Fixtures/woocommerce-order.json');
    }

    private function signature(string $body, string $key = self::SECRET): string
    {
        return base64_encode(hash_hmac('sha256', $body, $key, true));
    }

    private function signed(string $body, string $topic = 'order.created'): Response
    {
        return $this->post($body, $this->signature($body), $topic);
    }

    private function post(string $body, ?string $signature = null, string $topic = 'order.created', string $type = 'application/json'): Response
    {
        $server = ['CONTENT_TYPE' => $type, 'HTTP_X_WC_WEBHOOK_TOPIC' => $topic];
        if ($signature !== null) {
            $server['HTTP_X_WC_WEBHOOK_SIGNATURE'] = $signature;
        }

        $request = Request::create('/api/v1/webhooks/woocommerce', 'POST', server: $server, content: $body);
        self::assertNotNull(self::$kernel);

        return self::$kernel->handle($request);
    }
}
