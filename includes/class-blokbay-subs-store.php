<?php
/**
 * Storage of the crypto subscriptions: a private post type (not public, not searchable) with the data in post meta.
 *
 * @package Blokbay_Subs
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes subscriptions.
 */
class Blokbay_Subs_Store {
	const POST_TYPE = 'blokbay_subscription';
	const PREFIX    = '_blokbay_subs_';

	/**
	 * Fields and their type (int, string, list).
	 */
	const FIELDS = array(
		'status'    => 'string',
		'user'      => 'int',
		'email'     => 'string',
		'product'   => 'int',
		'name'      => 'string',
		'qty'       => 'int',
		'amount'    => 'string',
		'currency'  => 'string',
		'period'    => 'string',
		'length'    => 'int',
		'payments'  => 'int',
		'next'      => 'int',
		'anchor'    => 'int',
		'renewal'   => 'int',
		'reminders' => 'list',
		'suspended' => 'int',
		'parent'    => 'int',
		'started'   => 'int',
		'ended'     => 'int',
	);

	/**
	 * Registers the post type (listed for shop managers under WooCommerce, never on the front end).
	 */
	public static function register() {
		$cap = 'manage_woocommerce';
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Crypto subscriptions', 'blokbay-crypto-subscriptions' ),
					'singular_name' => __( 'Crypto subscription', 'blokbay-crypto-subscriptions' ),
					'menu_name'     => __( 'Crypto subscriptions', 'blokbay-crypto-subscriptions' ),
					'not_found'     => __( 'No crypto subscriptions yet.', 'blokbay-crypto-subscriptions' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => 'woocommerce',
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'map_meta_cap'        => false,
				'capabilities'        => array(
					'edit_post'          => $cap,
					'read_post'          => $cap,
					'delete_post'        => $cap,
					'edit_posts'         => $cap,
					'edit_others_posts'  => $cap,
					'publish_posts'      => $cap,
					'read_private_posts' => $cap,
					'delete_posts'       => $cap,
					'create_posts'       => 'do_not_allow',
				),
			)
		);
	}

	/**
	 * Creates a subscription.
	 *
	 * @param array $data Fields.
	 * @return int Subscription id (0 on error).
	 */
	public static function create( array $data ) {
		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => isset( $data['name'] ) ? (string) $data['name'] : '',
				'post_author' => isset( $data['user'] ) ? (int) $data['user'] : 0,
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		self::update( (int) $id, $data );
		return (int) $id;
	}

	/**
	 * Updates some fields.
	 *
	 * @param int   $id   Subscription id.
	 * @param array $data Fields to change.
	 */
	public static function update( $id, array $data ) {
		foreach ( $data as $k => $v ) {
			if ( ! isset( self::FIELDS[ $k ] ) ) {
				continue;
			}
			if ( 'list' === self::FIELDS[ $k ] ) {
				$v = implode( ',', array_map( 'intval', (array) $v ) );
			} elseif ( 'int' === self::FIELDS[ $k ] ) {
				$v = (int) $v;
			} else {
				$v = (string) $v;
			}
			update_post_meta( (int) $id, self::PREFIX . $k, $v );
		}
	}

	/**
	 * Reads a subscription.
	 *
	 * @param int $id Subscription id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$sub = array( 'id' => (int) $post->ID );
		foreach ( self::FIELDS as $k => $type ) {
			$v = get_post_meta( $post->ID, self::PREFIX . $k, true );
			if ( 'int' === $type ) {
				$v = (int) $v;
			} elseif ( 'list' === $type ) {
				$v = '' === (string) $v ? array() : array_map( 'intval', explode( ',', (string) $v ) );
			} else {
				$v = (string) $v;
			}
			$sub[ $k ] = $v;
		}
		return $sub;
	}

	/**
	 * Ids of the subscriptions that still need the hourly check (oldest first).
	 *
	 * @param int $limit Maximum number.
	 * @return int[]
	 */
	public static function live_ids( $limit = 1000 ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => (int) $limit,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- hourly cron, one indexed key.
						array(
							'key'     => self::PREFIX . 'status',
							'value'   => Blokbay_Subs_Schedule::LIVE,
							'compare' => 'IN',
						),
					),
				)
			)
		);
	}

	/**
	 * Subscriptions of a customer, newest first.
	 *
	 * @param int $user_id User id.
	 * @return array[]
	 */
	public static function for_user( $user_id ) {
		if ( ! $user_id ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'author'         => (int) $user_id,
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		return array_values( array_filter( array_map( array( __CLASS__, 'get' ), $ids ) ) );
	}

	/**
	 * Labels of the statuses.
	 *
	 * @return array
	 */
	public static function status_labels() {
		return array(
			'pending'        => __( 'Pending', 'blokbay-crypto-subscriptions' ),
			'active'         => __( 'Active', 'blokbay-crypto-subscriptions' ),
			'suspended'      => __( 'Suspended', 'blokbay-crypto-subscriptions' ),
			'pending-cancel' => __( 'Pending cancellation', 'blokbay-crypto-subscriptions' ),
			'cancelled'      => __( 'Cancelled', 'blokbay-crypto-subscriptions' ),
			'expired'        => __( 'Expired', 'blokbay-crypto-subscriptions' ),
			'ended'          => __( 'Ended', 'blokbay-crypto-subscriptions' ),
		);
	}

	/**
	 * Label of a status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = self::status_labels();
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	/**
	 * Billing period as text ("every month").
	 *
	 * @param string $period Period.
	 * @return string
	 */
	public static function period_label( $period ) {
		$labels = array(
			'week'  => __( 'every week', 'blokbay-crypto-subscriptions' ),
			'month' => __( 'every month', 'blokbay-crypto-subscriptions' ),
			'year'  => __( 'every year', 'blokbay-crypto-subscriptions' ),
		);
		return $labels[ Blokbay_Subs_Schedule::period( $period ) ];
	}

	/**
	 * Amount and period of a subscription ("$20.00 every month"), as plain text.
	 *
	 * @param array $sub Subscription.
	 * @return string
	 */
	public static function price_text( array $sub ) {
		$amount = function_exists( 'wc_price' ) ? wp_strip_all_tags( html_entity_decode( wc_price( (float) $sub['amount'], array( 'currency' => $sub['currency'] ) ), ENT_QUOTES, 'UTF-8' ) ) : $sub['amount'] . ' ' . $sub['currency'];
		/* translators: 1: amount, 2: billing period ("every month"). */
		return sprintf( __( '%1$s %2$s', 'blokbay-crypto-subscriptions' ), $amount, self::period_label( $sub['period'] ) );
	}

	/**
	 * Date as text in the site format and time zone.
	 *
	 * @param int $ts Timestamp.
	 * @return string
	 */
	public static function date_text( $ts ) {
		return $ts > 0 ? wp_date( get_option( 'date_format' ), (int) $ts ) : '';
	}
}
