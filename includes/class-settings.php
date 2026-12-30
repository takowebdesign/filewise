<?php
/**
 * Settings page (Settings → Filewise).
 *
 * @package Filewise
 */

namespace Filewise;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and renders plugin settings with the Settings API.
 */
class Settings {

	const OPTION = 'filewise_settings';
	const PAGE   = 'filewise';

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
		return (array) apply_filters( 'filewise_post_types', $types );
	}

	/**
	 * Post types that can be offered on the settings page.
	 *
	 * @return array<string,string> Post type name => label.
	 */
	public static function available_post_types() {
		$types = array( 'attachment' => __( 'Media Library', 'tako-filewise' ) );

		/**
		 * Filters the content types that can get folders (Filewise Pro adds posts, pages and custom post types).
		 *
		 * @param array<string,string> $types Post type name => label.
		 */
		return (array) apply_filters( 'filewise_available_post_types', $types );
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
			__( 'Tako Filewise', 'tako-filewise' ),
			__( 'Tako Filewise', 'tako-filewise' ),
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
			'filewise',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		add_settings_section( 'filewise_main', '', '__return_false', self::PAGE );

		add_settings_field(
			'post_types',
			__( 'Use folders for', 'tako-filewise' ),
			array( $this, 'field_post_types' ),
			self::PAGE,
			'filewise_main'
		);

		// Only the self-hosted build ships its own updater; WordPress.org handles updates itself.
		if ( class_exists( __NAMESPACE__ . '\\Updater' ) ) {
			add_settings_field(
				'auto_update',
				__( 'Updates', 'tako-filewise' ),
				array( $this, 'field_auto_update' ),
				self::PAGE,
				'filewise_main'
			);
		}

		add_settings_field(
			'delete_data',
			__( 'Uninstall', 'tako-filewise' ),
			array( $this, 'field_delete_data' ),
			self::PAGE,
			'filewise_main'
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

		if ( 1 === count( self::available_post_types() ) ) {
			printf(
				'<p class="description">%s <a href="%s" target="_blank" rel="noopener">%s</a></p>',
				esc_html__( 'Folders for posts, pages and custom post types are available in Filewise Pro.', 'tako-filewise' ),
				esc_url( Plugin::pro_url() ),
				esc_html__( 'Learn about Filewise Pro', 'tako-filewise' )
			);
		}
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
			esc_html__( 'Install new versions of Tako Filewise automatically', 'tako-filewise' ),
			esc_html__( 'WordPress checks for updates twice a day and installs them in the background.', 'tako-filewise' )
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
			esc_html__( 'Delete all folders and settings when the plugin is deleted', 'tako-filewise' ),
			esc_html__( 'Your files, posts and pages are never deleted. Only the folder structure is removed.', 'tako-filewise' )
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
			<h1 style="display:flex;align-items:center;gap:10px;">
				<img src="<?php echo esc_url( Plugin::brand_icon() ); ?>" alt="" width="32" height="32" style="flex:none;" />
				<?php echo esc_html( get_admin_page_title() ); ?>
			</h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'filewise' );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
