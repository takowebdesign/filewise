<?php
/**
 * Uninstall: remove folders and settings only if the user opted in.
 *
 * Files, posts and pages are never touched.
 *
 * @package Filewise
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$filewise_settings = get_option( 'filewise_settings', array() );

if ( is_array( $filewise_settings ) && ! empty( $filewise_settings['delete_data'] ) ) {
	global $wpdb;

	// Taxonomies are not registered during uninstall, so remove the terms directly.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$filewise_tt = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT term_taxonomy_id, term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy LIKE %s OR taxonomy LIKE %s",
			$wpdb->esc_like( 'filewise_' ) . '%',
			$wpdb->esc_like( 'filewise_h_' ) . '%'
		)
	);

	foreach ( $filewise_tt as $filewise_row ) {
		$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $filewise_row->term_taxonomy_id ) );
		$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => (int) $filewise_row->term_taxonomy_id ) );
		$wpdb->delete( $wpdb->termmeta, array( 'term_id' => (int) $filewise_row->term_id ) );
		$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $filewise_row->term_id ) );
	}
	// phpcs:enable

	delete_option( 'filewise_settings' );
	delete_option( 'filewise_db_version' );
	delete_site_transient( 'filewise_release' );
	wp_cache_flush();
}
