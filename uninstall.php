<?php
/**
 * Uninstall: only delete data if the owner opted in (Settings checkbox).
 * Default keeps quotes so reinstalling loses nothing.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$quoterelance_settings = get_option( 'quoterelance_settings', array() );
if ( empty( $quoterelance_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
$quoterelance_table = $wpdb->prefix . 'quoterelance_quotes';
$wpdb->query( "DROP TABLE IF EXISTS {$quoterelance_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
delete_option( 'quoterelance_settings' );
