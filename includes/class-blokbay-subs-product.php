<?php
/**
 * Product type "Crypto subscription": a simple product with a billing period (week, month, year) and an optional number of payments.
 *
 * @package Blokbay_Subs
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * The product type itself (a simple product with two more settings).
 */
class Blokbay_Subs_Product extends WC_Product_Simple {
	const TYPE = 'blokbay_subscription';

	/**
	 * Product type.
	 *
	 * @return string
	 */
	public function get_type() {
		return self::TYPE;
	}

	/**
	 * Billing period: week, month or year.
	 *
	 * @return string
	 */
	public function get_subs_period() {
		return Blokbay_Subs_Schedule::period( $this->get_meta( '_blokbay_subs_period' ) );
	}

	/**
	 * Number of payments (0 = until cancelled).
	 *
	 * @return int
	 */
	public function get_subs_length() {
		return max( 0, (int) $this->get_meta( '_blokbay_subs_length' ) );
	}
}

/**
 * Hooks of the product type: admin fields, price text, cart details, add to cart button.
 */
class Blokbay_Subs_Product_Type {

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_filter( 'product_type_selector', array( __CLASS__, 'selector' ) );
		add_filter( 'woocommerce_product_class', array( __CLASS__, 'product_class' ), 10, 2 );
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_script' ), 20 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_filter( 'woocommerce_add_to_cart_handler', array( __CLASS__, 'add_to_cart_handler' ), 10, 2 );
		add_action( 'woocommerce_' . Blokbay_Subs_Product::TYPE . '_add_to_cart', 'woocommerce_simple_add_to_cart', 30 );
	}

	/**
	 * Adds the type to the product type list.
	 *
	 * @param array $types Product types.
	 * @return array
	 */
	public static function selector( $types ) {
		$types[ Blokbay_Subs_Product::TYPE ] = __( 'Crypto subscription', 'blokbay-crypto-subscriptions' );
		return $types;
	}

	/**
	 * Class of the product type.
	 *
	 * @param string $classname    Class name.
	 * @param string $product_type Product type.
	 * @return string
	 */
	public static function product_class( $classname, $product_type ) {
		return Blokbay_Subs_Product::TYPE === $product_type ? 'Blokbay_Subs_Product' : $classname;
	}

	/**
	 * True for a product of this type.
	 *
	 * @param mixed $product Product.
	 * @return bool
	 */
	public static function is_sub( $product ) {
		return $product instanceof Blokbay_Subs_Product;
	}

	/**
	 * Settings in the General tab.
	 */
	public static function fields() {
		global $product_object;
		$period = $product_object instanceof Blokbay_Subs_Product ? $product_object->get_subs_period() : 'month';
		$length = $product_object instanceof Blokbay_Subs_Product ? $product_object->get_subs_length() : 0;
		echo '<div class="options_group show_if_' . esc_attr( Blokbay_Subs_Product::TYPE ) . '">';
		woocommerce_wp_select(
			array(
				'id'          => '_blokbay_subs_period',
				'label'       => __( 'Billing period', 'blokbay-crypto-subscriptions' ),
				'value'       => $period,
				'options'     => array(
					'week'  => __( 'Every week', 'blokbay-crypto-subscriptions' ),
					'month' => __( 'Every month', 'blokbay-crypto-subscriptions' ),
					'year'  => __( 'Every year', 'blokbay-crypto-subscriptions' ),
				),
				'desc_tip'    => true,
				'description' => __( 'The regular price is paid at sign-up and then once per period, with a crypto payment link sent by email.', 'blokbay-crypto-subscriptions' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => '_blokbay_subs_length',
				'label'             => __( 'Number of payments', 'blokbay-crypto-subscriptions' ),
				'value'             => $length ? (string) $length : '',
				'type'              => 'number',
				'placeholder'       => __( 'Until cancelled', 'blokbay-crypto-subscriptions' ),
				'custom_attributes' => array(
					'min'  => '0',
					'step' => '1',
				),
				'desc_tip'          => true,
				'description'       => __( 'Optional. Total number of payments, the first one included. Leave empty for a subscription that runs until it is cancelled.', 'blokbay-crypto-subscriptions' ),
			)
		);
		wp_nonce_field( 'blokbay_subs_product', 'blokbay_subs_product_nonce' );
		echo '</div>';
	}

	/**
	 * Saves the settings (the product form is already protected by the WordPress nonce; ours is checked too).
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save( $product ) {
		if ( ! isset( $_POST['blokbay_subs_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['blokbay_subs_product_nonce'] ) ), 'blokbay_subs_product' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_product', $product->get_id() ) ) {
			return;
		}
		$period = isset( $_POST['_blokbay_subs_period'] ) ? sanitize_key( wp_unslash( $_POST['_blokbay_subs_period'] ) ) : 'month';
		$length = isset( $_POST['_blokbay_subs_length'] ) ? absint( wp_unslash( $_POST['_blokbay_subs_length'] ) ) : 0;
		$product->update_meta_data( '_blokbay_subs_period', Blokbay_Subs_Schedule::period( $period ) );
		$product->update_meta_data( '_blokbay_subs_length', min( 1000, $length ) );
	}

	/**
	 * On the product screen, shows the price, inventory and shipping options also for this type (they are tagged "show_if_simple").
	 *
	 * Runs at priority 20, after WooCommerce has registered its product screen script (its admin assets hook in later than this
	 * plugin, so at the default priority the WooCommerce handle did not exist yet and the script was never printed). The code goes in
	 * a small handle of its own that depends on the WooCommerce script, printed in the footer, so it always runs after it.
	 *
	 * @param string $hook Admin page.
	 */
	public static function admin_script( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || 'product' !== get_post_type() && ! ( isset( $_GET['post_type'] ) && 'product' === sanitize_key( wp_unslash( $_GET['post_type'] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether to print a script.
			return;
		}
		$deps = wp_script_is( 'wc-admin-product-meta-boxes', 'registered' ) ? array( 'jquery', 'wc-admin-product-meta-boxes' ) : array( 'jquery' );
		wp_register_script( 'blokbay-subs-product-admin', false, $deps, BLOKBAY_SUBS_VERSION, true );
		wp_enqueue_script( 'blokbay-subs-product-admin' );
		$type = esc_js( Blokbay_Subs_Product::TYPE );
		wp_add_inline_script( 'blokbay-subs-product-admin', "jQuery(function($){ $('.show_if_simple').addClass('show_if_{$type}'); $('.options_group.pricing').addClass('show_if_{$type}'); $('select#product-type').trigger('change'); });" );
	}

	/**
	 * Price text with the period: "$20.00 every month".
	 *
	 * @param string     $price   Price HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function price_html( $price, $product ) {
		if ( ! self::is_sub( $product ) || '' === (string) $price ) {
			return $price;
		}
		$out = $price . ' <span class="blokbay-subs-period">' . esc_html( Blokbay_Subs_Store::period_label( $product->get_subs_period() ) ) . '</span>';
		if ( $product->get_subs_length() ) {
			/* translators: %d: total number of payments. */
			$out .= ' <span class="blokbay-subs-length">(' . esc_html( sprintf( __( 'Number of payments: %d', 'blokbay-crypto-subscriptions' ), $product->get_subs_length() ) ) . ')</span>';
		}
		return $out;
	}

	/**
	 * Cart and checkout (classic and blocks): renewal details under the product name.
	 *
	 * @param array $data Item data.
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function item_data( $data, $item ) {
		$product = isset( $item['data'] ) ? $item['data'] : null;
		if ( ! self::is_sub( $product ) ) {
			return $data;
		}
		$data[] = array(
			'key'   => __( 'Renewal', 'blokbay-crypto-subscriptions' ),
			'value' => Blokbay_Subs_Store::period_label( $product->get_subs_period() ),
		);
		if ( $product->get_subs_length() ) {
			$data[] = array(
				'key'   => __( 'Number of payments', 'blokbay-crypto-subscriptions' ),
				'value' => (string) $product->get_subs_length(),
			);
		}
		return $data;
	}

	/**
	 * The add to cart form of a simple product works for this type.
	 *
	 * @param string     $handler Handler.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function add_to_cart_handler( $handler, $product ) {
		return self::is_sub( $product ) ? 'simple' : $handler;
	}

	/**
	 * True when the cart holds at least one crypto subscription.
	 *
	 * @return bool
	 */
	public static function cart_has_sub() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( isset( $item['data'] ) && self::is_sub( $item['data'] ) ) {
				return true;
			}
		}
		return false;
	}
}
