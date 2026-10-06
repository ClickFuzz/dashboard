<?php
defined('ABSPATH') || exit;

/**
 * CF_Runtime — loads the ClickFuzz runtime script on the WordPress frontend.
 *
 * The runtime handles form injection, menu config, published feature packages,
 * and other ClickFuzz-owned behaviours identically to published HTML sites.
 * Tokens are stored during the pairing handshake by CF_Settings.
 */
class CF_Runtime
{
    public static function print_script(): void
    {
        $redesign_token = (string) get_option('cf_redesign_token', '');
        $site_token     = (string) get_option('cf_site_token', '');

        if (!$redesign_token || !$site_token) {
            return;
        }

        // Validate — both tokens must be 64-char hex strings.
        if (!preg_match('/^[a-f0-9]{64}$/', $redesign_token) ||
            !preg_match('/^[a-f0-9]{64}$/', $site_token)) {
            return;
        }

        $customer_name = sanitize_text_field((string) get_option('cf_customer_name', ''));

        echo '<script src="https://clickfuzz.com/dashboard/pitchsnap/runtime.js"'
           . ' data-redesign-token="' . esc_attr($redesign_token) . '"'
           . ' data-site-token="' . esc_attr($site_token) . '"'
           . ' data-site-mode="published"';

        if ($customer_name !== '') {
            echo ' data-customer-name="' . esc_attr($customer_name) . '"';
        }

        echo '></script>' . "\n";
    }
}
