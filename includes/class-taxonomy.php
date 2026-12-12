<?php
/**
 * Folder taxonomies and folder data helpers.
 *
 * Each enabled post type gets its own private, hierarchical taxonomy so that
 * media folders, post folders and page folders stay separate.
 *
 * @package TakoFolders
 */

namespace TakoFolders;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Folder taxonomy registration and queries.
 */
class Taxonomy {

	/**
	 * Taxonomy name for a post type (max 32 characters).
	 *
	 * @param string $post_type Post type name.
	 * @return string
	 */
	public static function name( $post_type ) {
		$name = 'tkf_folder_' . $post_type;
		if ( strlen( $name ) > 32 ) {
			$name = 'tkf_f_' . substr( md5( $post_type ), 0, 20 );
		}
		return $name;
	}

	/**
	 * Whether folders are enabled for a post type.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public static function is_enabled( $post_type ) {
		return is_string( $post_type ) && in_array( $post_type, Settings::enabled_post_types(), true ) && post_type_exists( $post_type );
	}

	/**
	 * Capability needed to manage folders of a post type.
	 *
	 * @param string $post_type Post type name.
	 * @return string
	 */
	public static function capability( $post_type ) {
		// Editors and administrators by default: folders are shared by everyone.
		if ( 'attachment' === $post_type ) {
			$cap = 'edit_others_posts';
		} else {
			$object = get_post_type_object( $post_type );
			$cap    = $object ? $object->cap->edit_others_posts : 'edit_others_posts';
		}

		/**
		 * Filters the capability required to create, rename, move and delete folders.
		 *
		 * @param string $cap       Capability.
		 * @param string $post_type Post type name.
		 */
		return (string) apply_filters( 'tako_folders_capability', $cap, $post_type );
	}

	/**
	 * Register one private taxonomy per enabled post type.
	 *
	 * @return void
	 */
	public static function register() {
		foreach ( Settings::enabled_post_types() as $post_type ) {
			if ( ! post_type_exists( $post_type ) ) {
				continue;
			}
			$cap = self::capability( $post_type );

			register_taxonomy(
				self::name( $post_type ),
				$post_type,
				array(
					'labels'                => array(
						'name'          => __( 'Folders', 'tako-folders' ),
						'singular_name' => __( 'Folder', 'tako-folders' ),
					),
					'public'                => false,
					'publicly_queryable'    => false,
					'hierarchical'          => true,
					'show_ui'               => false,
					'show_in_menu'          => false,
					'show_in_nav_menus'     => false,
					'show_in_rest'          => false,
					'show_tagcloud'         => false,
					'show_admin_column'     => false,
					'query_var'             => false,
					'rewrite'               => false,
					'update_count_callback' => '_update_generic_term_count',
					'capabilities'          => array(
						'manage_terms' => $cap,
						'edit_terms'   => $cap,
						'delete_terms' => $cap,
						'assign_terms' => $cap,
					),
				)
			);
		}
	}

	/**
	 * Flat list of folders with item counts, sorted by name.
	 *
	 * @param string $post_type Post type name.
	 * @return array{folders: array<int,array>, total: int, uncategorized: int}
	 */
	public static function tree( $post_type ) {
		global $wpdb;

		$taxonomy = self::name( $post_type );
		$terms    = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}

		// Item counts per folder, ignoring trashed and auto-draft items.
		// Aggregate counts are not available through the API, so query directly.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, COUNT(DISTINCT p.ID) AS items
				FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s AND p.post_type = %s AND p.post_status NOT IN ('trash', 'auto-draft')
				GROUP BY tt.term_id",
				$taxonomy,
				$post_type
			)
		);

		$assigned = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID)
				FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s AND p.post_type = %s AND p.post_status NOT IN ('trash', 'auto-draft')",
				$taxonomy,
				$post_type
			)
		);

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('trash', 'auto-draft')",
				$post_type
			)
		);
		// phpcs:enable

		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row->term_id ] = (int) $row->items;
		}

		$folders = array();
		foreach ( $terms as $term ) {
			$folders[] = array(
				'id'     => (int) $term->term_id,
				'name'   => wp_specialchars_decode( $term->name, ENT_QUOTES ),
				'parent' => (int) $term->parent,
				'count'  => isset( $counts[ $term->term_id ] ) ? $counts[ $term->term_id ] : 0,
			);
		}

		return array(
			'folders'       => $folders,
			'total'         => $total,
			'uncategorized' => max( 0, $total - $assigned ),
		);
	}

	/**
	 * Build a tax_query clause for a folder filter value.
	 *
	 * @param string $post_type Post type name.
	 * @param int    $folder    Folder term ID, or -1 for items without a folder.
	 * @return array|null
	 */
	public static function tax_query( $post_type, $folder ) {
		$folder = (int) $folder;
		if ( -1 === $folder ) {
			return array(
				'taxonomy' => self::name( $post_type ),
				'operator' => 'NOT EXISTS',
			);
		}
		if ( $folder > 0 ) {
			return array(
				'taxonomy'         => self::name( $post_type ),
				'field'            => 'term_id',
				'terms'            => array( $folder ),
				'include_children' => false,
			);
		}
		return null;
	}

	/**
	 * Whether a folder ID belongs to a post type's taxonomy.
	 *
	 * @param int    $folder    Folder term ID.
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public static function folder_exists( $folder, $post_type ) {
		$term = get_term( (int) $folder, self::name( $post_type ) );
		return $term instanceof \WP_Term;
	}

	/**
	 * Put items into a folder (each item lives in at most one folder).
	 *
	 * @param int[]  $ids       Post IDs. Callers must check permissions first.
	 * @param int    $folder    Folder term ID, or 0 to remove from all folders.
	 * @param string $post_type Post type name.
	 * @return int Number of items moved.
	 */
	public static function assign( array $ids, $folder, $post_type ) {
		$taxonomy = self::name( $post_type );
		$folder   = (int) $folder;
		$moved    = 0;

		foreach ( $ids as $id ) {
			$result = wp_set_object_terms( (int) $id, $folder > 0 ? array( $folder ) : array(), $taxonomy, false );
			if ( ! is_wp_error( $result ) ) {
				++$moved;
			}
		}

		/**
		 * Fires after items have been moved into a folder.
		 *
		 * @param int[]  $ids       Post IDs.
		 * @param int    $folder    Folder term ID, 0 when removed from folders.
		 * @param string $post_type Post type name.
		 */
		do_action( 'tako_folders_items_moved', $ids, $folder, $post_type );

		return $moved;
	}
}
