<?php
/**
 * Plugin Name:          Blokbay Crypto Subscriptions – Decentralized USDT & USDC Payments
 * Plugin URI:           https://blokbay.com/crypto-payment-gateway
 * Description:          Decentralized Crypto Payment Gateway. Crypto subscriptions and recurring crypto payments for WooCommerce: weekly, monthly or yearly plans paid in USDT, USDC, ETH, BTC or SOL. Every renewal is a payment link sent by email, paid straight to your wallet. Works alone or with WooCommerce Subscriptions. 1% per payment.
 * Version:              1.1.2
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Blokbay
 * Author URI:           https://blokbay.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          blokbay-crypto-subscriptions
 * Domain Path:          /languages
 * WC requires at least: 9.0
 * WC tested up to:      11.4
 *
 * @package Blokbay_Subs
 */

defined( 'ABSPATH' ) || exit;

define( 'BLOKBAY_SUBS_VERSION', '1.1.2' );
define( 'BLOKBAY_SUBS_FILE', __FILE__ );

/**
 * Declares compatibility with High-Performance Order Storage and with the Cart and Checkout blocks.
 */
function blokbay_subs_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'blokbay_subs_declare_compatibility' );

/**
 * Loads the classes once WooCommerce is available.
 */
function blokbay_subs_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) || ! class_exists( 'WC_Product_Simple' ) ) {
		return;
	}
	$dir = __DIR__ . '/includes/';
	require_once $dir . 'class-blokbay-subs-api.php';
	require_once $dir . 'class-blokbay-subs-connect.php';
	require_once $dir . 'class-blokbay-subs-schedule.php';
	require_once $dir . 'class-blokbay-subs-store.php';
	require_once $dir . 'class-blokbay-subs-product.php';
	require_once $dir . 'class-blokbay-subs-wcs.php';
	require_once $dir . 'class-blokbay-subs-gateway.php';
	require_once $dir . 'class-blokbay-subs-renewals.php';
	require_once $dir . 'class-blokbay-subs-account.php';
	add_filter( 'woocommerce_payment_gateways', 'blokbay_subs_add_gateway' );
	add_action( 'init', array( 'Blokbay_Subs_Store', 'register' ) );
	add_action( 'init', 'blokbay_subs_maybe_flush', 20 );
	add_action( 'woocommerce_api_blokbay_subs', 'blokbay_subs_webhook' );
	add_action( 'woocommerce_api_blokbay', 'blokbay_subs_shared_webhook', 5 );
	Blokbay_Subs_Product_Type::init();
	Blokbay_Subs_WCS::init();
	Blokbay_Subs_Renewals::init();
	Blokbay_Subs_Account::init();
	// One-click connection. When the Blokbay Crypto Payment Gateway plugin is active its webhook address is kept: it forwards the events.
	Blokbay_Subs_Connect::init(
		array(
			'capability'   => 'manage_woocommerce',
			'settings_url' => admin_url( 'admin.php?page=wc-settings&tab=checkout&section=blokbay_subs' ),
			'webhook_url'  => class_exists( 'Blokbay_WC_Gateway' ) ? add_query_arg( 'wc-api', 'blokbay', home_url( '/' ) ) : Blokbay_Subs_Gateway::webhook_url(),
			'logo'         => plugins_url( 'assets/images/crypto.svg', BLOKBAY_SUBS_FILE ),
			'get'          => static function () {
				return Blokbay_Subs_Gateway::instance()->keys();
			},
			'save'         => static function ( array $keys ) {
				Blokbay_Subs_Connect::wc_save( 'woocommerce_blokbay_subs_settings', $keys );
			},
		)
	);
	require_once __DIR__ . '/includes/class-blokbay-subs-chat.php';
	Blokbay_Subs_Chat::init( __FILE__, BLOKBAY_SUBS_VERSION );
	if ( is_admin() ) {
		add_action( 'woocommerce_settings_checkout', 'blokbay_subs_chat_row', 20 );
		require_once $dir . 'class-blokbay-subs-admin.php';
		Blokbay_Subs_Admin::init();
	}
}
add_action( 'plugins_loaded', 'blokbay_subs_init' );

/**
 * One line under the settings of the plugin, with the link to the settings of the optional chat button.
 */
