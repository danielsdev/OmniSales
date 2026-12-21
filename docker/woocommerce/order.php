<?php

declare(strict_types=1);

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;

define('DISABLE_WP_CRON', true);
$_SERVER['HTTP_HOST'] = 'store';
$_SERVER['REQUEST_URI'] = '/';
require 'wp-load.php';

add_filter('pre_wp_mail', '__return_false');
add_filter('woocommerce_webhook_enable_delivery_log', '__return_false');
add_filter('woocommerce_webhook_deliver_async', '__return_false');
// WordPress blocks private destinations by default. Allow just this test URL.
add_filter(
    'http_request_host_is_external',
    static fn (bool $allowed, string $host, string $url): bool => $url === 'http://receiver:8080/' || $allowed,
    10,
    3,
);

woocommerce_register_additional_checkout_field([
    'id' => 'arctron/cpf',
    'label' => 'CPF',
    'location' => 'order',
    'type' => 'text',
    'required' => true,
]);
$fields = wc_get_container()->get(CheckoutFields::class);
if ($fields->get_field_location('arctron/cpf') !== 'order') {
    throw new RuntimeException('Order field registration failed.');
}

$webhook = new WC_Webhook();
$webhook->set_name('Order probe');
$webhook->set_user_id(get_user_by('login', 'operator')->ID);
$webhook->set_topic('order.created');
$webhook->set_status('active');
$webhook->set_api_version('wp_api_v3');
$webhook->set_secret(getenv('WEBHOOK_SECRET'));
$webhook->set_delivery_url('http://receiver:8080/');
$webhook->save();

if ($webhook->deliver_ping() !== true) {
    throw new RuntimeException('Webhook activation ping failed.');
}
echo "Activation ping accepted.\n";
$webhook->enqueue();

$product = new WC_Product_Simple();
$product->set_name('Test product');
$product->set_regular_price('10.00');
$product->set_virtual(true);
$product->save();

$order = new WC_Order();
$order->set_currency('BRL');
$order->set_billing_first_name('Test');
$order->set_billing_last_name('Customer');
$order->set_billing_email('customer@example.invalid');
$order->set_status('processing');
$fields->persist_field_for_order('arctron/cpf', '00000000000', $order);
$order->add_product($product, 2);
$order->calculate_totals(false);
$order->save();

$delivered = false;
add_action(
    'woocommerce_webhook_delivery',
    static function (array $request, array|WP_Error $response) use ($order, &$delivered): void {
        $status = wp_remote_retrieve_response_code($response);
        if ($status !== 200 || wp_remote_retrieve_body($response) !== (string) $order->get_id()) {
            throw new RuntimeException('Unexpected webhook response. HTTP '.($status ?: 'unavailable'));
        }

        $delivered = true;
    },
    10,
    2,
);

// WooCommerce drains its queue at shutdown with priority 10.
add_action('shutdown', static function () use (&$delivered): void {
    if (!$delivered) {
        fwrite(STDERR, "No order webhook received.\n");
        exit(1);
    }

    echo 'WooCommerce '.WC_VERSION." order.created verified (signature, status, quantity, CPF metadata).\n";
}, 20);
