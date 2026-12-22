<?php

declare(strict_types=1);

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;

define('DISABLE_WP_CRON', true);
$_SERVER['HTTP_HOST'] = 'store';
$_SERVER['REQUEST_URI'] = '/';
require 'wp-load.php';

const ANALYTICS_API = 'http://backend:8000/api/v1';
const WEBHOOK_URL = ANALYTICS_API.'/webhooks/woocommerce';

add_filter('pre_wp_mail', '__return_false');
add_filter('woocommerce_webhook_enable_delivery_log', '__return_false');
add_filter('woocommerce_webhook_deliver_async', '__return_false');
// WordPress blocks private destinations by default. Allow just this test URL.
add_filter(
    'http_request_host_is_external',
    static fn (bool $allowed, string $host, string $url): bool => $url === WEBHOOK_URL || $allowed,
    10,
    3,
);
add_filter(
    'http_allowed_safe_ports',
    static fn (array $ports, string $host, string $url): array => $url === WEBHOOK_URL ? [...$ports, 8000] : $ports,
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
$webhook->set_name('Purchase Analytics');
$webhook->set_user_id(get_user_by('login', 'operator')->ID);
$webhook->set_topic('order.created');
$webhook->set_status('active');
$webhook->set_api_version('wp_api_v3');
$webhook->set_secret(getenv('WEBHOOK_SECRET'));
$webhook->set_delivery_url(WEBHOOK_URL);
$webhook->save();
// Keep just the store and its order sequence between development runs.
register_shutdown_function(static fn () => $webhook->delete(true));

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
$order->set_customer_note('Store pickup');
$fields->persist_field_for_order('arctron/cpf', '01234567890', $order);
$order->add_product($product, 2, ['total' => '18.50']);
$order->calculate_totals(false);
$order->save();

$deliveries = [];
add_action(
    'woocommerce_webhook_delivery',
    static function (array $request, array|WP_Error $response) use (&$deliveries): void {
        $body = json_decode(wp_remote_retrieve_body($response), true);
        $deliveries[] = [wp_remote_retrieve_response_code($response), $body['status'] ?? null];
    },
    10,
    2,
);

// WooCommerce drains its queue at shutdown with priority 10.
add_action('shutdown', static function () use ($order, $webhook, &$deliveries): void {
    if ($deliveries !== [[201, 'created']]) {
        throw new RuntimeException('Unexpected automatic delivery. HTTP '.($deliveries[0][0] ?? 'unavailable'));
    }
    echo 'WooCommerce '.WC_VERSION." order.created: HTTP 201 created.\n";

    $webhook->deliver($order->get_id());
    if ($deliveries !== [[201, 'created'], [200, 'duplicate']]) {
        throw new RuntimeException('Unexpected redelivery. HTTP '.($deliveries[1][0] ?? 'unavailable'));
    }
    echo "Redelivery: HTTP 200 duplicate.\n";

    $reference = 'woocommerce:'.getenv('STORE_ID').':'.$order->get_id();
    $filter = '?reference='.rawurlencode($reference);
    $list = readAnalytics('/purchases'.$filter);
    if ($list['meta']['total'] !== 1 || $list['data'][0]['reference'] !== $reference) {
        throw new RuntimeException('Expected exactly one purchase.');
    }

    $purchase = readAnalytics('/purchases/'.$list['data'][0]['id'])['data'];
    if ($purchase['source'] !== 'woocommerce' || $purchase['customer']['cpf'] !== '01234567890'
        || $purchase['notes'] !== 'Store pickup' || $purchase['items'][0]['unit_price'] !== '10.00'
        || $purchase['items'][0]['quantity'] !== 2
    ) {
        throw new RuntimeException('Unexpected purchase details.');
    }

    $summary = readAnalytics('/analytics/summary'.$filter)['data'];
    if ($summary['purchase_count'] !== 1 || $summary['units_sold'] !== 2
        || $summary['total_product_amount'] !== '20.00' || $summary['total_discount'] !== '1.50'
        || $summary['total_amount'] !== '18.50'
    ) {
        throw new RuntimeException('Unexpected purchase metrics.');
    }
    echo "$reference verified: 1 purchase, 2 units, BRL 20.00 gross, 1.50 discount, 18.50 net.\n";
}, 20);

function readAnalytics(string $path): array
{
    $response = wp_remote_get(ANALYTICS_API.$path, [
        'redirection' => 0,
        'headers' => ['Authorization' => 'Bearer '.getenv('API_READ_TOKEN')],
    ]);
    if (wp_remote_retrieve_response_code($response) !== 200) {
        throw new RuntimeException('Purchase query failed.');
    }

    return json_decode(wp_remote_retrieve_body($response), true, flags: JSON_THROW_ON_ERROR);
}
