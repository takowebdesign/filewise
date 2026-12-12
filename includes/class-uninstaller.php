<?php
/**
 * Uninstall cleanup: remove folders and settings only if the user opted in.
 *
 * Files, posts and pages are never touched. Runs from the Freemius
 * "after_uninstall" action so that uninstalls can be reported to Freemius
 * when the site owner has opted in.
 *
 * @package Filewise
 */

namespace Filewise;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Removes plugin data on uninstall.
 */
final class Uninstaller {

	/**
	 * Delete folders and settings if "Delete all folders and settings" is on.
	 *
	 * @return void
	 */
	public static function run() {
		$settings = get_option( 'filewise_settings', array() );

		if ( ! is_array( $settings ) || empty( $settings['delete_data'] ) ) {
			return;
		}

		global $wpdb;

		// Taxonomies are not registered during uninstall, so remove the terms directly.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT term_taxonomy_id, term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy LIKE %s OR taxonomy LIKE %s",
				$wpdb->esc_like( 'filewise_' ) . '%',
				$wpdb->esc_like( 'filewise_h_' ) . '%'
			)
		);

		foreach ( $rows as $row ) {
			$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $row->term_taxonomy_id ) );
			$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => (int) $row->term_taxonomy_id ) );
			$wpdb->delete( $wpdb->termmeta, array( 'term_id' => (int) $row->term_id ) );
			$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $row->term_id ) );
		}
		// phpcs:enable

		delete_option( 'filewise_settings' );
		delete_option( 'filewise_db_version' );
		delete_site_transient( 'filewise_release' );
		wp_cache_flush();
	}
}
