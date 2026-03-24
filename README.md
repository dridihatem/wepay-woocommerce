# WEPAY Checkout — WooCommerce

WePay / ClicToPay hosted checkout for WooCommerce (server-side invoice signing).

**Author:** [Dridi Hatem](https://dawebcompany.tn) · [dridihatem@gmail.com](mailto:dridihatem@gmail.com) · [dawebcompany.tn](https://dawebcompany.tn)

**Repository:** [github.com/dridihatem/wepay-woocommerce](https://github.com/dridihatem/wepay-woocommerce)

## Install

1. Download or clone this repo into `wp-content/plugins/wepay-woocommerce-checkout` (folder name can vary).
2. In WordPress admin: **Plugins → Activate** “WEPAY Checkout (ClicToPay)”.
3. **WooCommerce → Settings → Payments** → configure **WEPAY Checkout**: Merchant ID, secret key, API key, base URL.

## Webhook (optional)

Register with WePay:

`https://your-site.com/wp-json/wepay/v1/webhook`
