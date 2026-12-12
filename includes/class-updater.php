<?php
/**
 * Self-hosted updates from GitHub Releases.
 *
 * Uses the core "Update URI" header and the update_plugins_{$hostname} filter
 * (WordPress 5.8+). To publish an update: bump the version, push, and create
 * a GitHub release tagged with the version (e.g. v0.2.0). Attaching a
 * tako-folders.zip asset is optional: without one the release's source zip is
 * used and its folder is renamed to tako-folders during the update.
 *
 * If the plugin is ever submitted to WordPress.org, delete this file and the
 * Update URI header: WordPress.org handles updates itself.
 *
 * @package TakoFolders
 */

namespace TakoFolders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GitHub release update checker.
 */
class Updater {

	const SLUG      = 'tako-folders';
	const TRANSIENT = 'tako_folders_release';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		if ( defined( 'TAKO_FOLDERS_DISABLE_UPDATES' ) && TAKO_FOLDERS_DISABLE_UPDATES ) {
			return;
		}
		add_filter( 'update_plugins_github.com', array( $this, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( $this, 'details' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( $this, 'flush' ), 10, 0 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_folder_name' ), 10, 4 );
		add_filter( 'auto_update_plugin', array( $this, 'auto_update' ), 10, 2 );
		add_filter( 'plugin_row_meta', array( $this, 'row_link' ), 10, 2 );
		add_action( 'admin_post_tako_folders_check_updates', array( $this, 'check_now' ) );
		add_action( 'admin_notices', array( $this, 'check_notice' ) );
	}

	/**
	 * GitHub repository in "owner/name" form.
	 *
	 * @return string
	 */
	private function repo() {
		/**
		 * Filters the GitHub repository that provides plugin updates.
		 *
		 * @param string $repo Repository as owner/name.
		 */
		return (string) apply_filters( 'tako_folders_update_repo', 'takowebdesign/tako-folders' );
	}

	/**
	 * Latest release info, cached for 12 hours.
	 *
	 * @return array|null
	 */
	private function release() {
		$cached = get_site_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached ? $cached : null;
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . $this->repo() . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);

		$release = array();
		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( is_array( $body ) && ! empty( $body['tag_name'] ) ) {
				$package = '';
				foreach ( (array) ( $body['assets'] ?? array() ) as $asset ) {
					if ( isset( $asset['name'], $asset['browser_download_url'] ) && self::SLUG . '.zip' === $asset['name'] ) {
						$package = $asset['browser_download_url'];
					}
				}
				if ( ! $package && ! empty( $body['zipball_url'] ) ) {
					$package = (string) $body['zipball_url'];
				}
				$release = array(
					'version' => ltrim( (string) $body['tag_name'], 'vV' ),
					'url'     => (string) ( $body['html_url'] ?? '' ),
					'package' => $package,
					'notes'   => (string) ( $body['body'] ?? '' ),
					'date'    => (string) ( $body['published_at'] ?? '' ),
				);
			}
		}

		// Cache failures too (as an empty array) so a missing repo doesn't slow every admin page.
		set_site_transient( self::TRANSIENT, $release, $release ? 12 * HOUR_IN_SECONDS : 6 * HOUR_IN_SECONDS );
		return $release ? $release : null;
	}

