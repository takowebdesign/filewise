<?php
/**
 * Plugin Name:       Tako Folders
 * Plugin URI:        https://github.com/takowebdesign/tako-folders
 * Description:       Organize the Media Library, posts, pages and custom post types into folders with a drag-and-drop folder sidebar.
 * Version:           0.1.3
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Tako Web Design
 * Author URI:        https://github.com/takowebdesign
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tako-folders
 * Domain Path:       /languages
 * Update URI:        https://github.com/takowebdesign/tako-folders
 *
 * @package TakoFolders
 */

namespace TakoFolders;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TAKO_FOLDERS_VERSION', '0.1.3' );
define( 'TAKO_FOLDERS_FILE', __FILE__ );
define( 'TAKO_FOLDERS_DIR', plugin_dir_path( __FILE__ ) );
define( 'TAKO_FOLDERS_URL', plugin_dir_url( __FILE__ ) );

require_once TAKO_FOLDERS_DIR . 'includes/class-settings.php';
require_once TAKO_FOLDERS_DIR . 'includes/class-taxonomy.php';
require_once TAKO_FOLDERS_DIR . 'includes/class-rest-controller.php';
require_once TAKO_FOLDERS_DIR . 'includes/class-admin.php';
require_once TAKO_FOLDERS_DIR . 'includes/class-download.php';
require_once TAKO_FOLDERS_DIR . 'includes/class-updater.php';
require_once TAKO_FOLDERS_DIR . 'includes/class-plugin.php';

Plugin::instance()->boot();

register_activation_hook( __FILE__, array( __NAMESPACE__ . '\\Plugin', 'activate' ) );
