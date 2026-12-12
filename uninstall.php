<?php
/**
 * Uninstall: remove folders and settings only if the user opted in.
 *
 * Files, posts and pages are never touched.
 *
 * @package TakoFolders
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$tako_folders_settings = get_option( 'tako_folders_settings', array() );

if ( is_array( $tako_folders_settings ) && ! empty( $tako_folders_settings['delete_data'] ) ) {
	global $wpdb;

	// Taxonomies are not registered during uninstall, so remove the terms directly.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$tako_folders_tt = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT term_taxonomy_id, term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy LIKE %s OR taxonomy LIKE %s",
			$wpdb->esc_like( 'tkf_folder_' ) . '%',
			$wpdb->esc_like( 'tkf_f_' ) . '%'
		)
	);

	foreach ( $tako_folders_tt as $tako_folders_row ) {
		$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $tako_folders_row->term_taxonomy_id ) );
		$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => (int) $tako_folders_row->term_taxonomy_id ) );
		$wpdb->delete( $wpdb->termmeta, array( 'term_id' => (int) $tako_folders_row->term_id ) );
		$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $tako_folders_row->term_id ) );
	}
	// phpcs:enable

	delete_option( 'tako_folders_settings' );
	delete_site_transient( 'tako_folders_release' );
	wp_cache_flush();
}
