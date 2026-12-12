<?php
/**
 * Main plugin bootstrap.
 *
 * @package Filewise
 */

namespace Filewise;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires all plugin components together.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'init', array( $this, 'load_textdomain' ), 0 );
		add_action( 'init', array( Taxonomy::class, 'register' ), 20 );
		add_action( 'rest_api_init', array( new Rest_Controller(), 'register_routes' ) );

		if ( is_admin() ) {
			( new Settings() )->hooks();
			( new Admin() )->hooks();
		}

		( new Migration() )->hooks();

		// Update checks run in admin and during cron, so always hook them.
		if ( class_exists( __NAMESPACE__ . '\\Updater' ) ) {
			( new Updater() )->hooks();
		}

		add_filter( 'plugin_action_links_' . plugin_basename( FILEWISE_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Load bundled translations. WordPress.org language packs load automatically.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'filewise', false, dirname( plugin_basename( FILEWISE_FILE ) ) . '/languages' );
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . Settings::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'filewise' ) . '</a>' );
		return $links;
	}

	/**
	 * Activation: store default settings.
	 *
	 * @return void
	 */
	public static function activate() {
		Migration::maybe_migrate();
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults() );
		}
	}
}
