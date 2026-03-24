<?php
/**
 * Plugin Name: WEPAY Checkout (ClicToPay)
 * Plugin URI: https://dawebcompany.tn
 * Description: Redirect checkout for WePay / ClicToPay Invoice API. Server-side signing only.
 * Version: 1.0.0
 * Author: Dridi Hatem
 * Author URI: https://dawebcompany.tn
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 8.0
 */

if (!defined('ABSPATH')) {
    exit;
}

define('WC_WEPAY_CHECKOUT_VERSION', '1.0.0');
define('WC_WEPAY_CHECKOUT_PATH', plugin_dir_path(__FILE__));
define('WC_WEPAY_CHECKOUT_URL', plugin_dir_url(__FILE__));

add_action('plugins_loaded', 'wc_wepay_checkout_init', 11);

function wc_wepay_checkout_init(): void
{
    if (!class_exists('WooCommerce')) {
        return;
    }

    require_once WC_WEPAY_CHECKOUT_PATH . 'includes/class-wepay-api.php';
    require_once WC_WEPAY_CHECKOUT_PATH . 'includes/class-wc-gateway-wepay.php';
    require_once WC_WEPAY_CHECKOUT_PATH . 'includes/class-wc-wepay-webhook.php';

    add_filter('woocommerce_payment_gateways', function ($methods) {
        $methods[] = 'WC_Gateway_Wepay';
        return $methods;
    });

    WC_Wepay_Webhook::register();
}
