<?php
/**
 * Store screens: list of crypto subscriptions under WooCommerce (read only, with "Send payment link" and "Cancel"), settings link.
 *
 * @package Blokbay_Subs
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin list.
 */
class Blokbay_Subs_Admin {

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		$type = Blokbay_Subs_Store::POST_TYPE;
		add_filter( 'manage_' . $type . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . $type . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'bulk_actions-edit-' . $type, '__return_empty_array' );
		add_action( 'admin_post_blokbay_subs_admin', array( __CLASS__, 'handle' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'load-post.php', array( __CLASS__, 'no_edit_screen' ) );
	}

	/**
	 * Columns of the list.
	 *
	 * @return array
	 */
	public static function columns() {
		return array(
			'title'           => __( 'Subscription', 'blokbay-crypto-subscriptions' ),
			'blokbay_status'  => __( 'Status', 'blokbay-crypto-subscriptions' ),
			'blokbay_email'   => __( 'Customer', 'blokbay-crypto-subscriptions' ),
			'blokbay_amount'  => __( 'Amount', 'blokbay-crypto-subscriptions' ),
			'blokbay_next'    => __( 'Next payment', 'blokbay-crypto-subscriptions' ),
			'blokbay_renewal' => __( 'Open renewal', 'blokbay-crypto-subscriptions' ),
		);
	}

	/**
	 * Content of a column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Subscription id.
	 */
	public static function column( $column, $post_id ) {
		$sub = Blokbay_Subs_Store::get( $post_id );
		if ( ! $sub ) {
			return;
		}
		switch ( $column ) {
			case 'blokbay_status':
				echo esc_html( Blokbay_Subs_Store::status_label( $sub['status'] ) );
				break;
			case 'blokbay_email':
				echo esc_html( $sub['email'] );
				break;
			case 'blokbay_amount':
				echo esc_html( Blokbay_Subs_Store::price_text( $sub ) );
				if ( $sub['length'] ) {
					/* translators: 1: payments made, 2: total number of payments. */
					echo '<br /><small>' . esc_html( sprintf( __( 'Payments: %1$d of %2$d', 'blokbay-crypto-subscriptions' ), $sub['payments'], $sub['length'] ) ) . '</small>';
				}
				break;
			case 'blokbay_next':
				echo in_array( $sub['status'], Blokbay_Subs_Schedule::LIVE, true ) ? esc_html( Blokbay_Subs_Store::date_text( $sub['next'] ) ) : '&ndash;';
				break;
			case 'blokbay_renewal':
				$order = $sub['renewal'] ? wc_get_order( $sub['renewal'] ) : null;
				echo $order ? '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a> ' . esc_html( wc_get_order_status_name( $order->get_status() ) ) : '&ndash;';
				break;
		}
	}

	/**
	 * Row actions: no edit screen, only "Send payment link" and "Cancel".
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( Blokbay_Subs_Store::POST_TYPE !== $post->post_type ) {
			return $actions;
		}
		$sub = Blokbay_Subs_Store::get( $post->ID );
		$out = array();
		if ( $sub && in_array( $sub['status'], array( 'active', 'suspended' ), true ) && ! Blokbay_Subs_Schedule::all_paid( $sub ) ) {
			$out['blokbay_invoice'] = '<a href="' . esc_url( self::action_url( $post->ID, 'invoice' ) ) . '">' . esc_html__( 'Send payment link now', 'blokbay-crypto-subscriptions' ) . '</a>';
		}
		if ( $sub && Blokbay_Subs_Schedule::status_after_cancel( $sub, time() ) ) {
			$out['blokbay_cancel'] = '<a href="' . esc_url( self::action_url( $post->ID, 'cancel' ) ) . '" onclick="return window.confirm(' . esc_attr( wp_json_encode( __( 'Cancel this subscription?', 'blokbay-crypto-subscriptions' ) ) ) . ');">' . esc_html__( 'Cancel', 'blokbay-crypto-subscriptions' ) . '</a>';
		}
		return $out;
	}

	/**
	 * Address of an action, with a nonce.
	 *
	 * @param int    $id     Subscription id.
	 * @param string $action invoice or cancel.
	 * @return string
	 */
	private static function action_url( $id, $action ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'blokbay_subs_admin',
					'do'     => $action,
					'id'     => (int) $id,
				),
				admin_url( 'admin-post.php' )
			),
			'blokbay_subs_admin_' . $action . '_' . (int) $id
		);
	}

	/**
	 * Runs an action of the list (shop managers only, valid nonce).
	 */
	public static function handle() {
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		if ( ! current_user_can( 'manage_woocommerce' ) || ! in_array( $do, array( 'invoice', 'cancel' ), true ) ) {
			wp_die( esc_html__( 'This subscription cannot be changed.', 'blokbay-crypto-subscriptions' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'blokbay_subs_admin_' . $do . '_' . $id );
		$sub  = Blokbay_Subs_Store::get( $id );
		$done = 'no';
		if ( $sub && 'cancel' === $do ) {
			$done = Blokbay_Subs_Renewals::cancel( $id ) ? 'cancelled' : 'no';
		} elseif ( $sub && 'invoice' === $do && in_array( $sub['status'], array( 'active', 'suspended' ), true ) ) {
			$order = Blokbay_Subs_Renewals::create_renewal_order( $sub );
			$gw    = Blokbay_Subs_Gateway::instance();
			$sub   = Blokbay_Subs_Store::get( $id );
			if ( $order && $gw && Blokbay_Subs_Renewals::email( 'suspended' === $sub['status'] ? 'suspended' : 'invoice', $sub, $order, $gw->renewal_config() ) ) {
				$done = 'sent';
			}
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type'          => Blokbay_Subs_Store::POST_TYPE,
					'blokbay_subs_done'  => $done,
					'blokbay_subs_nonce' => wp_create_nonce( 'blokbay_subs_done' ),
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * Result of an action.
	 */
	public static function notice() {
		if ( ! isset( $_GET['blokbay_subs_done'], $_GET['blokbay_subs_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['blokbay_subs_nonce'] ) ), 'blokbay_subs_done' ) ) {
			return;
		}
		$done     = sanitize_key( wp_unslash( $_GET['blokbay_subs_done'] ) );
		$messages = array(
			'sent'      => __( 'Payment link sent to the customer.', 'blokbay-crypto-subscriptions' ),
			'cancelled' => __( 'Subscription cancelled.', 'blokbay-crypto-subscriptions' ),
			'no'        => __( 'This subscription cannot be changed.', 'blokbay-crypto-subscriptions' ),
		);
		if ( isset( $messages[ $done ] ) ) {
			echo '<div class="notice notice-' . ( 'no' === $done ? 'warning' : 'success' ) . ' is-dismissible"><p>' . esc_html( $messages[ $done ] ) . '</p></div>';
		}
	}

	/**
	 * Subscriptions have no edit screen: back to the list.
	 */
	public static function no_edit_screen() {
		$id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only redirects.
		if ( $id && Blokbay_Subs_Store::POST_TYPE === get_post_type( $id ) ) {
			wp_safe_redirect( admin_url( 'edit.php?post_type=' . Blokbay_Subs_Store::POST_TYPE ) );
			exit;
		}
	}
}
