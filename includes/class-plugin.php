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
		load_plugin_textdomain( 'tako-filewise', false, dirname( plugin_basename( FILEWISE_FILE ) ) . '/languages' );
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . Settings::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'tako-filewise' ) . '</a>' );

		if ( ! class_exists( '\\FilewisePro\\Plugin' ) ) {
			$links[] = '<a href="' . esc_url( self::pro_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'tako-filewise' ) . '</a>';
		}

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

	/**
	 * Plugin icons for the WordPress Updates screens.
	 *
	 * @return array<string,string>
	 */
	public static function icons() {
		$icons = array(
			'1x'      => FILEWISE_URL . 'assets/images/icon-128.png',
			'2x'      => FILEWISE_URL . 'assets/images/icon-256.png',
			'default' => FILEWISE_URL . 'assets/images/icon-256.png',
		);

		/**
		 * Filters the icons shown for Filewise on the Updates screens.
		 *
		 * @param array<string,string> $icons Icon URLs keyed by 1x, 2x and default.
		 */
		return (array) apply_filters( 'filewise_icons', $icons );
	}

	/**
	 * Small icon shown in Filewise admin screens. Filewise Pro swaps in its own.
	 *
	 * @return string Icon URL.
	 */
	public static function brand_icon() {
		/**
		 * Filters the icon shown in Filewise admin screens.
		 *
		 * @param string $url Icon URL.
		 */
		return (string) apply_filters( 'filewise_brand_icon', FILEWISE_URL . 'assets/images/icon-mark.png' );
	}

	/**
	 * Where to learn about and buy Filewise Pro.
	 *
	 * @return string
	 */
	public static function pro_url() {
		return 'https://plugins.takowebdesign.fi/';
	}
}
