<?php
/**
 * Plugin Name:       Tako Filewise – Media Library Folders
 * Plugin URI:        https://plugins.takowebdesign.fi/
 * Description:       Organize your Media Library into folders with a drag-and-drop folder sidebar.
 * Version:           0.3.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Tako Web Design
 * Author URI:        https://takowebdesign.fi/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tako-filewise
 * Domain Path:       /languages
 * Update URI:        https://github.com/takowebdesign/filewise
 *
 * @package Filewise
 */

namespace Filewise;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Another copy (the self-hosted "filewise" folder or the WordPress.org one) is already running.
if ( defined( 'FILEWISE_VERSION' ) ) {
	return;
}

define( 'FILEWISE_VERSION', '0.3.1' );
define( 'FILEWISE_FILE', __FILE__ );
define( 'FILEWISE_DIR', plugin_dir_path( __FILE__ ) );
define( 'FILEWISE_URL', plugin_dir_url( __FILE__ ) );

require_once FILEWISE_DIR . 'includes/class-uninstaller.php';
require_once FILEWISE_DIR . 'includes/freemius.php';
require_once FILEWISE_DIR . 'includes/class-settings.php';
require_once FILEWISE_DIR . 'includes/class-taxonomy.php';
require_once FILEWISE_DIR . 'includes/class-rest-controller.php';
require_once FILEWISE_DIR . 'includes/class-admin.php';
require_once FILEWISE_DIR . 'includes/class-migration.php';
// The GitHub updater is left out of the WordPress.org build.
if ( file_exists( FILEWISE_DIR . 'includes/class-updater.php' ) ) {
	require_once FILEWISE_DIR . 'includes/class-updater.php';
}
require_once FILEWISE_DIR . 'includes/class-plugin.php';

Plugin::instance()->boot();

register_activation_hook( __FILE__, array( __NAMESPACE__ . '\\Plugin', 'activate' ) );
