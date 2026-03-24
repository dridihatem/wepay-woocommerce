<?php

if (!defined('ABSPATH')) {
    exit;
}

class WC_Gateway_Wepay extends WC_Payment_Gateway
{
    public function __construct()
    {
        $this->id = 'wepay_checkout';
        $this->icon = '';
        $this->has_fields = false;
        $this->method_title = __('WEPAY Checkout (ClicToPay)', 'woocommerce-wepay-checkout');
        $this->method_description = __(
            'Customers are redirected to the hosted WePay / ClicToPay checkout. Signing runs on your server only.',
            'woocommerce-wepay-checkout'
        );
        $this->supports = ['products'];

        $this->init_form_fields();
        $this->init_settings();

        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');
        $this->enabled = $this->get_option('enabled');

        add_action(
            'woocommerce_update_options_payment_gateways_' . $this->id,
            [$this, 'process_admin_options']
        );
    }

    public function init_form_fields(): void
    {
        $this->form_fields = [
            'enabled' => [
                'title' => __('Enable/Disable', 'woocommerce-wepay-checkout'),
                'type' => 'checkbox',
                'label' => __('Enable WEPAY Checkout', 'woocommerce-wepay-checkout'),
                'default' => 'no',
            ],
            'title' => [
                'title' => __('Title', 'woocommerce-wepay-checkout'),
                'type' => 'text',
                'description' => __('Shown at checkout.', 'woocommerce-wepay-checkout'),
                'default' => __('Pay with WEPAY', 'woocommerce-wepay-checkout'),
                'desc_tip' => true,
            ],
            'description' => [
                'title' => __('Description', 'woocommerce-wepay-checkout'),
                'type' => 'textarea',
                'default' => __('You will be redirected to complete payment securely.', 'woocommerce-wepay-checkout'),
            ],
            'base_url' => [
                'title' => __('API base URL', 'woocommerce-wepay-checkout'),
                'type' => 'text',
                'default' => 'https://uatapi.clictopay.com',
                'description' => __('UAT: https://uatapi.clictopay.com — use production URL when provided.', 'woocommerce-wepay-checkout'),
            ],
            'merchant_id' => [
                'title' => __('Merchant ID (UUID)', 'woocommerce-wepay-checkout'),
                'type' => 'text',
                'default' => '',
            ],
            'secret_key' => [
                'title' => __('Merchant secret (HMAC)', 'woocommerce-wepay-checkout'),
                'type' => 'password',
                'default' => '',
                'description' => __('Never expose in the browser. Dashboard secret for invoice signing.', 'woocommerce-wepay-checkout'),
            ],
            'api_key' => [
                'title' => __('x-api-key (status API)', 'woocommerce-wepay-checkout'),
                'type' => 'password',
                'default' => '',
                'description' => __('Server-side only. Used for invoice status checks.', 'woocommerce-wepay-checkout'),
            ],
            'webhook_secret' => [
                'title' => __('Webhook verification (optional)', 'woocommerce-wepay-checkout'),
                'type' => 'password',
                'default' => '',
                'description' => __('If WePay provides a shared secret for webhooks, set it here (extend verify logic as documented).', 'woocommerce-wepay-checkout'),
            ],
        ];
    }

    private function api(): Wepay_Api
    {
        return new Wepay_Api(
            (string) $this->get_option('base_url'),
            (string) $this->get_option('merchant_id'),
            (string) $this->get_option('secret_key'),
            (string) $this->get_option('api_key')
        );
    }

