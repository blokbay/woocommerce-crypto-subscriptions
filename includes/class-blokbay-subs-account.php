<?php
/**
 * "Crypto subscriptions" page in the customer's account: status, next payment, "Pay now" and "Cancel".
 *
 * @package Blokbay_Subs
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * My Account page.
 */
class Blokbay_Subs_Account {
	const ENDPOINT = 'crypto-subscriptions';

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( __CLASS__, 'title' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'content' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_post' ) );
	}

	/**
	 * Adds the endpoint to the WooCommerce query vars (WooCommerce registers the rewrite rule).
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	/**
	 * Adds the page to the account menu, before "Log out".
	 *
	 * @param array $items Menu items.
	 * @return array
	 */
	public static function menu( $items ) {
		$out = array();
		foreach ( $items as $k => $v ) {
			if ( 'customer-logout' === $k ) {
				$out[ self::ENDPOINT ] = __( 'Crypto subscriptions', 'blokbay-crypto-subscriptions' );
			}
			$out[ $k ] = $v;
		}
		if ( ! isset( $out[ self::ENDPOINT ] ) ) {
			$out[ self::ENDPOINT ] = __( 'Crypto subscriptions', 'blokbay-crypto-subscriptions' );
		}
		return $out;
	}

	/**
	 * Page title.
	 *
	 * @return string
	 */
	public static function title() {
		return __( 'Crypto subscriptions', 'blokbay-crypto-subscriptions' );
	}

