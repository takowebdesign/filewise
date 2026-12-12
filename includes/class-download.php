<?php
/**
 * Bulk download of media files as a ZIP archive.
 *
 * Entry points:
 *   - "Download as ZIP" bulk action in Media Library list view (core verifies the bulk nonce).
 *   - POST admin-post.php?action=tako_folders_download with ids[] or folder (own nonce),
 *     used by the media grid "Download" button and the folder sidebar.
 *
 * @package TakoFolders
 */

namespace TakoFolders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ZIP download handler.
 */
class Download {

	const ACTION = 'tako_folders_download';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_request' ) );
	}

	/**
	 * Whether the current user may download media in bulk.
	 *
	 * @return bool
	 */
	public static function can_download() {
		/**
		 * Filters the capability required to download media as a ZIP.
		 *
		 * @param string $cap Capability. Defaults to the media folder capability (Editors and up).
		 */
		$cap = (string) apply_filters( 'tako_folders_download_capability', Taxonomy::capability( 'attachment' ) );
		return class_exists( 'ZipArchive' ) && current_user_can( 'upload_files' ) && current_user_can( $cap );
	}

	/**
	 * Handle the admin-post request (selected IDs or a whole folder).
	 *
	 * @return void
	 */
	public function handle_request() {
		check_admin_referer( self::ACTION );

		if ( ! self::can_download() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to download these files.', 'tako-folders' ), 403 );
		}

		$folder = isset( $_POST['folder'] ) ? absint( $_POST['folder'] ) : 0;
		$ids    = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();

		if ( $folder ) {
			if ( ! Taxonomy::folder_exists( $folder, 'attachment' ) ) {
				wp_die( esc_html__( 'Folder not found.', 'tako-folders' ), 404 );
			}
			$files = $this->folder_files( $folder );
			$name  = get_term( $folder )->slug;
		} else {
			$files = $this->files_for_ids( $ids, '' );
			$name  = 'media';
		}

		$this->send( $files, $name );
	}

	/**
	 * Stream a ZIP of the given attachment IDs and exit (used by the list bulk action).
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return void
	 */
	public function send_ids( array $ids ) {
		if ( ! self::can_download() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to download these files.', 'tako-folders' ), 403 );
		}
		$this->send( $this->files_for_ids( $ids, '' ), 'media' );
	}

	/**
	 * Files of a folder and all its subfolders, keeping the folder structure.
	 *
	 * @param int $folder Root folder term ID.
	 * @return array<int,array{path:string,name:string}>
	 */
	private function folder_files( $folder ) {
		$taxonomy = Taxonomy::name( 'attachment' );
		$files    = array();
		$queue    = array( array( (int) $folder, '' ) );
		$guard    = 0;

		while ( $queue && $guard++ < 1000 ) {
			list( $term_id, $prefix ) = array_shift( $queue );

			$ids   = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'tax_query'      => array( Taxonomy::tax_query( 'attachment', $term_id ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				)
			);
			$files = array_merge( $files, $this->files_for_ids( $ids, $prefix ) );

			$children = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'parent'     => $term_id,
					'hide_empty' => false,
				)
			);
			if ( ! is_wp_error( $children ) ) {
				foreach ( $children as $child ) {
					$queue[] = array( (int) $child->term_id, $prefix . $this->clean_segment( wp_specialchars_decode( $child->name, ENT_QUOTES ) ) . '/' );
				}
			}
		}
		return $files;
	}

	/**
	 * Resolve attachment IDs to files on disk the user may read.
	 *
	 * @param int[]  $ids    Attachment IDs.
	 * @param string $prefix Path prefix inside the ZIP.
	 * @return array<int,array{path:string,name:string}>
	 */
	private function files_for_ids( array $ids, $prefix ) {
		$uploads = wp_get_upload_dir();
		$base    = realpath( $uploads['basedir'] );
		$files   = array();

		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			if ( 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			// Prefer the original upload over the "-scaled" copy WordPress makes of big images.
			$path = function_exists( 'wp_get_original_image_path' ) ? wp_get_original_image_path( $id ) : false;
			if ( ! $path || ! file_exists( $path ) ) {
				$path = get_attached_file( $id );
			}
			$real = $path ? realpath( $path ) : false;

			// Only files inside the uploads folder.
			if ( ! $real || ! $base || 0 !== strpos( $real, trailingslashit( $base ) ) || ! is_readable( $real ) ) {
				continue;
			}
			$files[] = array(
				'path' => $real,
				'name' => $prefix . wp_basename( $real ),
			);
		}
		return $files;
	}

	/**
	 * Make a folder name safe as a ZIP path segment.
	 *
	 * @param string $name Folder name.
	 * @return string
	 */
	private function clean_segment( $name ) {
		$name = trim( str_replace( array( '/', '\\', ':', '*', '?', '"', '<', '>', '|' ), '-', $name ), ". \t\n\r\0\x0B" );
		return '' === $name ? 'folder' : $name;
	}

	/**
	 * Build the ZIP in a temp file, stream it and exit.
	 *
	 * @param array  $files Files (path, name).
	 * @param string $name  Download base name.
	 * @return void
	 */
	private function send( array $files, $name ) {
		if ( ! $files ) {
			wp_die( esc_html__( 'There are no files to download.', 'tako-folders' ), '', array( 'back_link' => true ) );
		}

		/**
		 * Filters the maximum total size of a ZIP download, in bytes.
		 *
		 * @param int $max Default 1 GB.
		 */
		$max   = (int) apply_filters( 'tako_folders_download_max_bytes', GB_IN_BYTES );
		$total = 0;
		foreach ( $files as $file ) {
			$total += (int) filesize( $file['path'] );
		}
		if ( $total > $max ) {
			wp_die(
				esc_html(
					sprintf(
						/* translators: 1: selected size, 2: size limit. */
						__( 'The selected files are too large to download at once (%1$s, limit %2$s). Please select fewer files.', 'tako-folders' ),
						size_format( $total ),
						size_format( $max )
					)
				),
				'',
				array( 'back_link' => true )
			);
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		$tmp = wp_tempnam( 'tako-folders.zip' );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $tmp, \ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $tmp );
			wp_die( esc_html__( 'Could not create the ZIP file.', 'tako-folders' ) );
		}

		$used = array();
		foreach ( $files as $file ) {
			$entry = $file['name'];
			// Avoid duplicate names: photo.jpg, photo-2.jpg, ...
			$n = 1;
			while ( isset( $used[ strtolower( $entry ) ] ) ) {
				++$n;
				$info  = pathinfo( $file['name'] );
				$dir   = ( isset( $info['dirname'] ) && '.' !== $info['dirname'] ) ? $info['dirname'] . '/' : '';
				$ext   = isset( $info['extension'] ) ? '.' . $info['extension'] : '';
				$entry = $dir . $info['filename'] . '-' . $n . $ext;
			}
			$used[ strtolower( $entry ) ] = true;
			$zip->addFile( $file['path'], $entry );
		}
		$zip->close();

		$filename = sanitize_file_name( $name . '-' . wp_date( 'Y-m-d-His' ) . '.zip' );

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		header( 'X-Content-Type-Options: nosniff' );

		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $tmp );
		exit;
	}
}