    /**
     * Map WC order to invoice payload (field names aligned with API doc, including quanttiy / shipingPrice).
     */
    public function order_to_invoice_payload(WC_Order $order): array
    {
        $merchant_id = (string) $this->get_option('merchant_id');
        $redirect = add_query_arg(
            [
                'wepay_return' => '1',
                'order_id' => $order->get_id(),
                'key' => $order->get_order_key(),
            ],
            $order->get_checkout_order_received_url()
        );

        $products = [];
        $line_index = 0;
        foreach ($order->get_items('line_item') as $item) {
            /** @var WC_Order_Item_Product $item */
            $product = $item->get_product();
            $qty = (string) wc_format_decimal($item->get_quantity(), 2);
            $line_total = (string) wc_format_decimal($item->get_total(), 2);
            $line_sub = (string) wc_format_decimal($item->get_subtotal() / max(1, $item->get_quantity()), 2);
            $products[] = [
                'productId' => $product ? (int) $product->get_id() : (int) (time() + $line_index),
                'productName' => $item->get_name(),
                'pricePerUnit' => $line_sub,
                'productDiscount' => '0.00',
                'quanttiy' => $qty,
                'totalPrice' => $line_total,
            ];
            $line_index++;
        }

        $shipping = (string) wc_format_decimal($order->get_shipping_total(), 2);
        $subtotal = (string) wc_format_decimal($order->get_subtotal(), 2);
        $discount = (string) wc_format_decimal($order->get_discount_total(), 2);
        $total_ex_tax = (string) wc_format_decimal($order->get_total() - $order->get_total_tax(), 2);
        $tax = (string) wc_format_decimal($order->get_total_tax(), 2);
        $invoice_total = (string) wc_format_decimal($order->get_total(), 2);

        return [
            'merchantId' => $merchant_id,
            'userId' => null,
            'customer' => [
                'name' => trim($order->get_formatted_billing_full_name()) ?: $order->get_billing_email(),
                'email' => $order->get_billing_email(),
                'phoneNum' => $order->get_billing_phone() ?: '',
                'address' => trim(implode(', ', array_filter([
                    $order->get_billing_address_1(),
                    $order->get_billing_address_2(),
                    $order->get_billing_city(),
                    $order->get_billing_postcode(),
                    $order->get_billing_country(),
                ]))),
                'language' => substr(get_locale(), 0, 5),
                'vatId' => '',
            ],
            'products' => $products,
            'shipingPrice' => $shipping,
            'sendBy' => 'email',
            'totalItem' => $order->get_item_count(),
            'subTotal' => $subtotal,
            'discount' => $discount,
            'totalWithoutTax' => $total_ex_tax,
            'taxValue' => $tax,
            'invoiceTotal' => $invoice_total,
            'invoiceStatus' => false,
            'paymentLink' => '',
            'description' => sprintf(__('Order #%s', 'woocommerce-wepay-checkout'), $order->get_order_number()),
            'status' => 'created',
            'signature' => '',
            'redirectUrl' => $redirect,
        ];
    }

    public function process_payment($order_id): array
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return ['result' => 'failure'];
        }

        try {
            $payload = $this->order_to_invoice_payload($order);
            $api = $this->api();
            $response = $api->create_invoice($payload);
            $link = Wepay_Api::extract_payment_link($response);
            $invoice_id = Wepay_Api::extract_invoice_id($response);

            if (!$link) {
                wc_get_logger()->error(
                    'WEPAY: No paymentLink in response: ' . wp_json_encode($response),
                    ['source' => 'wepay-checkout']
                );
                wc_add_notice(__('Could not start payment. Please try again or contact the store.', 'woocommerce-wepay-checkout'), 'error');
                return ['result' => 'failure'];
            }

            if ($invoice_id) {
                $order->update_meta_data('_wepay_invoice_id', $invoice_id);
                $order->set_transaction_id($invoice_id);
            }
            $order->update_meta_data('_wepay_last_response', wp_json_encode($response));
            $order->update_status('pending', __('Awaiting WEPAY payment.', 'woocommerce-wepay-checkout'));
            $order->save();

            return [
                'result' => 'success',
                'redirect' => $link,
            ];
        } catch (Throwable $e) {
            wc_get_logger()->error('WEPAY: ' . $e->getMessage(), ['source' => 'wepay-checkout']);
            wc_add_notice(__('Payment could not be initiated.', 'woocommerce-wepay-checkout'), 'error');
            return ['result' => 'failure'];
        }
    }
}