	/**
	 * List of the customer's subscriptions.
	 */
	public static function content() {
		$subs = Blokbay_Subs_Store::for_user( get_current_user_id() );
		if ( ! $subs ) {
			echo '<p class="woocommerce-info">' . esc_html__( 'You have no crypto subscriptions yet.', 'blokbay-crypto-subscriptions' ) . '</p>';
			return;
		}
		echo '<table class="shop_table shop_table_responsive my_account_orders blokbay-subs-table"><thead><tr>';
		foreach ( array( __( 'Subscription', 'blokbay-crypto-subscriptions' ), __( 'Status', 'blokbay-crypto-subscriptions' ), __( 'Amount', 'blokbay-crypto-subscriptions' ), __( 'Next payment', 'blokbay-crypto-subscriptions' ), __( 'Actions', 'blokbay-crypto-subscriptions' ) ) as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $subs as $sub ) {
			$order = $sub['renewal'] ? wc_get_order( $sub['renewal'] ) : null;
			$open  = $order && $order->needs_payment();
			echo '<tr>';
			echo '<td data-title="' . esc_attr__( 'Subscription', 'blokbay-crypto-subscriptions' ) . '">#' . esc_html( (string) $sub['id'] ) . ' ' . esc_html( $sub['name'] );
			if ( $sub['length'] ) {
				/* translators: 1: payments made, 2: total number of payments. */
				echo '<br /><small>' . esc_html( sprintf( __( 'Payments: %1$d of %2$d', 'blokbay-crypto-subscriptions' ), $sub['payments'], $sub['length'] ) ) . '</small>';
			}
			echo '</td>';
			echo '<td data-title="' . esc_attr__( 'Status', 'blokbay-crypto-subscriptions' ) . '">' . esc_html( Blokbay_Subs_Store::status_label( $sub['status'] ) ) . '</td>';
			echo '<td data-title="' . esc_attr__( 'Amount', 'blokbay-crypto-subscriptions' ) . '">' . esc_html( Blokbay_Subs_Store::price_text( $sub ) ) . '</td>';
			echo '<td data-title="' . esc_attr__( 'Next payment', 'blokbay-crypto-subscriptions' ) . '">';
			if ( 'pending-cancel' === $sub['status'] ) {
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'Active until %s', 'blokbay-crypto-subscriptions' ), Blokbay_Subs_Store::date_text( $sub['next'] ) ) );
			} elseif ( in_array( $sub['status'], array( 'active', 'suspended' ), true ) && ! Blokbay_Subs_Schedule::all_paid( $sub ) ) {
				echo esc_html( Blokbay_Subs_Store::date_text( $sub['next'] ) );
			} else {
				echo '&ndash;';
			}
			echo '</td><td data-title="' . esc_attr__( 'Actions', 'blokbay-crypto-subscriptions' ) . '">';
			if ( $open ) {
				echo '<a class="woocommerce-button button pay" href="' . esc_url( Blokbay_Subs_Renewals::pay_url( $order ) ) . '">' . esc_html__( 'Pay now', 'blokbay-crypto-subscriptions' ) . '</a> ';
			} elseif ( 'suspended' === $sub['status'] ) {
				self::form( $sub['id'], 'pay', __( 'Pay now', 'blokbay-crypto-subscriptions' ), '' );
			}
			if ( Blokbay_Subs_Schedule::status_after_cancel( $sub, time() ) ) {
				self::form( $sub['id'], 'cancel', __( 'Cancel', 'blokbay-crypto-subscriptions' ), __( 'Cancel this subscription?', 'blokbay-crypto-subscriptions' ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Small form with a nonce for one action.
	 *
	 * @param int    $id      Subscription id.
	 * @param string $action  pay or cancel.
	 * @param string $label   Button label.
	 * @param string $confirm Confirmation question ('' for none).
	 */
	private static function form( $id, $action, $label, $confirm ) {
		echo '<form method="post" style="display:inline"' . ( $confirm ? ' onsubmit="return window.confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : '' ) . '>';
		wp_nonce_field( 'blokbay_subs_' . $action . '_' . $id, 'blokbay_subs_nonce' );
		echo '<input type="hidden" name="blokbay_subs_action" value="' . esc_attr( $action ) . '" /><input type="hidden" name="blokbay_subs_id" value="' . esc_attr( (string) $id ) . '" />';
		echo '<button type="submit" class="woocommerce-button button ' . esc_attr( $action ) . '">' . esc_html( $label ) . '</button></form> ';
	}

	/**
	 * Handles the "Pay now" and "Cancel" forms (logged-in owner, valid nonce).
	 */
	public static function handle_post() {
		if ( ! isset( $_POST['blokbay_subs_action'], $_POST['blokbay_subs_id'], $_POST['blokbay_subs_nonce'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['blokbay_subs_action'] ) );
		$id     = absint( wp_unslash( $_POST['blokbay_subs_id'] ) );
		if ( ! in_array( $action, array( 'pay', 'cancel' ), true ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['blokbay_subs_nonce'] ) ), 'blokbay_subs_' . $action . '_' . $id ) ) {
			return;
		}
		$sub  = Blokbay_Subs_Store::get( $id );
		$back = wc_get_account_endpoint_url( self::ENDPOINT );
		if ( ! $sub || (int) $sub['user'] !== get_current_user_id() ) {
			wc_add_notice( __( 'This subscription cannot be changed.', 'blokbay-crypto-subscriptions' ), 'error' );
			wp_safe_redirect( $back );
			exit;
		}
		if ( 'pay' === $action ) {
			$order = 'suspended' === $sub['status'] ? Blokbay_Subs_Renewals::create_renewal_order( $sub ) : null;
			if ( $order && $order->needs_payment() ) {
				wp_safe_redirect( Blokbay_Subs_Renewals::pay_url( $order ) );
				exit;
			}
			wc_add_notice( __( 'This subscription cannot be changed.', 'blokbay-crypto-subscriptions' ), 'error' );
		} else {
			$status = Blokbay_Subs_Renewals::cancel( $id );
			if ( 'pending-cancel' === $status ) {
				/* translators: %s: date. */
				wc_add_notice( sprintf( __( 'Subscription cancelled. It stays active until %s.', 'blokbay-crypto-subscriptions' ), Blokbay_Subs_Store::date_text( $sub['next'] ) ) );
			} elseif ( 'cancelled' === $status ) {
				wc_add_notice( __( 'Subscription cancelled.', 'blokbay-crypto-subscriptions' ) );
			} else {
				wc_add_notice( __( 'This subscription cannot be changed.', 'blokbay-crypto-subscriptions' ), 'error' );
			}
		}
		wp_safe_redirect( $back );
		exit;
	}
}
