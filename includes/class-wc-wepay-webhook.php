<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Optional REST webhook: register URL with WEPAY team.
 * POST /wp-json/wepay/v1/webhook
 */
class WC_Wepay_Webhook
{
    public static function register(): void
    {
        add_action('rest_api_init', function () {
            register_rest_route('wepay/v1', '/webhook', [
                'methods' => 'POST',
                'callback' => [self::class, 'rest_callback'],
                'permission_callback' => '__return_true',
            ]);
        });
    }

    public static function rest_callback(WP_REST_Request $request): WP_REST_Response
    {
        $gateway = self::gateway();
        if (!$gateway) {
            return new WP_REST_Response(['ok' => false, 'error' => 'gateway_unavailable'], 503);
        }
        return self::handle($request, $gateway);
    }

    private static function gateway(): ?WC_Gateway_Wepay
    {
        if (!function_exists('WC') || !WC()->payment_gateways()) {
            return null;
        }
        $all = WC()->payment_gateways()->payment_gateways();
        $g = $all['wepay_checkout'] ?? null;
        return $g instanceof WC_Gateway_Wepay ? $g : null;
    }

    public static function handle(WP_REST_Request $request, WC_Gateway_Wepay $gateway): WP_REST_Response
    {
        $secret = (string) $gateway->get_option('webhook_secret');
        if ($secret !== '') {
            // Extend when WePay documents a signature header.
        }

        $body = $request->get_json_params();
        if (!is_array($body)) {
            $body = json_decode($request->get_body(), true);
        }
        if (!is_array($body)) {
            return new WP_REST_Response(['ok' => false, 'error' => 'invalid_json'], 400);
        }

        $invoice_id = isset($body['invoiceId']) ? (string) $body['invoiceId'] : '';
        $status = isset($body['status']) ? (string) $body['status'] : '';

        if ($invoice_id === '') {
            return new WP_REST_Response(['ok' => false, 'error' => 'missing_invoiceId'], 400);
        }

        $orders = wc_get_orders([
            'limit' => 1,
            'meta_key' => '_wepay_invoice_id',
            'meta_value' => $invoice_id,
            'return' => 'objects',
        ]);

        if (empty($orders)) {
            return new WP_REST_Response(['ok' => true, 'note' => 'order_not_found'], 200);
        }

        /** @var WC_Order $order */
        $order = $orders[0];

        if (stripos($status, 'success') !== false || $status === 'Payment Success') {
            if (!$order->is_paid()) {
                $order->payment_complete($invoice_id);
                $order->add_order_note(__('WEPAY webhook: Payment Success.', 'woocommerce-wepay-checkout'));
            }
        } elseif (stripos($status, 'fail') !== false || $status === 'Payment Failed') {
            $order->update_status('failed', __('WEPAY webhook: Payment Failed.', 'woocommerce-wepay-checkout'));
        }

        return new WP_REST_Response(['ok' => true], 200);
    }
}
