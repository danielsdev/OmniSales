<?php

declare(strict_types=1);

define('WP_INSTALLING', true);
define('DISABLE_WP_CRON', true);
$_SERVER['HTTP_HOST'] = 'store';
$_SERVER['REQUEST_URI'] = '/';

require 'wp-load.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';

if (is_blog_installed()) {
    exit;
}

add_filter('pre_wp_mail', '__return_false');
wp_install('Test store', 'operator', 'operator@example.invalid', false, '', bin2hex(random_bytes(24)));
wp_installing(false);

$result = activate_plugin('woocommerce/woocommerce.php');
if (is_wp_error($result)) {
    throw new RuntimeException('WooCommerce activation failed.');
}

update_option('woocommerce_currency', 'BRL');
