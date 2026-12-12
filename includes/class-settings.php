<?php
/**
 * Settings page (Settings → Tako Folders).
 *
 * @package TakoFolders
 */

namespace TakoFolders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and renders plugin settings with the Settings API.
 */
class Settings {

	const OPTION = 'tako_folders_settings';
	const PAGE   = 'tako-folders';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'  => array( 'attachment', 'post', 'page' ),
			'delete_data' => false,
			'auto_update' => true,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Post types that have folders enabled.
	 *
	 * @return string[]
	 */
	public static function enabled_post_types() {
		$settings = self::get();
		$types    = array_values( array_intersect( (array) $settings['post_types'], array_keys( self::available_post_types() ) ) );

		/**
		 * Filters the post types that get a folder tree.
		 *
		 * @param string[] $types Post type names.
		 */
		return (array) apply_filters( 'tako_folders_post_types', $types );
	}

	/**
	 * Post types that can be offered on the settings page.
	 *
	 * @return array<string,string> Post type name => label.
	 */
	public static function available_post_types() {
		$exclude = array( 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_font_family', 'wp_font_face', 'user_request' );
		$objects = get_post_types( array( 'show_ui' => true ), 'objects' );
		$types   = array();

		// Media always first.
		$types['attachment'] = __( 'Media Library', 'tako-folders' );

		foreach ( $objects as $name => $object ) {
			if ( 'attachment' === $name || in_array( $name, $exclude, true ) ) {
				continue;
			}
			$types[ $name ] = $object->labels->name;
		}
		return $types;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
	}

	/**
	 * Add the options page.
	 *
	 * @return void
	 */
	public function menu() {
		add_options_page(
			__( 'Tako Folders', 'tako-folders' ),
			__( 'Tako Folders', 'tako-folders' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * Register the setting and fields.
	 *
	 * @return void
	 */
	public function register() {
		register_setting(
			'tako_folders',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		add_settings_section( 'tako_folders_main', '', '__return_false', self::PAGE );

		add_settings_field(
			'post_types',
			__( 'Use folders for', 'tako-folders' ),
			array( $this, 'field_post_types' ),
			self::PAGE,
			'tako_folders_main'
		);

		add_settings_field(
			'auto_update',
			__( 'Updates', 'tako-folders' ),
			array( $this, 'field_auto_update' ),
			self::PAGE,
			'tako_folders_main'
		);

		add_settings_field(
			'delete_data',
			__( 'Uninstall', 'tako-folders' ),
			array( $this, 'field_delete_data' ),
			self::PAGE,
			'tako_folders_main'
		);
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$input     = is_array( $input ) ? $input : array();
		$available = array_keys( self::available_post_types() );
		$types     = isset( $input['post_types'] ) ? array_map( 'sanitize_key', (array) $input['post_types'] ) : array();

		return array(
			'post_types'  => array_values( array_intersect( $types, $available ) ),
			'delete_data' => ! empty( $input['delete_data'] ),
			'auto_update' => ! empty( $input['auto_update'] ),
		);
	}

	/**
	 * Render post type checkboxes.
	 *
	 * @return void
	 */
	public function field_post_types() {
		$settings = self::get();
		echo '<fieldset>';
		foreach ( self::available_post_types() as $name => $label ) {
			printf(
				'<label><input type="checkbox" name="%1$s[post_types][]" value="%2$s" %3$s /> %4$s</label><br />',
				esc_attr( self::OPTION ),
				esc_attr( $name ),
				checked( in_array( $name, (array) $settings['post_types'], true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Render the auto-update checkbox.
	 *
	 * @return void
	 */
	public function field_auto_update() {
		$settings = self::get();
		printf(
			'<label><input type="checkbox" name="%1$s[auto_update]" value="1" %2$s /> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( $settings['auto_update'], true, false ),
			esc_html__( 'Install new versions of Tako Folders automatically', 'tako-folders' ),
			esc_html__( 'WordPress checks for updates twice a day and installs them in the background.', 'tako-folders' )
		);
	}

	/**
	 * Render the delete-data checkbox.
	 *
	 * @return void
	 */
	public function field_delete_data() {
		$settings = self::get();
		printf(
			'<label><input type="checkbox" name="%1$s[delete_data]" value="1" %2$s /> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( $settings['delete_data'], true, false ),
			esc_html__( 'Delete all folders and settings when the plugin is deleted', 'tako-folders' ),
			esc_html__( 'Your files, posts and pages are never deleted. Only the folder structure is removed.', 'tako-folders' )
		);
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'tako_folders' );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
