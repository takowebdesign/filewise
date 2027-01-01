<?php
/**
 * One-time migration from the plugin's earlier name, Tako Folders.
 *
 * Tako Folders stored folders in taxonomies named tkf_folder_{post_type}
 * (or tkf_f_{hash} for long post type names) and settings in the
 * tako_folders_settings option. Filewise renames them in place, so folders
 * and their contents carry over without copying anything.
 *
 * @package Filewise
 */

namespace Filewise;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data migration.
 */
class Migration {

	const OPTION  = 'filewise_db_version';
	const VERSION = '1';
	const NOTICE  = 'filewise_migration_notice';
	const LEGACY  = 'tako-folders/tako-folders.php';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_migrate' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Run the migration once.
	 *
	 * @return void
	 */
	public static function maybe_migrate() {
		if ( get_option( self::OPTION ) ) {
			return;
		}
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One-time rename of legacy taxonomy rows.
		$legacy = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT taxonomy FROM {$wpdb->term_taxonomy} WHERE taxonomy LIKE %s OR taxonomy LIKE %s",
				$wpdb->esc_like( 'tkf_folder_' ) . '%',
				$wpdb->esc_like( 'tkf_f_' ) . '%'
			)
		);

		$hashed = array();
		foreach ( get_post_types() as $post_type ) {
			$hashed[ 'tkf_f_' . substr( md5( $post_type ), 0, 20 ) ] = $post_type;
		}

		$moved = 0;
		foreach ( (array) $legacy as $old ) {
			if ( 0 === strpos( $old, 'tkf_folder_' ) ) {
				$post_type = substr( $old, strlen( 'tkf_folder_' ) );
			} elseif ( isset( $hashed[ $old ] ) ) {
				$post_type = $hashed[ $old ];
			} else {
				continue;
			}
			$moved += (int) $wpdb->update(
				$wpdb->term_taxonomy,
				array( 'taxonomy' => Taxonomy::name( $post_type ) ),
				array( 'taxonomy' => $old )
			);
			clean_taxonomy_cache( Taxonomy::name( $post_type ) );
		}
		// phpcs:enable

		$old_settings = get_option( 'tako_folders_settings' );
		if ( is_array( $old_settings ) && false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, $old_settings );
		}

		$deactivated = false;
		if ( function_exists( 'is_plugin_active' ) && is_plugin_active( self::LEGACY ) ) {
			deactivate_plugins( self::LEGACY, true );
			$deactivated = true;
		}

		update_option( self::OPTION, self::VERSION );

		if ( $moved || $deactivated ) {
			set_transient(
				self::NOTICE,
				array(
					'folders'     => $moved,
					'deactivated' => $deactivated,
				),
				DAY_IN_SECONDS
			);
		}
	}

	/**
	 * Tell the admin what was migrated, once.
	 *
	 * @return void
	 */
	public function notice() {
		$data = get_transient( self::NOTICE );
		if ( ! is_array( $data ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		delete_transient( self::NOTICE );

		$message = sprintf(
			/* translators: %d: number of folders. */
			_n( 'Filewise took over %d folder from Tako Folders.', 'Filewise took over %d folders from Tako Folders.', (int) $data['folders'], 'tako-filewise' ),
			(int) $data['folders']
		);
		if ( ! empty( $data['deactivated'] ) ) {
			$message .= ' ' . __( 'Tako Folders has been deactivated and can now be deleted.', 'tako-filewise' );
		}

		wp_admin_notice(
			esc_html( $message ),
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}
}