	/**
	 * Report an available update to core.
	 *
	 * @param array|false $update      Update data.
	 * @param array       $plugin_data Plugin headers.
	 * @param string      $plugin_file Plugin basename.
	 * @return array|false
	 */
	public function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( TAKO_FOLDERS_FILE ) !== $plugin_file ) {
			return $update;
		}

		$release = $this->release();
		if ( ! $release || ! $release['package'] ) {
			return $update;
		}

		return array(
			'id'           => 'github.com/' . $this->repo(),
			'slug'         => self::SLUG,
			'plugin'       => $plugin_file,
			'version'      => $release['version'],
			'new_version'  => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'requires_php' => $plugin_data['RequiresPHP'] ?? '',
		);
	}

	/**
	 * Provide the "View details" popup content.
	 *
	 * @param false|object|array $result Default result.
	 * @param string             $action API action.
	 * @param object             $args   Request args.
	 * @return false|object|array
	 */
	public function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}

		$release = $this->release();
		if ( ! $release ) {
			return $result;
		}

		return (object) array(
			'name'          => 'Tako Folders',
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => 'Tako Web Design',
			'homepage'      => 'https://github.com/' . $this->repo(),
			'last_updated'  => $release['date'],
			'download_link' => $release['package'],
			'sections'      => array(
				'changelog' => wpautop( esc_html( $release['notes'] ) ),
			),
		);
	}

	/**
	 * GitHub source zips unpack to "owner-repo-hash/"; rename to the plugin folder.
	 *
	 * @param string       $source        Unpacked source path.
	 * @param string       $remote_source Remote source path.
	 * @param \WP_Upgrader $upgrader      Upgrader.
	 * @param array        $hook_extra    Extra args.
	 * @return string|\WP_Error
	 */
	public function fix_folder_name( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;

		if ( empty( $hook_extra['plugin'] ) || plugin_basename( TAKO_FOLDERS_FILE ) !== $hook_extra['plugin'] ) {
			return $source;
		}

		$wanted = trailingslashit( $remote_source ) . self::SLUG . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $wanted ) || ! $wp_filesystem ) {
			return $source;
		}
		if ( ! $wp_filesystem->exists( trailingslashit( $source ) . self::SLUG . '.php' ) ) {
			return new \WP_Error( 'tako_folders_bad_package', __( 'The update package does not contain Tako Folders.', 'tako-folders' ) );
		}
		if ( ! $wp_filesystem->move( untrailingslashit( $source ), untrailingslashit( $wanted ), true ) ) {
			return new \WP_Error( 'tako_folders_rename_failed', __( 'Could not prepare the Tako Folders update.', 'tako-folders' ) );
		}
		return $wanted;
	}

	/**
	 * Install updates automatically when enabled in settings.
	 *
	 * @param bool|null $update Whether to update.
	 * @param object    $item   Update offer.
	 * @return bool|null
	 */
	public function auto_update( $update, $item ) {
		if ( isset( $item->plugin ) && plugin_basename( TAKO_FOLDERS_FILE ) === $item->plugin ) {
			$settings = Settings::get();
			return (bool) $settings['auto_update'];
		}
		return $update;
	}

	/**
	 * Add a "Check for updates" link to the plugin row.
	 *
	 * @param string[] $links       Row meta links.
	 * @param string   $plugin_file Plugin basename.
	 * @return string[]
	 */
	public function row_link( $links, $plugin_file ) {
		if ( plugin_basename( TAKO_FOLDERS_FILE ) === $plugin_file && current_user_can( 'update_plugins' ) ) {
			$url     = wp_nonce_url( admin_url( 'admin-post.php?action=tako_folders_check_updates' ), 'tako_folders_check_updates' );
			$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Check for updates', 'tako-folders' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Check GitHub right away, then return to the Plugins screen.
	 *
	 * @return void
	 */
	public function check_now() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to update plugins.', 'tako-folders' ), 403 );
		}
		check_admin_referer( 'tako_folders_check_updates' );

		$this->flush();
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();

		$release = $this->release();
		$updates = get_site_transient( 'update_plugins' );
		$file    = plugin_basename( TAKO_FOLDERS_FILE );

		if ( ! $release ) {
			$result = 'error';
		} elseif ( isset( $updates->response[ $file ] ) ) {
			$result = 'available';
		} else {
			$result = 'latest';
		}

		wp_safe_redirect( add_query_arg( 'tako_folders_update_check', $result, admin_url( 'plugins.php' ) ) );
		exit;
	}

	/**
	 * Show the result of a manual update check.
	 *
	 * @return void
	 */
	public function check_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$result = isset( $_GET['tako_folders_update_check'] ) ? sanitize_key( wp_unslash( $_GET['tako_folders_update_check'] ) ) : '';
		if ( ! $result || ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		$release = $this->release();
		$type    = 'info';
		if ( 'available' === $result && $release ) {
			$type = 'warning';
			/* translators: %s: version number. */
			$message = sprintf( __( 'Tako Folders %s is available. Update it below.', 'tako-folders' ), $release['version'] );
		} elseif ( 'latest' === $result ) {
			$type = 'success';
			/* translators: %s: version number. */
			$message = sprintf( __( 'Tako Folders is up to date (version %s).', 'tako-folders' ), TAKO_FOLDERS_VERSION );
		} else {
			$type    = 'error';
			$message = __( 'Could not reach GitHub to check for Tako Folders updates. Please try again later.', 'tako-folders' );
		}

		wp_admin_notice(
			esc_html( $message ),
			array(
				'type'        => $type,
				'dismissible' => true,
			)
		);
	}

	/**
	 * Clear the cached release after updates.
	 *
	 * @return void
	 */
	public function flush() {
		delete_site_transient( self::TRANSIENT );
	}
}
