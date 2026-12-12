<?php
/**
 * Freemius SDK setup for Filewise (free).
 *
 * Nothing is sent to Freemius unless the site owner clicks "Allow & Continue"
 * on the opt-in screen. "Skip" keeps the plugin fully working, and the opt-in
 * can be withdrawn any time on the Account page.
 *
 * @package Filewise
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'filewise_fs' ) ) {
	/**
	 * Freemius instance for Filewise.
	 *
	 * @return Freemius
	 */
	function filewise_fs() {
		global $filewise_fs;

		if ( ! isset( $filewise_fs ) ) {
			require_once FILEWISE_DIR . 'vendor/freemius/start.php';

			$filewise_fs = fs_dynamic_init(
				array(
					'id'               => '48769',
					'slug'             => 'filewise',
					'type'             => 'plugin',
					'public_key'       => 'pk_5c335d24d09ced06be0e29f95e110',
					'is_premium'       => false,
					'has_addons'       => false,
					'has_paid_plans'   => false,
					'is_org_compliant' => true,
					'menu'             => array(
						'slug'    => 'filewise',
						'parent'  => array(
							'slug' => 'options-general.php',
						),
						'account' => true,
						'contact' => false,
						'support' => false,
					),
				)
			);
		}

		return $filewise_fs;
	}

	filewise_fs();
	filewise_fs()->add_action( 'after_uninstall', array( 'Filewise\\Uninstaller', 'run' ) );
	do_action( 'filewise_fs_loaded' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Prefixed.
}
