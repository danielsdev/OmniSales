<?php

declare(strict_types=1);

// Isolated test assertion. Never log or persist the request.
if (isset($_POST['webhook_id'])) {
    http_response_code(204);

    return;
}

$body = file_get_contents('php://input');
$signature = base64_encode(hash_hmac('sha256', $body, getenv('WEBHOOK_SECRET'), true));

if (!hash_equals($signature, $_SERVER['HTTP_X_WC_WEBHOOK_SIGNATURE'] ?? '')) {
    http_response_code(401);

    return;
}

$order = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
$metadata = array_column($order['meta_data'] ?? [], 'value', 'key');

if (($_SERVER['HTTP_X_WC_WEBHOOK_TOPIC'] ?? '') !== 'order.created'
    || ($order['status'] ?? '') !== 'processing'
    || ($order['line_items'][0]['quantity'] ?? 0) !== 2
    || ($metadata['_wc_other/arctron/cpf'] ?? '') !== '00000000000'
) {
    http_response_code(422);

    return;
}

echo $order['id'];
