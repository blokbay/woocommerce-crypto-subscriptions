<?php
/**
 * Payment method "Crypto subscriptions (Blokbay)": first payment at checkout and every renewal on the Blokbay payment page.
 * Renewals are invoices: the customer pays each one with a link sent by email, nothing is ever pulled from a wallet.
 *
 * @package Blokbay_Subs
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payment gateway "blokbay_subs".
 */
class Blokbay_Subs_Gateway extends WC_Payment_Gateway {
	const ID      = 'blokbay_subs';
	const META_ID = '_blokbay_subs_payment_id';

	/**
	 * Sets up the gateway, its settings and its hooks.
	 */
	public function __construct() {
		$this->id                 = self::ID;
		$this->method_title       = __( 'Crypto subscriptions (Blokbay)', 'blokbay-crypto-subscriptions' );
		$this->method_description = __( 'Recurring crypto payments: the customer pays the first period at checkout and every renewal with a payment link sent by email. Funds go straight to your wallet, 1% per payment, no monthly fee.', 'blokbay-crypto-subscriptions' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );
		if ( Blokbay_Subs_WCS::active() ) {
			$this->supports = array_merge( $this->supports, Blokbay_Subs_WCS::SUPPORTS );
		}
		$this->icon = plugins_url( 'assets/images/crypto.svg', BLOKBAY_SUBS_FILE );
		$this->init_form_fields();
		$this->init_settings();
		$this->title       = $this->get_option( 'title', __( 'Pay with crypto', 'blokbay-crypto-subscriptions' ) );
		$this->description = Blokbay_Subs_Connect::only_my_coins( $this->get_option( 'description', __( 'Pay in crypto (USDT, USDC, ETH, BTC or SOL). Renewals are paid with a link sent by email: nothing is charged automatically.', 'blokbay-crypto-subscriptions' ) ) );
		$this->enabled     = $this->get_option( 'enabled', 'no' );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_check' ) );
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'        => array(
				'title'   => __( 'Enable', 'blokbay-crypto-subscriptions' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable crypto subscriptions with Blokbay', 'blokbay-crypto-subscriptions' ),
				'default' => 'no',
			),
			'title'          => array(
				'title'   => __( 'Title', 'blokbay-crypto-subscriptions' ),
				'type'    => 'text',
				'default' => __( 'Pay with crypto', 'blokbay-crypto-subscriptions' ),
			),
			'description'    => array(
				'title'   => __( 'Description', 'blokbay-crypto-subscriptions' ),
				'type'    => 'textarea',
				'default' => __( 'Pay in crypto (USDT, USDC, ETH, BTC or SOL). Renewals are paid with a link sent by email: nothing is charged automatically.', 'blokbay-crypto-subscriptions' ),
			),
			'keys'           => array(
				'title'       => __( 'Blokbay account', 'blokbay-crypto-subscriptions' ),
				'type'        => 'title',
				'description' => __( 'Leave the three keys empty to use the keys already saved in the Blokbay Crypto Payment Gateway plugin.', 'blokbay-crypto-subscriptions' ),
			),
			'secret_key'     => array(
				'title'       => __( 'Secret key', 'blokbay-crypto-subscriptions' ),
				'type'        => 'password',
				'description' => __( 'sk_live_... from Blokbay, Payments on your site.', 'blokbay-crypto-subscriptions' ),
			),
			'public_key'     => array(
				'title'       => __( 'Public key', 'blokbay-crypto-subscriptions' ),
				'type'        => 'text',
				'description' => __( 'pk_live_... (checked on every webhook).', 'blokbay-crypto-subscriptions' ),
			),
			'webhook_secret' => array(
				'title'       => __( 'Webhook signing secret', 'blokbay-crypto-subscriptions' ),
				'type'        => 'password',
				/* translators: 1: webhook address of this plugin, 2: webhook address of the Blokbay Crypto Payment Gateway plugin. */
				'description' => sprintf( __( 'whsec_... In Blokbay set the webhook URL to %1$s. If the Blokbay Crypto Payment Gateway plugin is active, keep its webhook URL (%2$s): renewal payments are read from it too.', 'blokbay-crypto-subscriptions' ), '<code>' . esc_html( self::webhook_url() ) . '</code>', '<code>' . esc_html( add_query_arg( 'wc-api', 'blokbay', home_url( '/' ) ) ) . '</code>' ),
			),
			'base_url'       => array(
				'title'       => __( 'API address', 'blokbay-crypto-subscriptions' ),
				'type'        => 'text',
				'default'     => Blokbay_Subs_API::DEFAULT_BASE,
				'description' => __( 'Leave as it is.', 'blokbay-crypto-subscriptions' ),
			),
			'renewals'       => array(
				'title'       => __( 'Renewals', 'blokbay-crypto-subscriptions' ),
				'type'        => 'title',
				'description' => __( 'At every renewal a renewal order is created and the customer receives the payment link by email. Unpaid subscriptions are suspended after the grace period and expire later.', 'blokbay-crypto-subscriptions' ),
			),
			'invoice_days'   => array(
				'title'       => __( 'Send the payment link', 'blokbay-crypto-subscriptions' ),
				'type'        => 'number',
				'default'     => '3',
				'description' => __( 'Days before the due date.', 'blokbay-crypto-subscriptions' ),
			),
			'reminder_days'  => array(
				'title'       => __( 'Reminders', 'blokbay-crypto-subscriptions' ),
				'type'        => 'text',
				'default'     => '0, 3',
				'description' => __( 'Days after the due date, separated by commas (0 = on the due date). Leave empty for no reminders.', 'blokbay-crypto-subscriptions' ),
			),
			'grace_days'     => array(
				'title'       => __( 'Grace period', 'blokbay-crypto-subscriptions' ),
				'type'        => 'number',
				'default'     => '7',
				'description' => __( 'Days after the due date during which an unpaid subscription stays active. Then it is suspended.', 'blokbay-crypto-subscriptions' ),
			),
			'expire_days'    => array(
				'title'       => __( 'Expiry', 'blokbay-crypto-subscriptions' ),
				'type'        => 'number',
				'default'     => '14',
				'description' => __( 'Days after the suspension: if the renewal is still unpaid, the subscription expires and the renewal order is cancelled.', 'blokbay-crypto-subscriptions' ),
			),
		);
	}

	/**
	 * Secret key: only the characters of a Blokbay key are kept.
	 *
	 * @param string $key   Field key.
	 * @param string $value Posted value.
	 * @return string
	 */
	public function validate_secret_key_field( $key, $value ) {
		return Blokbay_Subs_API::clean_key( is_scalar( $value ) ? wp_unslash( (string) $value ) : '' );
	}

	/**
	 * Public key: only the characters of a Blokbay key are kept.
	 *
	 * @param string $key   Field key.
	 * @param string $value Posted value.
	 * @return string
	 */
	public function validate_public_key_field( $key, $value ) {
		return Blokbay_Subs_API::clean_key( is_scalar( $value ) ? wp_unslash( (string) $value ) : '' );
	}

	/**
	 * Webhook signing secret: only the characters of a Blokbay key are kept.
	 *
	 * @param string $key   Field key.
	 * @param string $value Posted value.
	 * @return string
	 */
	public function validate_webhook_secret_field( $key, $value ) {
		return Blokbay_Subs_API::clean_key( is_scalar( $value ) ? wp_unslash( (string) $value ) : '' );
	}

	/**
	 * API address on https (http only for a local test server).
	 *
	 * @param string $key   Field key.
	 * @param string $value Posted value.
	 * @return string
	 */
	public function validate_base_url_field( $key, $value ) {
		return Blokbay_Subs_API::clean_base_url( is_scalar( $value ) ? wp_unslash( (string) $value ) : '' );
	}

	/**
	 * Days fields: whole numbers from 0 to 365.
	 *
	 * @param string $key   Field key.
	 * @param string $value Posted value.
	 * @return string
	 */
	public function validate_number_field( $key, $value ) {
		return (string) max( 0, min( 365, absint( is_scalar( $value ) ? $value : 0 ) ) );
	}

	/**
	 * Reminder days: digits and commas only.
	 *
	 * @param string $key   Field key.
	 * @param string $value Posted value.
	 * @return string
	 */
	public function validate_reminder_days_field( $key, $value ) {
		$days = Blokbay_Subs_Schedule::days_list( is_scalar( $value ) ? sanitize_text_field( wp_unslash( (string) $value ) ) : '', 366 );
		return implode( ', ', $days );
	}

	/**
	 * Webhook address of this plugin.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return add_query_arg( 'wc-api', self::ID, home_url( '/' ) );
	}

	/**
	 * Keys in use: the ones saved here or, when the secret key is empty, the ones of the Blokbay Crypto Payment Gateway plugin.
	 *
	 * @return array secret_key, public_key, webhook_secret, base_url.
	 */
	public function keys() {
		$own = array(
			'secret_key'     => (string) $this->get_option( 'secret_key' ),
			'public_key'     => (string) $this->get_option( 'public_key' ),
			'webhook_secret' => (string) $this->get_option( 'webhook_secret' ),
			'base_url'       => (string) $this->get_option( 'base_url', Blokbay_Subs_API::DEFAULT_BASE ),
		);
		if ( '' !== $own['secret_key'] ) {
			return $own;
		}
		$main = get_option( 'woocommerce_blokbay_settings', array() );
		if ( ! is_array( $main ) || empty( $main['secret_key'] ) ) {
			return $own;
		}
		return array(
			'secret_key'     => Blokbay_Subs_API::clean_key( $main['secret_key'] ),
			'public_key'     => Blokbay_Subs_API::clean_key( isset( $main['public_key'] ) ? $main['public_key'] : '' ),
			'webhook_secret' => Blokbay_Subs_API::clean_key( isset( $main['webhook_secret'] ) ? $main['webhook_secret'] : '' ),
			'base_url'       => isset( $main['base_url'] ) ? (string) $main['base_url'] : Blokbay_Subs_API::DEFAULT_BASE,
		);
	}

	/**
	 * Renewal settings for the calendar.
	 *
	 * @return array
	 */
	public function renewal_config() {
		return Blokbay_Subs_Schedule::config(
			array(
				'invoice_days'  => $this->get_option( 'invoice_days', 3 ),
				'reminder_days' => $this->get_option( 'reminder_days', '0, 3' ),
				'grace_days'    => $this->get_option( 'grace_days', 7 ),
				'expire_days'   => $this->get_option( 'expire_days', 14 ),
			)
		);
	}

	/**
	 * API client.
	 *
	 * @return Blokbay_Subs_API
	 */
	public function api() {
		$k = $this->keys();
		return new Blokbay_Subs_API( $k['secret_key'], Blokbay_Subs_API::clean_base_url( $k['base_url'] ) );
	}

	/**
	 * Shown at checkout only for carts with a subscription (this plugin's product type or WooCommerce Subscriptions) and on the page
	 * where an existing order is paid. Ordinary orders keep the store's other payment methods.
	 *
	 * @return bool
	 */
	public function is_available() {
		$k = $this->keys();
		if ( 'yes' !== $this->enabled || '' === $k['secret_key'] || ! Blokbay_Subs_API::supported( get_woocommerce_currency() ) || ! parent::is_available() ) {
			return false;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return true;
		}
		if ( function_exists( 'is_checkout_pay_page' ) && is_checkout_pay_page() ) {
			return true;
		}
		return Blokbay_Subs_Product_Type::cart_has_sub() || Blokbay_Subs_WCS::cart_has_subscription();
	}

	/**
	 * Settings page, with notices for a currency that Blokbay does not accept and for missing keys.
	 */
	public function admin_options() {
		$currency = get_woocommerce_currency();
		if ( ! Blokbay_Subs_API::supported( $currency ) ) {
			/* translators: 1: store currency, 2: list of accepted currencies. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'Blokbay accepts prices in %2$s. This store works in %1$s, so the crypto payment method stays hidden at checkout.', 'blokbay-crypto-subscriptions' ), $currency, implode( ', ', array_keys( Blokbay_Subs_API::CURRENCIES ) ) ) ) . '</p></div>';
		}
		$k   = $this->keys();
		$top = Blokbay_Subs_Connect::settings_top( $this->api() );
		echo $top; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped piece by piece in Blokbay_Subs_Connect (it contains form fields, which wp_kses_post would remove).
		if ( '' === $k['secret_key'] && false === strpos( $top, 'blokbay-connect-box' ) ) {
			echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Connect your Blokbay account: until a secret key is saved, the method stays hidden at checkout.', 'blokbay-crypto-subscriptions' ) . '</strong></p><p>' . esc_html__( 'Create a free account, add your wallet addresses in "Payments on your site", then paste the secret key, the public key and the webhook signing secret below. No documents are needed.', 'blokbay-crypto-subscriptions' ) . '</p><p><a class="button button-primary" href="' . esc_url( 'https://blokbay.com/dashboard/gateway' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Connect your Blokbay account', 'blokbay-crypto-subscriptions' ) . '</a></p></div>';
		} elseif ( '' === (string) $this->get_option( 'secret_key' ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Using the keys of the Blokbay Crypto Payment Gateway plugin.', 'blokbay-crypto-subscriptions' ) . '</p></div>';
		}
		parent::admin_options();
	}

	/**
	 * Checkout: creates the Blokbay payment of the order and sends the customer to the payment page.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return array( 'result' => 'failure' );
		}
		// Nothing to pay (for example a free trial of WooCommerce Subscriptions): the order is complete at once.
		if ( (float) $order->get_total() <= 0 ) {
			$order->payment_complete();
			if ( WC()->cart ) {
				WC()->cart->empty_cart();
			}
			return array(
				'result'   => 'success',
				'redirect' => $this->get_return_url( $order ),
			);
		}
		$url = $this->payment_url( $order );
		if ( '' === $url ) {
			wc_add_notice( __( 'The crypto payment could not be created. Please try again or choose another method.', 'blokbay-crypto-subscriptions' ), 'error' );
			return array( 'result' => 'failure' );
		}
		$order->update_status( 'pending', __( 'Waiting for the crypto payment (Blokbay).', 'blokbay-crypto-subscriptions' ) );
		return array(
			'result'   => 'success',
			'redirect' => $url,
		);
	}

	/**
	 * Address of the Blokbay payment page of an order: the same payment while it is open (safe retries), a new one when it expired.
	 * Used at checkout and by the "Pay now" link of renewals.
	 *
	 * @param WC_Order $order    Order.
	 * @param string   $back_url Address of the "cancel and return" link (default: the cancel address of the order).
	 * @return string Empty string on error.
	 */
	public function payment_url( $order, $back_url = '' ) {
		$currency = strtoupper( $order->get_currency() );
		if ( ! Blokbay_Subs_API::supported( $currency ) ) {
			return '';
		}
		$fields = array(
			'amount'         => Blokbay_Subs_API::amount( $order->get_total(), $currency ),
			'currency'       => $currency,
			'reference'      => (string) $order->get_order_number(),
			/* translators: %s: order number. */
			'description'    => sprintf( __( 'Order %s', 'blokbay-crypto-subscriptions' ), $order->get_order_number() ),
			'customer_email' => sanitize_email( (string) $order->get_billing_email() ),
			'url_success'    => $this->get_return_url( $order ),
			'url_cancel'     => $back_url ? $back_url : $order->get_cancel_order_url_raw(),
		);
		$key = 'wcsub-' . $order->get_id() . '-' . $order->get_order_key() . '-' . $fields['amount'] . ( 'USD' === $currency ? '' : '-' . $currency );
		$api = $this->api();
		$res = $api->create_payment( $fields, $key );
		$p   = Blokbay_Subs_API::clean_payment( $res );
		if ( ( ! empty( $p['id'] ) && ! Blokbay_Subs_API::matches( $p, $fields ) ) || ( isset( $p['status'] ) && 'expired' === $p['status'] ) ) {
			$res = $api->create_payment( $fields, $key . '-' . time() );
			$p   = Blokbay_Subs_API::clean_payment( $res );
		}
		$url = Blokbay_Subs_API::payment_page_url( isset( $p['url'] ) ? $p['url'] : '', $this->keys()['base_url'] );
		if ( empty( $p['id'] ) || '' === $url || ! Blokbay_Subs_API::matches( $p, $fields ) ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				$error = isset( $res['error'] ) && is_scalar( $res['error'] ) ? sanitize_text_field( (string) $res['error'] ) : 'error';
				wc_get_logger()->warning( 'Blokbay subscriptions: ' . $error, array( 'source' => 'blokbay-subscriptions' ) );
			}
			return '';
		}
		if ( $order->get_payment_method() !== $this->id ) {
			$order->set_payment_method( $this->id );
			$order->set_payment_method_title( $this->get_title() );
		}
		$order->update_meta_data( self::META_ID, $p['id'] );
		$order->save();
		return $url;
	}

	/**
	 * Checks and applies a webhook event.
	 *
	 * @param string   $raw    Raw body.
	 * @param string   $header Blokbay-Signature header.
	 * @param bool     $shared True on the webhook address of the Blokbay Crypto Payment Gateway plugin: events of other orders are
	 *                         left to that plugin.
	 * @param int|null $now    Current time (tests).
	 * @return array{0: int, 1: string}|null HTTP code and message, or null when the event is not for this plugin.
	 */
	public function handle_webhook( $raw, $header, $shared = false, $now = null ) {
		$k = $this->keys();
		if ( ! Blokbay_Subs_API::verify_signature( $raw, $header, $k['webhook_secret'], $now ) ) {
			return $shared ? null : array( 400, 'bad signature' );
		}
		$ev = Blokbay_Subs_API::decode_event( $raw );
		if ( ! $ev ) {
			return $shared ? null : array( 400, 'bad payload' );
		}
		if ( '' !== $k['public_key'] && ! hash_equals( $k['public_key'], $ev['account'] ) ) {
			return $shared ? null : array( 400, 'other account' );
		}
		Blokbay_Subs_Connect::webhook_seen();
		if ( 'ping' === $ev['type'] ) {
			return $shared ? null : array( 200, 'pong' );
		}
		$p = $ev['payment'];
		if ( empty( $p['id'] ) ) {
			return $shared ? null : array( 400, 'no payment' );
		}
		$order = $this->find_order( $p['id'] );
		// An older payment of the same order (expired, then paid late): found by the order number, only a "paid" counts.
		if ( ! $order && ! empty( $p['reference'] ) && isset( $p['status'] ) && 'paid' === $p['status'] ) {
			$order = $this->order_by_number( $p['reference'] );
		}
		if ( ! $order ) {
			return $shared ? null : array( 200, 'unknown payment' );
		}
		return $this->apply_payment( $order, $p );
	}

	/**
	 * Order of this payment method with that order number (the number is the order id unless a plugin changes it).
	 *
	 * @param string $number Order number.
	 * @return WC_Order|null
	 */
	private function order_by_number( $number ) {
		if ( ! ctype_digit( (string) $number ) ) {
			return null;
		}
		$o = wc_get_order( (int) $number );
		return ( $o && $o->get_payment_method() === $this->id && (string) $o->get_order_number() === (string) $number && '' !== (string) $o->get_meta( self::META_ID ) ) ? $o : null;
	}

	/**
	 * Same rules for the webhook, the thank-you page and the hourly check.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $p     Blokbay payment.
	 * @return array{0: int, 1: string}
	 */
	public function apply_payment( $order, array $p ) {
		$p      = Blokbay_Subs_API::clean_payment( $p );
		$status = isset( $p['status'] ) ? $p['status'] : '';
		if ( 'paid' === $status ) {
			$currency = strtoupper( $order->get_currency() );
			if ( Blokbay_Subs_API::amount( $order->get_total(), $currency ) !== ( isset( $p['amount'] ) ? (string) $p['amount'] : '' ) || $currency !== ( isset( $p['currency'] ) ? $p['currency'] : '' ) ) {
				$order->add_order_note( __( 'Blokbay: amount does not match the order, check it in the Blokbay dashboard.', 'blokbay-crypto-subscriptions' ) );
				return array( 200, 'amount mismatch' );
			}
			if ( $order->is_paid() ) {
				return array( 200, 'already paid' );
			}
			$tx = isset( $p['tx'] ) ? (string) $p['tx'] : '';
			/* translators: 1: coin (USDT, USDC, ETH, BTC, SOL), 2: network, 3: transaction hash. */
			$order->add_order_note( sprintf( __( 'Blokbay: paid in %1$s on %2$s. Transaction %3$s', 'blokbay-crypto-subscriptions' ), isset( $p['coin'] ) ? $p['coin'] : '', isset( $p['network'] ) ? $p['network'] : '', $tx ) );
			$order->payment_complete( $tx );
			return array( 200, 'paid' );
		}
		// A renewal stays payable after the expiry of one payment page: the "Pay now" link creates a new one.
		if ( 'expired' === $status && $order->has_status( 'pending' ) && ! Blokbay_Subs_Renewals::is_renewal( $order ) ) {
			$order->update_status( 'cancelled', __( 'Blokbay: the crypto payment was not made in time.', 'blokbay-crypto-subscriptions' ) );
			return array( 200, 'expired' );
		}
		return array( 200, 'ok' );
	}

	/**
	 * Order that holds this Blokbay payment id (HPOS: meta query; posts storage: direct meta lookup), re-checked on the order.
	 *
	 * @param string $payment_id Blokbay payment id.
	 * @return WC_Order|null
	 */
	public function find_order( $payment_id ) {
		$payment_id = (string) $payment_id;
		if ( ! Blokbay_Subs_API::valid_payment_id( $payment_id ) ) {
			return null;
		}
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		if ( $hpos ) {
			$orders = wc_get_orders(
				array(
					'limit'      => 1,
					'type'       => 'shop_order',
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only on a signed webhook.
						array(
							'key'   => self::META_ID,
							'value' => $payment_id,
						),
					),
				)
			);
		} else {
			$ids    = get_posts(
				array(
					'post_type'      => 'shop_order',
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_key'       => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only on a signed webhook.
					'meta_value'     => $payment_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- only on a signed webhook.
				)
			);
			$orders = $ids ? array( wc_get_order( $ids[0] ) ) : array();
		}
		foreach ( $orders as $o ) {
			if ( $o && (string) $o->get_meta( self::META_ID ) === $payment_id ) {
				return $o;
			}
		}
		return null;
	}

	/**
	 * Asks the API for the status of the order's payment (thank-you page and hourly check, when the webhook is late).
	 *
	 * @param WC_Order $order Order.
	 */
	public function check_order( $order ) {
		if ( ! $order || $order->is_paid() ) {
			return;
		}
		$id = (string) $order->get_meta( self::META_ID );
		if ( ! Blokbay_Subs_API::valid_payment_id( $id ) ) {
			return;
		}
		$p = Blokbay_Subs_API::clean_payment( $this->api()->get_payment( $id ) );
		if ( isset( $p['id'] ) && $p['id'] === $id ) {
			$this->apply_payment( $order, $p );
		}
	}

	/**
	 * Thank-you page: checks the payment if the webhook has not arrived yet.
	 *
	 * @param int $order_id Order id.
	 */
	public function thankyou_check( $order_id ) {
		$this->check_order( wc_get_order( $order_id ) );
	}

	/**
	 * The gateway object registered in WooCommerce.
	 *
	 * @return Blokbay_Subs_Gateway|null
	 */
	public static function instance() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return null;
		}
		$all = WC()->payment_gateways()->payment_gateways();
		return isset( $all[ self::ID ] ) && $all[ self::ID ] instanceof self ? $all[ self::ID ] : null;
	}
}