function blokbay_subs_chat_row() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the current screen.
	$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
	if ( 'blokbay_subs' !== $section || ! current_user_can( Blokbay_Subs_Chat::CAPABILITY ) ) {
		return;
	}
	echo '<p id="blokbay-chat-row"><strong>' . esc_html__( 'Chat button', 'blokbay-crypto-subscriptions' ) . ':</strong> ' . esc_html__( 'Give your customers a private way to write to you. It is optional and off until you turn it on.', 'blokbay-crypto-subscriptions' ) . ' <a href="' . esc_url( Blokbay_Subs_Chat::settings_url() ) . '">' . esc_html__( 'Set up the chat button', 'blokbay-crypto-subscriptions' ) . '</a></p>';
}

/**
 * Adds the gateway to the WooCommerce list.
 *
 * @param array $methods Gateway class names.
 * @return array
 */
function blokbay_subs_add_gateway( $methods ) {
	$methods[] = 'Blokbay_Subs_Gateway';
	return $methods;
}

/**
 * Webhook endpoint of this plugin: https://your-site/?wc-api=blokbay_subs (authenticated by the HMAC signature, not by a nonce: the
 * request comes from the Blokbay server, not from a logged-in user).
 */
function blokbay_subs_webhook() {
	$gw = Blokbay_Subs_Gateway::instance();
	list( $code, $msg ) = $gw ? $gw->handle_webhook( Blokbay_Subs_API::raw_body(), Blokbay_Subs_API::signature_header() ) : array( 503, 'disabled' );
	blokbay_subs_reply( $code, $msg );
}

/**
 * Webhook address of the Blokbay Crypto Payment Gateway plugin (one webhook URL per Blokbay account): payments of subscription orders
 * are applied here, every other event is left to that plugin.
 */
function blokbay_subs_shared_webhook() {
	$gw  = Blokbay_Subs_Gateway::instance();
	$res = $gw ? $gw->handle_webhook( Blokbay_Subs_API::raw_body(), Blokbay_Subs_API::signature_header(), true ) : null;
	if ( null !== $res ) {
		blokbay_subs_reply( $res[0], $res[1] );
	}
}

/**
 * Plain text answer to a webhook.
 *
 * @param int    $code HTTP code.
 * @param string $msg  Message.
 */
function blokbay_subs_reply( $code, $msg ) {
	status_header( (int) $code );
	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo esc_html( $msg );
	exit;
}

/**
 * Activation: the account page address is registered on the next page load, the hourly task is scheduled by the plugin itself.
 */
function blokbay_subs_activate() {
	update_option( 'blokbay_subs_flush', 1, false );
}
register_activation_hook( __FILE__, 'blokbay_subs_activate' );

/**
 * Deactivation: stops the hourly task (subscriptions are kept; no renewal is sent while the plugin is inactive).
 */
function blokbay_subs_deactivate() {
	wp_clear_scheduled_hook( 'blokbay_subs_cron' );
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'blokbay_subs_deactivate' );

/**
 * Registers the "Crypto subscriptions" account page address once after activation.
 */
function blokbay_subs_maybe_flush() {
	if ( get_option( 'blokbay_subs_flush' ) ) {
		delete_option( 'blokbay_subs_flush' );
		flush_rewrite_rules();
	}
}

/**
 * Registers the payment method for the checkout block.
 */
function blokbay_subs_blocks_init() {
	if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}
	require_once __DIR__ . '/includes/class-blokbay-subs-blocks.php';
	add_action( 'woocommerce_blocks_payment_method_type_registration', 'blokbay_subs_register_block_method' );
}
add_action( 'woocommerce_blocks_loaded', 'blokbay_subs_blocks_init' );

/**
 * Registers the block integration.
 *
 * @param \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $registry Payment method registry.
 */
function blokbay_subs_register_block_method( $registry ) {
	$registry->register( new Blokbay_Subs_Blocks() );
}

/**
 * Adds a "Settings" link on the Plugins screen.
 *
 * @param array $links Action links.
 * @return array
 */
function blokbay_subs_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=blokbay_subs' ) ) . '">' . esc_html__( 'Settings', 'blokbay-crypto-subscriptions' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'blokbay_subs_action_links' );
