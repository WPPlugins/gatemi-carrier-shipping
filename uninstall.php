<?php
/**
 * Plugin uninstall handler.
 *
 * Self-contained by necessity. The plugin stores one option and two
 * families of transients (cached OAuth tokens and cached quotes, both
 * under hashed keys, unreachable by name) — no tables, cron events or
 * meta.
 *
 * @package Gatemi_Carrier_Shipping
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'gmcsf_settings' );

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of transients under hashed keys.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_gmcsf_token_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_gmcsf_token_' ) . '%',
		$wpdb->esc_like( '_transient_gmcsf_rates_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_gmcsf_rates_' ) . '%'
	)
);
