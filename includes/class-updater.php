<?php
/**
 * Self-hosted updates from GitHub Releases.
 *
 * Uses the core "Update URI" header and the update_plugins_{$hostname} filter
 * (WordPress 5.8+). To publish an update: bump the version, create a GitHub
 * release tagged with the version (e.g. v0.2.0) and attach tako-folders.zip.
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
	 * Clear the cached release after updates.
	 *
	 * @return void
	 */
	public function flush() {
		delete_site_transient( self::TRANSIENT );
	}
}
