<?php
/**
 * Optional bridge with WooCommerce Subscriptions: when it is active, the payment method can pay its subscriptions. At each renewal
 * WooCommerce Subscriptions creates the renewal order; this plugin emails the Blokbay payment link (and the reminders) and the
 * payment of the order renews the subscription as usual. Statuses (on hold, active, cancelled) stay managed by WooCommerce Subscriptions.
 *
 * @package Blokbay_Subs
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce Subscriptions bridge.
 */
class Blokbay_Subs_WCS {
	const META_SENT = '_blokbay_subs_wcs_sent';
	const META_REM  = '_blokbay_subs_wcs_reminders';

	/**
	 * Features declared to WooCommerce Subscriptions.
	 */
	const SUPPORTS = array(
		'subscriptions',
		'subscription_cancellation',
		'subscription_suspension',
		'subscription_reactivation',
		'subscription_amount_changes',
		'subscription_date_changes',
		'subscription_payment_method_change_admin',
		'multiple_subscriptions',
	);

	/**
	 * True when WooCommerce Subscriptions is active.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'WC_Subscriptions' ) && function_exists( 'wcs_order_contains_renewal' );
	}

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		add_action( 'woocommerce_scheduled_subscription_payment_' . Blokbay_Subs_Gateway::ID, array( __CLASS__, 'scheduled_payment' ), 10, 2 );
	}

	/**
	 * True when the cart holds a WooCommerce Subscriptions product (or a renewal or resubscribe of one).
	 *
	 * @return bool
	 */
	public static function cart_has_subscription() {
		if ( ! self::active() ) {
			return false;
		}
		if ( class_exists( 'WC_Subscriptions_Cart' ) && WC_Subscriptions_Cart::cart_contains_subscription() ) {
			return true;
		}
		return function_exists( 'wcs_cart_contains_renewal' ) && wcs_cart_contains_renewal();
	}

	/**
	 * Renewal due: WooCommerce Subscriptions has created the renewal order, the customer receives the payment link.
	 *
	 * @param float    $amount        Amount to pay.
	 * @param WC_Order $renewal_order Renewal order.
	 */
	public static function scheduled_payment( $amount, $renewal_order ) {
		if ( ! $renewal_order instanceof WC_Order || ! $renewal_order->needs_payment() || $renewal_order->get_meta( self::META_SENT ) ) {
			return;
		}
		$gw = Blokbay_Subs_Gateway::instance();
		if ( ! $gw ) {
			return;
		}
		$renewal_order->update_meta_data( self::META_SENT, time() );
		$renewal_order->save();
		if ( self::send( $renewal_order, 'invoice', $gw->renewal_config() ) ) {
			$renewal_order->add_order_note( __( 'Blokbay: payment link sent to the customer.', 'blokbay-crypto-subscriptions' ) );
		}
	}

	/**
	 * Reminders for renewal orders of WooCommerce Subscriptions still unpaid (hourly, with the same reminder days).
	 *
	 * @param int   $now Current time.
	 * @param array $cfg Renewal settings.
	 */
	public static function remind( $now, array $cfg ) {
		if ( ! self::active() || ! $cfg['reminder_days'] ) {
			return;
		}
		$orders = wc_get_orders(
			array(
				'limit'          => 50,
				'status'         => array( 'pending', 'failed' ),
				'payment_method' => Blokbay_Subs_Gateway::ID,
				'meta_key'       => self::META_SENT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- hourly cron, one key.
				'meta_compare'   => 'EXISTS',
			)
		);
		foreach ( $orders as $order ) {
			$sent_at = (int) $order->get_meta( self::META_SENT );
			if ( ! $sent_at || ! $order->needs_payment() ) {
				continue;
			}
			$done = array_filter( array_map( 'intval', explode( ',', (string) $order->get_meta( self::META_REM ) ) ), 'is_int' );
			$due  = array();
			foreach ( $cfg['reminder_days'] as $d ) {
				if ( $d > 0 && $now >= $sent_at + $d * Blokbay_Subs_Schedule::DAY && ! in_array( $d, $done, true ) ) {
					$due[] = $d;
				}
			}
			if ( ! $due ) {
				continue;
			}
			$order->update_meta_data( self::META_REM, implode( ',', array_merge( $done, $due ) ) );
			$order->save();
			if ( self::send( $order, 'reminder', $cfg ) ) {
				$order->add_order_note( __( 'Payment reminder sent to the customer.', 'blokbay-crypto-subscriptions' ) );
			}
		}
	}

	/**
	 * Email for a WooCommerce Subscriptions renewal order, with the same texts as the plugin's own subscriptions.
	 *
	 * @param WC_Order $order Renewal order.
	 * @param string   $type  invoice or reminder.
	 * @param array    $cfg   Renewal settings.
	 * @return bool
	 */
	private static function send( $order, $type, array $cfg ) {
		$names = array();
		foreach ( $order->get_items() as $item ) {
			$names[] = $item->get_name();
		}
		$due = (int) $order->get_meta( self::META_SENT );
		$sub = array(
			'id'        => 0,
			'user'      => $order->get_customer_id(),
			'email'     => $order->get_billing_email(),
			'name'      => implode( ', ', $names ),
			'next'      => $due ? $due : time(),
			'suspended' => 0,
		);
		return Blokbay_Subs_Renewals::email( $type, $sub, $order, $cfg );
	}
}
