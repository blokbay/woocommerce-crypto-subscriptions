<?php
/**
 * Renewal cycle: creates the subscriptions when the first order is paid, creates renewal orders, emails the payment link,
 * sends reminders, suspends and expires unpaid subscriptions, renews them when the payment arrives.
 *
 * @package Blokbay_Subs
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renewals.
 */
class Blokbay_Subs_Renewals {
	const CRON      = 'blokbay_subs_cron';
	const LOCK      = 'blokbay_subs_cron_lock';
	const PAY_API   = 'blokbay_subs_pay';
	const META_SUB  = '_blokbay_subs_renewal_of';
	const META_DUE  = '_blokbay_subs_due';
	const META_DONE = '_blokbay_subs_applied';
	const META_ITEM = '_blokbay_subs_id';

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'run' ) );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'order_paid' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'order_paid' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'order_paid' ) );
		add_action( 'woocommerce_api_' . self::PAY_API, array( __CLASS__, 'pay_link' ) );
		add_filter( 'woocommerce_checkout_registration_required', array( __CLASS__, 'registration_required' ) );
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'only_crypto_for_subs' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	/**
	 * A subscription needs a customer account (for the "Crypto subscriptions" page and the renewal emails).
	 *
	 * @param bool $required Registration required.
	 * @return bool
	 */
	public static function registration_required( $required ) {
		return Blokbay_Subs_Product_Type::cart_has_sub() ? true : $required;
	}

	/**
	 * Carts with a crypto subscription can only be paid with this method, because every renewal is paid on Blokbay.
	 *
	 * @param array $gateways Available gateways.
	 * @return array
	 */
	public static function only_crypto_for_subs( $gateways ) {
		if ( is_array( $gateways ) && isset( $gateways[ Blokbay_Subs_Gateway::ID ] ) && Blokbay_Subs_Product_Type::cart_has_sub() ) {
			return array( Blokbay_Subs_Gateway::ID => $gateways[ Blokbay_Subs_Gateway::ID ] );
		}
		return $gateways;
	}

	/**
	 * True for a renewal order created by this plugin.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_renewal( $order ) {
		return $order && (int) $order->get_meta( self::META_SUB ) > 0;
	}

	/**
	 * Paid order (payment received, or marked paid by the store): a renewal renews its subscription, a first order creates them.
	 * Runs once per order.
	 *
	 * @param int $order_id Order id.
	 */
	public static function order_paid( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->is_paid() || $order->get_meta( self::META_DONE ) ) {
			return;
		}
		$order->update_meta_data( self::META_DONE, time() );
		$order->save();
		$sub_id = (int) $order->get_meta( self::META_SUB );
		if ( $sub_id ) {
			self::renewal_paid( $sub_id, $order );
			return;
		}
		self::create_from_order( $order );
	}

	/**
	 * Creates one subscription for each crypto subscription line of a paid order.
	 *
	 * @param WC_Order $order Paid order.
	 * @return int[] New subscription ids.
	 */
	public static function create_from_order( $order ) {
		$ids  = array();
		$paid = $order->get_date_paid() ? $order->get_date_paid()->getTimestamp() : time();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product || $item->get_meta( self::META_ITEM ) ) {
				continue;
			}
			$product = $item->get_product();
			if ( ! Blokbay_Subs_Product_Type::is_sub( $product ) ) {
				continue;
			}
			$period = $product->get_subs_period();
			$start  = Blokbay_Subs_Schedule::start( $paid, $period );
			$data   = array(
				'status'   => 'active',
				'user'     => $order->get_customer_id(),
				'email'    => $order->get_billing_email(),
				'product'  => $product->get_id(),
				'name'     => $item->get_name(),
				'qty'      => max( 1, (int) $item->get_quantity() ),
				'amount'   => wc_format_decimal( $item->get_subtotal(), wc_get_price_decimals() ),
				'currency' => $order->get_currency(),
				'period'   => $period,
				'length'   => $product->get_subs_length(),
				'parent'   => $order->get_id(),
				'started'  => $paid,
			) + $start;
			$id     = Blokbay_Subs_Store::create( $data );
			if ( ! $id ) {
				continue;
			}
			$item->update_meta_data( self::META_ITEM, $id );
			$item->save();
			/* translators: 1: subscription number, 2: date of the next payment. */
			$order->add_order_note( sprintf( __( 'Crypto subscription #%1$d started. Next payment: %2$s.', 'blokbay-crypto-subscriptions' ), $id, Blokbay_Subs_Store::date_text( $start['next'] ) ) );
			$ids[] = $id;
		}
		return $ids;
	}

	/**
	 * A renewal order was paid: the subscription is renewed for one more period.
	 *
	 * @param int      $sub_id Subscription id.
	 * @param WC_Order $order  Renewal order.
	 */
	public static function renewal_paid( $sub_id, $order ) {
		$sub = Blokbay_Subs_Store::get( $sub_id );
		if ( ! $sub || ! in_array( $sub['status'], array( 'active', 'suspended', 'expired' ), true ) ) {
			return;
		}
		$paid = $order->get_date_paid() ? $order->get_date_paid()->getTimestamp() : time();
		if ( 'expired' === $sub['status'] ) {
			$sub['status'] = 'suspended'; // Paid late after the expiry: a new period from the payment.
		}
		$dates = Blokbay_Subs_Schedule::after_payment( $sub, $paid );
		Blokbay_Subs_Store::update(
			$sub_id,
			$dates + array(
				'status'    => 'active',
				'renewal'   => 0,
				'reminders' => array(),
				'suspended' => 0,
			)
		);
		/* translators: 1: subscription number, 2: date of the next payment. */
		$order->add_order_note( sprintf( __( 'Crypto subscription #%1$d renewed. Next payment: %2$s.', 'blokbay-crypto-subscriptions' ), $sub_id, Blokbay_Subs_Store::date_text( $dates['next'] ) ) );
	}

	/**
	 * Hourly check of all live subscriptions (and of the open payments, in case a webhook was missed).
	 *
	 * @param int|null $now Current time (tests).
	 */
	public static function run( $now = null ) {
		$gw = Blokbay_Subs_Gateway::instance();
		if ( ! $gw || get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 10 * MINUTE_IN_SECONDS );
		$now    = null === $now ? time() : (int) $now;
		$cfg    = $gw->renewal_config();
		$checks = 0;
		foreach ( Blokbay_Subs_Store::live_ids() as $id ) {
			$sub = Blokbay_Subs_Store::get( $id );
			if ( ! $sub ) {
				continue;
			}
			// A renewal paid without webhook: asked to the API (at most 20 per run).
			if ( $sub['renewal'] && $checks < 20 ) {
				$order = wc_get_order( $sub['renewal'] );
				if ( $order && ! $order->is_paid() && '' !== (string) $order->get_meta( Blokbay_Subs_Gateway::META_ID ) ) {
					++$checks;
					$gw->check_order( $order );
					$sub = Blokbay_Subs_Store::get( $id );
				}
			}
			self::apply( $sub, Blokbay_Subs_Schedule::decide( $sub, $now, $cfg ), $now, $cfg );
		}
		Blokbay_Subs_WCS::remind( $now, $cfg );
		delete_transient( self::LOCK );
	}

	/**
	 * Applies one decision of the calendar.
	 *
	 * @param array $sub      Subscription.
	 * @param array $decision Decision (Blokbay_Subs_Schedule::decide()).
	 * @param int   $now      Current time.
	 * @param array $cfg      Renewal settings.
	 */
	public static function apply( array $sub, array $decision, $now, array $cfg ) {
		$id = $sub['id'];
		switch ( $decision['action'] ) {
			case 'invoice':
				$order = self::create_renewal_order( $sub );
				if ( $order ) {
					self::email( 'invoice', $sub, $order, $cfg );
				}
				break;
			case 'remind':
				Blokbay_Subs_Store::update( $id, array( 'reminders' => array_merge( $sub['reminders'], $decision['mark'] ) ) );
				$order = wc_get_order( $sub['renewal'] );
				if ( $order && $order->needs_payment() ) {
					self::email( 'reminder', $sub, $order, $cfg );
					$order->add_order_note( __( 'Payment reminder sent to the customer.', 'blokbay-crypto-subscriptions' ) );
				}
				break;
			case 'suspend':
				Blokbay_Subs_Store::update(
					$id,
					array(
						'status'    => 'suspended',
						'suspended' => $now,
					)
				);
				$sub['status']    = 'suspended';
				$sub['suspended'] = $now;
				$order            = wc_get_order( $sub['renewal'] );
				self::email( 'suspended', $sub, $order && $order->needs_payment() ? $order : null, $cfg );
				break;
			case 'expire':
				self::close( $sub, 'expired', __( 'Blokbay: renewal not paid, the crypto subscription has expired.', 'blokbay-crypto-subscriptions' ), $now );
				self::email( 'expired', $sub, null, $cfg );
				break;
			case 'end':
				self::close( $sub, 'ended', '', $now );
				break;
			case 'cancel':
				self::close( $sub, 'cancelled', '', $now );
				break;
		}
	}

	/**
	 * Final status, with the open renewal order cancelled.
	 *
	 * @param array  $sub    Subscription.
	 * @param string $status cancelled, expired or ended.
	 * @param string $note   Note on the cancelled renewal order.
	 * @param int    $now    Current time.
	 */
	public static function close( array $sub, $status, $note, $now ) {
		if ( $sub['renewal'] ) {
			$order = wc_get_order( $sub['renewal'] );
			if ( $order && $order->needs_payment() ) {
				$order->update_status( 'cancelled', $note ? $note : __( 'Crypto subscription cancelled: renewal no longer due.', 'blokbay-crypto-subscriptions' ) );
			}
		}
		Blokbay_Subs_Store::update(
			$sub['id'],
			array(
				'status'  => $status,
				'renewal' => 0,
				'ended'   => $now,
			)
		);
	}

	/**
	 * Creates the renewal order of the next period (same product, quantity and price as at sign-up, taxes computed again).
	 *
	 * @param array $sub Subscription.
	 * @return WC_Order|null
	 */
	public static function create_renewal_order( array $sub ) {
		if ( $sub['renewal'] ) {
			$open = wc_get_order( $sub['renewal'] );
			if ( $open && $open->needs_payment() ) {
				return $open;
			}
		}
		$parent = wc_get_order( $sub['parent'] );
		$order  = wc_create_order(
			array(
				'customer_id' => $sub['user'],
				'created_via' => 'blokbay_subs_renewal',
			)
		);
		if ( is_wp_error( $order ) || ! $order ) {
			return null;
		}
		if ( $parent ) {
			$order->set_address( $parent->get_address( 'billing' ), 'billing' );
			$order->set_address( $parent->get_address( 'shipping' ), 'shipping' );
		}
		if ( '' !== $sub['email'] ) {
			$order->set_billing_email( $sub['email'] );
		}
		$order->set_currency( $sub['currency'] );
		$product = wc_get_product( $sub['product'] );
		$amount  = (float) $sub['amount'];
		$args    = array(
			'subtotal' => $amount,
			'total'    => $amount,
		);
		if ( $product ) {
			$order->add_product( $product, $sub['qty'], $args );
		} else {
			$item = new WC_Order_Item_Product();
			$item->set_props( $args + array( 'name' => $sub['name'], 'quantity' => $sub['qty'] ) );
			$order->add_item( $item );
		}
		$order->set_payment_method( Blokbay_Subs_Gateway::ID );
		$gw = Blokbay_Subs_Gateway::instance();
		if ( $gw ) {
			$order->set_payment_method_title( $gw->get_title() );
		}
		$order->update_meta_data( self::META_SUB, $sub['id'] );
		$order->update_meta_data( self::META_DUE, $sub['next'] );
		$order->calculate_totals( true );
		$order->set_status( 'pending' );
		$order->save();
		// Renewals do not take items out of stock again.
		if ( method_exists( $order->get_data_store(), 'set_stock_reduced' ) ) {
			$order->get_data_store()->set_stock_reduced( $order->get_id(), true );
		}
		/* translators: %d: subscription number. */
		$order->add_order_note( sprintf( __( 'Renewal order of crypto subscription #%d. Payment link sent to the customer.', 'blokbay-crypto-subscriptions' ), $sub['id'] ) );
		Blokbay_Subs_Store::update(
			$sub['id'],
			array(
				'renewal'   => $order->get_id(),
				'reminders' => array(),
			)
		);
		return $order;
	}

	/**
	 * Stable "Pay now" address of an order (it does not expire: each visit leads to an open Blokbay payment page).
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function pay_url( $order ) {
		return add_query_arg(
			array(
				'wc-api' => self::PAY_API,
				'order'  => $order->get_id(),
				'key'    => $order->get_order_key(),
			),
			home_url( '/' )
		);
	}

	/**
	 * "Pay now" link of the emails and of the account page: checks the order key, then sends the customer to the Blokbay payment
	 * page of the order (authenticated by the secret order key, like the order pages of WooCommerce, so no nonce here).
	 */
	public static function pay_link() {
		$id  = isset( $_GET['order'] ) ? absint( wp_unslash( $_GET['order'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- authenticated by the order key.
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- authenticated by the order key.
		$order = $id ? wc_get_order( $id ) : null;
		$back  = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( Blokbay_Subs_Account::ENDPOINT ) : home_url( '/' );
		if ( ! $order || '' === $key || ! hash_equals( (string) $order->get_order_key(), $key ) ) {
			wp_die( esc_html__( 'This payment link is not valid.', 'blokbay-crypto-subscriptions' ), '', array( 'response' => 404 ) );
		}
		if ( ! $order->needs_payment() ) {
			wp_safe_redirect( $order->is_paid() ? $order->get_checkout_order_received_url() : $back );
			exit;
		}
		$gw  = Blokbay_Subs_Gateway::instance();
		$url = $gw ? $gw->payment_url( $order, $back ) : '';
		if ( '' === $url ) {
			wp_die( esc_html__( 'The crypto payment could not be created. Please try again in a few minutes.', 'blokbay-crypto-subscriptions' ), '', array( 'response' => 503 ) );
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Customer cancels (or the store cancels from the list).
	 *
	 * @param int      $sub_id Subscription id.
	 * @param int|null $now    Current time (tests).
	 * @return string New status, or an empty string when nothing changed.
	 */
	public static function cancel( $sub_id, $now = null ) {
		$sub = Blokbay_Subs_Store::get( $sub_id );
		$now = null === $now ? time() : (int) $now;
		if ( ! $sub ) {
			return '';
		}
		$status = Blokbay_Subs_Schedule::status_after_cancel( $sub, $now );
		if ( 'cancelled' === $status ) {
			self::close( $sub, 'cancelled', '', $now );
		} elseif ( 'pending-cancel' === $status ) {
			if ( $sub['renewal'] ) {
				$order = wc_get_order( $sub['renewal'] );
				if ( $order && $order->needs_payment() ) {
					$order->update_status( 'cancelled', __( 'Crypto subscription cancelled: renewal no longer due.', 'blokbay-crypto-subscriptions' ) );
				}
			}
			Blokbay_Subs_Store::update(
				$sub_id,
				array(
					'status'  => 'pending-cancel',
					'renewal' => 0,
				)
			);
		}
		return $status;
	}

	/**
	 * Sends one of the customer emails, in the customer's language when it is set.
	 *
	 * @param string        $type  invoice, reminder, suspended or expired.
	 * @param array         $sub   Subscription.
	 * @param WC_Order|null $order Renewal order to pay, if any.
	 * @param array         $cfg   Renewal settings.
	 * @return bool
	 */
	public static function email( $type, array $sub, $order, array $cfg ) {
		$to = $order ? $order->get_billing_email() : $sub['email'];
		if ( ! is_email( $to ) || ! function_exists( 'WC' ) ) {
			return false;
		}
		$switched = $sub['user'] && function_exists( 'switch_to_user_locale' ) ? switch_to_user_locale( $sub['user'] ) : false;
		$name     = $sub['name'];
		$amount   = $order ? wp_strip_all_tags( html_entity_decode( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ), ENT_QUOTES, 'UTF-8' ) ) : '';
		$due      = Blokbay_Subs_Store::date_text( $sub['next'] );
		switch ( $type ) {
			case 'invoice':
				/* translators: %s: product name. */
				$subject = sprintf( __( 'Renewal of your subscription: %s', 'blokbay-crypto-subscriptions' ), $name );
				$heading = __( 'Your subscription renews soon', 'blokbay-crypto-subscriptions' );
				/* translators: 1: product name, 2: due date, 3: amount. */
				$text = sprintf( __( 'Your subscription to %1$s renews on %2$s. Amount: %3$s. Pay with the button below in USDT, USDC or another coin, from your wallet or an exchange. Nothing is charged automatically.', 'blokbay-crypto-subscriptions' ), $name, $due, $amount );
				break;
			case 'reminder':
				/* translators: %s: product name. */
				$subject = sprintf( __( 'Reminder: renewal of %s to pay', 'blokbay-crypto-subscriptions' ), $name );
				$heading = __( 'Your renewal is waiting for payment', 'blokbay-crypto-subscriptions' );
				/* translators: 1: product name, 2: due date, 3: amount, 4: last day before the suspension. */
				$text = sprintf( __( 'The renewal of %1$s was due on %2$s and has not been paid yet. Amount: %3$s. Pay by %4$s to keep your subscription active.', 'blokbay-crypto-subscriptions' ), $name, $due, $amount, Blokbay_Subs_Store::date_text( Blokbay_Subs_Schedule::pay_by( $sub, $cfg ) ) );
				break;
			case 'suspended':
				/* translators: %s: product name. */
				$subject = sprintf( __( 'Your subscription is suspended: %s', 'blokbay-crypto-subscriptions' ), $name );
				$heading = __( 'Subscription suspended', 'blokbay-crypto-subscriptions' );
				/* translators: 1: product name, 2: expiry date. */
				$text = sprintf( __( 'We have not received the renewal payment, so your subscription to %1$s is suspended. Pay now to reactivate it at once. Without payment it expires on %2$s.', 'blokbay-crypto-subscriptions' ), $name, Blokbay_Subs_Store::date_text( Blokbay_Subs_Schedule::expires_at( $sub, $cfg ) ) );
				break;
			default:
				/* translators: %s: product name. */
				$subject = sprintf( __( 'Your subscription has expired: %s', 'blokbay-crypto-subscriptions' ), $name );
				$heading = __( 'Subscription expired', 'blokbay-crypto-subscriptions' );
				/* translators: %s: product name. */
				$text = sprintf( __( 'Your subscription to %s has expired because the renewal was not paid. You can subscribe again from the store at any time.', 'blokbay-crypto-subscriptions' ), $name );
		}
		$body = '<p>' . esc_html( $text ) . '</p>';
		if ( $order ) {
			$body .= '<p><a class="button" style="display:inline-block;padding:12px 24px;background:#111;color:#fff;text-decoration:none;border-radius:4px" href="' . esc_url( self::pay_url( $order ) ) . '">' . esc_html__( 'Pay now', 'blokbay-crypto-subscriptions' ) . '</a></p>';
		}
		$account = wc_get_account_endpoint_url( Blokbay_Subs_Account::ENDPOINT );
		$body   .= '<p>' . esc_html__( 'You can see and cancel your subscriptions in your account:', 'blokbay-crypto-subscriptions' ) . ' <a href="' . esc_url( $account ) . '">' . esc_html( $account ) . '</a></p>';
		$mailer  = WC()->mailer();
		$sent    = $mailer->send( $to, $subject, $mailer->wrap_message( $heading, $body ) );
		if ( $switched ) {
			restore_previous_locale();
		}
		return (bool) $sent;
	}
}
