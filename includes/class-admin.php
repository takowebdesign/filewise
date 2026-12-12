<?php
/**
 * Admin screens: assets, list filtering, bulk actions and upload-to-folder.
 *
 * @package TakoFolders
 */

namespace TakoFolders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin integration.
 */
class Admin {

	/**
	 * Query/GET parameter that holds the active folder.
	 */
	const PARAM = 'tkf_folder';

	/**
	 * Post type of the current folder-enabled list screen, if any.
	 *
	 * @var string|null
	 */
	private $screen_post_type = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'current_screen', array( $this, 'detect_screen' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_list_assets' ) );
		add_action( 'wp_enqueue_media', array( $this, 'enqueue_media_assets' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_list_query' ) );
		add_filter( 'ajax_query_attachments_args', array( $this, 'filter_media_query' ) );
		add_action( 'add_attachment', array( $this, 'assign_uploaded_attachment' ) );
		add_action( 'restrict_manage_posts', array( $this, 'keep_folder_in_filter_form' ) );
		add_action( 'admin_notices', array( $this, 'bulk_notice' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Remember whether this is a folder-enabled list screen and hook bulk actions.
	 *
	 * @param \WP_Screen $screen Current screen.
	 * @return void
	 */
	public function detect_screen( $screen ) {
		$post_type = null;
		if ( 'upload' === $screen->base ) {
			$post_type = 'attachment';
		} elseif ( 'edit' === $screen->base && $screen->post_type ) {
			$post_type = $screen->post_type;
		}

		if ( ! $post_type || ! Taxonomy::is_enabled( $post_type ) || ! current_user_can( Taxonomy::capability( $post_type ) ) ) {
			return;
		}

		$this->screen_post_type = $post_type;

		add_filter( 'bulk_actions-' . $screen->id, array( $this, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-' . $screen->id, array( $this, 'handle_bulk_action' ), 10, 3 );
	}

	/**
	 * Active folder from the request: positive term ID, -1 for "no folder", 0 for all.
	 *
	 * @return int
	 */
	private function requested_folder() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		return isset( $_GET[ self::PARAM ] ) ? (int) sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) : 0;
	}

	/**
	 * Download settings shared with the scripts.
	 *
	 * @return array
	 */
	private function download_config() {
		$can = Download::can_download();
		return array(
			'enabled' => $can,
			'url'     => $can ? admin_url( 'admin-post.php' ) : '',
			'action'  => Download::ACTION,
			'nonce'   => $can ? wp_create_nonce( Download::ACTION ) : '',
		);
	}

	/**
	 * Add a body class on folder-enabled screens.
	 *
	 * @param string $classes Space-separated classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( $this->screen_post_type ) {
			$classes .= ' tkf-has-folders';
		}
		return $classes;
	}

	/**
	 * Enqueue the folder sidebar on list screens.
	 *
	 * @return void
	 */
	public function enqueue_list_assets() {
		if ( ! $this->screen_post_type ) {
			return;
		}

		$post_type = $this->screen_post_type;
		$mode      = 'list';
		if ( 'attachment' === $post_type ) {
			$mode = get_user_option( 'media_library_mode', get_current_user_id() );
			$mode = $mode ? $mode : 'grid';
		}

		$deps = array( 'wp-api-fetch', 'wp-i18n', 'wp-dom-ready' );
		if ( 'grid' === $mode ) {
			wp_enqueue_media();
			$deps[] = 'tako-folders-media';
		}

		wp_enqueue_style( 'tako-folders', TAKO_FOLDERS_URL . 'assets/css/folders.css', array(), TAKO_FOLDERS_VERSION );
		wp_enqueue_script( 'tako-folders', TAKO_FOLDERS_URL . 'assets/js/folders.js', $deps, TAKO_FOLDERS_VERSION, true );
		wp_set_script_translations( 'tako-folders', 'tako-folders', TAKO_FOLDERS_DIR . 'languages' );

		$object = get_post_type_object( $post_type );

		wp_add_inline_script(
			'tako-folders',
			'window.takoFolders = ' . wp_json_encode(
				array(
					'postType'  => $post_type,
					'typeLabel' => 'attachment' === $post_type ? __( 'All media', 'tako-folders' ) : $object->labels->all_items,
					'mode'      => $mode,
					'current'   => $this->requested_folder(),
					'param'     => self::PARAM,
					'data'      => Taxonomy::tree( $post_type ),
					'download'  => 'attachment' === $post_type ? $this->download_config() : array( 'enabled' => false ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Enqueue the media modal folder filter wherever the media modal loads.
	 *
	 * @return void
	 */
	public function enqueue_media_assets() {
		if ( ! Taxonomy::is_enabled( 'attachment' ) || ! current_user_can( Taxonomy::capability( 'attachment' ) ) ) {
			return;
		}
		if ( wp_script_is( 'tako-folders-media', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_style( 'tako-folders', TAKO_FOLDERS_URL . 'assets/css/folders.css', array(), TAKO_FOLDERS_VERSION );
		wp_enqueue_script( 'tako-folders-media', TAKO_FOLDERS_URL . 'assets/js/media.js', array( 'media-views', 'wp-api-fetch', 'wp-i18n' ), TAKO_FOLDERS_VERSION, true );
		wp_set_script_translations( 'tako-folders-media', 'tako-folders', TAKO_FOLDERS_DIR . 'languages' );
		wp_add_inline_script(
			'tako-folders-media',
			'window.takoFoldersMedia = ' . wp_json_encode(
				array(
					'param'    => self::PARAM,
					'data'     => Taxonomy::tree( 'attachment' ),
					'download' => $this->download_config(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Filter list tables (edit.php, upload.php list mode) by folder.
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public function filter_list_query( $query ) {
		if ( ! $this->screen_post_type || ! $query->is_main_query() ) {
			return;
		}

		$clause = Taxonomy::tax_query( $this->screen_post_type, $this->requested_folder() );
		if ( ! $clause ) {
			return;
		}

		$tax_query   = (array) $query->get( 'tax_query' );
		$tax_query[] = $clause;
		$query->set( 'tax_query', $tax_query );
	}

	/**
	 * Filter media grid and media modal queries by folder.
	 *
	 * Core strips unknown keys from the query before this filter runs, so the
	 * folder value is read from the original request. Core has already checked
	 * the upload_files capability for this AJAX action.
	 *
	 * @param array $args WP_Query args.
	 * @return array
	 */
	public function filter_media_query( $args ) {
		if ( ! Taxonomy::is_enabled( 'attachment' ) ) {
			return $args;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filter on a core AJAX request.
		if ( ! isset( $_REQUEST['query'][ self::PARAM ] ) || ! is_scalar( $_REQUEST['query'][ self::PARAM ] ) ) {
			return $args;
		}
		$folder = (int) sanitize_text_field( wp_unslash( $_REQUEST['query'][ self::PARAM ] ) );
		// phpcs:enable

		$clause = Taxonomy::tax_query( 'attachment', $folder );
		if ( $clause ) {
			$args['tax_query']   = isset( $args['tax_query'] ) ? (array) $args['tax_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$args['tax_query'][] = $clause;
		}
		return $args;
	}

	/**
	 * Put a new upload into the folder that was open in the uploader.
	 *
	 * @param int $attachment_id New attachment ID.
	 * @return void
	 */
	public function assign_uploaded_attachment( $attachment_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
		if ( empty( $_REQUEST[ self::PARAM ] ) || empty( $_REQUEST['_wpnonce'] ) ) {
			return;
		}
		$nonce  = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );
		$folder = absint( $_REQUEST[ self::PARAM ] );
		// phpcs:enable

		if ( ! wp_verify_nonce( $nonce, 'media-form' ) || ! Taxonomy::is_enabled( 'attachment' ) ) {
			return;
		}
		if ( ! current_user_can( 'upload_files' ) || ! Taxonomy::folder_exists( $folder, 'attachment' ) ) {
			return;
		}

		Taxonomy::assign( array( (int) $attachment_id ), $folder, 'attachment' );
	}

	/**
	 * Keep the active folder when the list table filter or search form is submitted.
	 *
	 * @return void
	 */
	public function keep_folder_in_filter_form() {
		$folder = $this->requested_folder();
		if ( $this->screen_post_type && $folder ) {
			printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( self::PARAM ), (int) $folder );
		}
	}

	/**
	 * Add "Move to folder" bulk actions (keyboard-friendly alternative to drag and drop).
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public function bulk_actions( $actions ) {
		$tree    = Taxonomy::tree( $this->screen_post_type );
		$options = array( 'tkf_move_0' => esc_html__( 'Remove from folder', 'tako-folders' ) );

		foreach ( $this->flatten( $tree['folders'] ) as $folder ) {
			$options[ 'tkf_move_' . $folder['id'] ] = esc_html( str_repeat( '— ', $folder['depth'] ) . $folder['name'] );
		}

		if ( 'attachment' === $this->screen_post_type && Download::can_download() ) {
			$actions['tkf_download'] = esc_html__( 'Download as ZIP', 'tako-folders' );
		}

		$actions[ __( 'Move to folder', 'tako-folders' ) ] = $options;
		return $actions;
	}

	/**
	 * Handle a "Move to folder" bulk action. Core has verified the bulk nonce.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $action      Action name.
	 * @param int[]  $post_ids    Selected IDs.
	 * @return string
	 */
	public function handle_bulk_action( $redirect_to, $action, $post_ids ) {
		if ( 'tkf_download' === $action && 'attachment' === $this->screen_post_type ) {
			( new Download() )->send_ids( array_map( 'absint', (array) $post_ids ) ); // Exits.
		}

		if ( 0 !== strpos( (string) $action, 'tkf_move_' ) || ! $this->screen_post_type ) {
			return $redirect_to;
		}

		$post_type = $this->screen_post_type;
		$folder    = absint( substr( $action, strlen( 'tkf_move_' ) ) );

		if ( $folder && ! Taxonomy::folder_exists( $folder, $post_type ) ) {
			return $redirect_to;
		}

		$ids = array();
		foreach ( array_map( 'absint', (array) $post_ids ) as $id ) {
			if ( $id && get_post_type( $id ) === $post_type && current_user_can( 'edit_post', $id ) ) {
				$ids[] = $id;
			}
		}

		$moved = $ids ? Taxonomy::assign( $ids, $folder, $post_type ) : 0;
		return add_query_arg( 'tkf_moved', $moved, $redirect_to );
	}

	/**
	 * Confirmation notice after a bulk move.
	 *
	 * @return void
	 */
	public function bulk_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( ! $this->screen_post_type || ! isset( $_GET['tkf_moved'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$moved = absint( $_GET['tkf_moved'] );
		wp_admin_notice(
			esc_html(
				sprintf(
					/* translators: %d: number of moved items. */
					_n( '%d item moved.', '%d items moved.', $moved, 'tako-folders' ),
					$moved
				)
			),
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}

	/**
	 * Flatten folders into tree order with depth.
	 *
	 * @param array $folders Folder rows (id, name, parent).
	 * @param int   $parent_id Parent ID.
	 * @param int   $depth     Current depth.
	 * @return array
	 */
	private function flatten( array $folders, $parent_id = 0, $depth = 0 ) {
		$out = array();
		foreach ( $folders as $folder ) {
			if ( (int) $folder['parent'] === (int) $parent_id ) {
				$folder['depth'] = $depth;
				$out[]           = $folder;
				if ( $depth < 20 ) {
					$out = array_merge( $out, $this->flatten( $folders, $folder['id'], $depth + 1 ) );
				}
			}
		}
		return $out;
	}
}
