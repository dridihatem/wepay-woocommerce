<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WePay / ClicToPay Invoice API — signing and HTTP (server-side only).
 */
class Wepay_Api
{
    private string $base_url;
    private string $merchant_id;
    private string $secret_key;
    private string $api_key;

    public function __construct(string $base_url, string $merchant_id, string $secret_key, string $api_key)
    {
        $this->base_url = rtrim($base_url, '/');
        $this->merchant_id = $merchant_id;
        $this->secret_key = $secret_key;
        $this->api_key = $api_key;
    }

    /**
     * Build { data: base64(json), signature: hex_hmac_sha256 } per integration doc.
     */
    public function build_signed_body(array $invoice_payload): array
    {
        $json = wp_json_encode($invoice_payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('WEPAY: could not encode invoice JSON.');
        }
        $encoded = base64_encode($json);
        $raw = hash_hmac('sha256', $encoded, $this->secret_key, true);
        $signature = strtoupper(bin2hex($raw));

        return [
            'data' => $encoded,
            'signature' => $signature,
        ];
    }

    public function create_invoice(array $invoice_payload): array
    {
        $body = $this->build_signed_body($invoice_payload);
        // Doc shows UAT host with path split across lines; confirm with WePay if this 404s.
        $url = $this->base_url . '/merchants/invoice/online';

        $response = wp_remote_post($url, [
            'timeout' => 60,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'body' => wp_json_encode($body),
        ]);

        if (is_wp_error($response)) {
            throw new RuntimeException($response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $raw_body = wp_remote_retrieve_body($response);
        $decoded = json_decode($raw_body, true);

        if ($code < 200 || $code >= 300) {
            $msg = is_array($decoded) ? wp_json_encode($decoded) : $raw_body;
            throw new RuntimeException('WEPAY invoice API HTTP ' . $code . ': ' . $msg);
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * GET /merchants/{merchantId}/invoice/{invoiceId}/status
     */
    public function get_invoice_status(string $invoice_id): array
    {
        $url = sprintf(
            '%s/merchants/%s/invoice/%s/status',
            $this->base_url,
            rawurlencode($this->merchant_id),
            rawurlencode($invoice_id)
        );

        $response = wp_remote_get($url, [
            'timeout' => 30,
            'headers' => [
                'Accept' => 'application/json',
                'x-api-key' => $this->api_key,
                'X-Requested-With' => 'XMLHttpRequest',
            ],
        ]);

        if (is_wp_error($response)) {
            throw new RuntimeException($response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $raw_body = wp_remote_retrieve_body($response);
        $decoded = json_decode($raw_body, true);

        if ($code < 200 || $code >= 300) {
            $msg = is_array($decoded) ? wp_json_encode($decoded) : $raw_body;
            throw new RuntimeException('WEPAY status API HTTP ' . $code . ': ' . $msg);
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Extract payment URL from create-invoice response (handles common shapes).
     */
    public static function extract_payment_link(array $response): ?string
    {
        $keys = ['paymentLink', 'payment_link', 'url', 'link'];
        foreach ($keys as $k) {
            if (!empty($response[$k]) && is_string($response[$k])) {
                return $response[$k];
            }
        }
        if (!empty($response['data']) && is_array($response['data'])) {
            foreach ($keys as $k) {
                if (!empty($response['data'][$k]) && is_string($response['data'][$k])) {
                    return $response['data'][$k];
                }
            }
        }
        return null;
    }

    /**
     * Extract invoice id from create-invoice response.
     */
    public static function extract_invoice_id(array $response): ?string
    {
        $keys = ['invoiceId', 'invoice_id', 'id'];
        foreach ($keys as $k) {
            if (!empty($response[$k]) && (is_string($response[$k]) || is_numeric($response[$k]))) {
                return (string) $response[$k];
            }
        }
        if (!empty($response['data']) && is_array($response['data'])) {
            foreach ($keys as $k) {
                if (!empty($response['data'][$k])) {
                    return (string) $response['data'][$k];
                }
            }
        }
        return null;
    }
}
