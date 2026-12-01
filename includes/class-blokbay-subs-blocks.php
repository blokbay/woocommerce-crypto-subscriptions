<?php
/**
 * Checkout block support (WooCommerce Blocks): registers the method; the payment itself happens on the Blokbay payment page.
 *
 * @package Blokbay_Subs
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Payment method type "blokbay_subs" for the Cart and Checkout blocks.
 */
final class Blokbay_Subs_Blocks extends AbstractPaymentMethodType {

	/**
	 * Payment method name (same id as the gateway).
	 *
	 * @var string
	 */
	protected $name = 'blokbay_subs';

	/**
	 * Loads the gateway settings.
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_blokbay_subs_settings', array() );
	}

	/**
	 * Active when the gateway is available for the current cart.
	 *
	 * @return bool
	 */
	public function is_active() {
		$gw = Blokbay_Subs_Gateway::instance();
		return $gw && $gw->is_available();
	}

	/**
	 * Script that registers the method in the checkout block.
	 *
	 * @return array
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'blokbay-subs-blocks',
			plugins_url( 'assets/js/blocks.js', BLOKBAY_SUBS_FILE ),
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
			BLOKBAY_SUBS_VERSION,
			true
		);
		return array( 'blokbay-subs-blocks' );
	}

	/**
	 * Data passed to the script (title and description set by the merchant, supported features).
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		$gw = Blokbay_Subs_Gateway::instance();
		return array(
			'title'       => isset( $this->settings['title'] ) ? wp_strip_all_tags( (string) $this->settings['title'] ) : __( 'Pay with crypto', 'blokbay-crypto-subscriptions' ),
			'description' => wp_strip_all_tags( isset( $this->settings['description'] ) ? (string) $this->settings['description'] : ( $gw ? $gw->description : '' ) ),
			'supports'    => $gw ? array_values( $gw->supports ) : array( 'products' ),
		);
	}
}
