<?php
/**
 * Removes the plugin settings and the hourly task when the plugin is deleted. Subscriptions and orders stay untouched, so that the
 * store keeps its records.
 *
 * @package Blokbay_Subs
 * @license GPL-2.0-or-later
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	$blokbay_subs_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $blokbay_subs_site_ids as $blokbay_subs_site_id ) {
		switch_to_blog( (int) $blokbay_subs_site_id );
		delete_option( 'woocommerce_blokbay_subs_settings' );
		delete_option( 'blokbay_subs_flush' );
		delete_option( 'blokbay_subs_connected' );
		delete_option( 'blokbay_subs_webhook_ok' );
		delete_option( 'blokbay_subs_coins' );
		delete_transient( 'blokbay_subs_connect_status' );
		delete_transient( 'blokbay_subs_account' );
		wp_clear_scheduled_hook( 'blokbay_subs_cron' );
		restore_current_blog();
	}
} else {
	delete_option( 'woocommerce_blokbay_subs_settings' );
	delete_option( 'blokbay_subs_flush' );
	delete_option( 'blokbay_subs_connected' );
	delete_option( 'blokbay_subs_webhook_ok' );
	delete_option( 'blokbay_subs_coins' );
	delete_transient( 'blokbay_subs_connect_status' );
	delete_transient( 'blokbay_subs_account' );
	wp_clear_scheduled_hook( 'blokbay_subs_cron' );
}

require_once __DIR__ . '/includes/class-blokbay-subs-chat.php';
Blokbay_Subs_Chat::uninstall( WP_UNINSTALL_PLUGIN );
