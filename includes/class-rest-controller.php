<?php
/**
 * REST API endpoints used by the folder sidebar.
 *
 * Routes (namespace tako-folders/v1):
 *   GET    /folders/{post_type}            Folder list with counts.
 *   POST   /folders/{post_type}            Create a folder.
 *   POST   /folders/{post_type}/{id}       Rename or move a folder.
 *   DELETE /folders/{post_type}/{id}       Delete a folder (items are kept).
 *   POST   /folders/{post_type}/assign     Move items into a folder.
 *
 * @package TakoFolders
 */

namespace TakoFolders;

use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller.
 */
class Rest_Controller {

	const NAMESPACE_V1 = 'tako-folders/v1';

	/**
	 * Maximum items moved per request.
	 */
	const MAX_ITEMS = 500;

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$post_type_arg = array(
			'type'              => 'string',
			'required'          => true,
			'sanitize_callback' => 'sanitize_key',
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/folders/(?P<post_type>[a-z0-9_-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_folders' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array( 'post_type' => $post_type_arg ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_folder' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'post_type' => $post_type_arg,
						'name'      => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'parent'    => array(
							'type'    => 'integer',
							'default' => 0,
							'minimum' => 0,
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/folders/(?P<post_type>[a-z0-9_-]+)/assign',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'assign_items' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'post_type' => $post_type_arg,
					'folder'    => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 0,
					),
					'ids'       => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'minItems' => 1,
						'maxItems' => self::MAX_ITEMS,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/folders/(?P<post_type>[a-z0-9_-]+)/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_folder' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'post_type' => $post_type_arg,
						'id'        => array(
							'type'     => 'integer',
							'required' => true,
						),
						'name'      => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'parent'    => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_folder' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'post_type' => $post_type_arg,
						'id'        => array(
							'type'     => 'integer',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Permission check shared by every route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_manage( WP_REST_Request $request ) {
		$post_type = (string) $request['post_type'];

		if ( ! Taxonomy::is_enabled( $post_type ) ) {
			return new WP_Error( 'tako_folders_disabled', __( 'Folders are not enabled for this content type.', 'tako-folders' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( Taxonomy::capability( $post_type ) ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to manage these folders.', 'tako-folders' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return true;
	}

	/**
	 * GET folder list.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_folders( WP_REST_Request $request ) {
		return rest_ensure_response( Taxonomy::tree( (string) $request['post_type'] ) );
	}

	/**
	 * POST create folder.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_folder( WP_REST_Request $request ) {
		$post_type = (string) $request['post_type'];
		$name      = trim( (string) $request['name'] );
		$parent    = (int) $request['parent'];

		if ( '' === $name ) {
			return new WP_Error( 'tako_folders_empty_name', __( 'Please enter a folder name.', 'tako-folders' ), array( 'status' => 400 ) );
		}
		if ( $parent && ! Taxonomy::folder_exists( $parent, $post_type ) ) {
			return new WP_Error( 'tako_folders_invalid_parent', __( 'The parent folder does not exist.', 'tako-folders' ), array( 'status' => 400 ) );
		}

		$result = wp_insert_term( $name, Taxonomy::name( $post_type ), array( 'parent' => $parent ) );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}

		return rest_ensure_response(
			array(
				'id'   => (int) $result['term_id'],
				'tree' => Taxonomy::tree( $post_type ),
			)
		);
	}

	/**
	 * Rename and/or move a folder.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_folder( WP_REST_Request $request ) {
		$post_type = (string) $request['post_type'];
		$taxonomy  = Taxonomy::name( $post_type );
		$id        = (int) $request['id'];

		if ( ! Taxonomy::folder_exists( $id, $post_type ) ) {
			return new WP_Error( 'tako_folders_not_found', __( 'Folder not found.', 'tako-folders' ), array( 'status' => 404 ) );
		}

		$args = array();

		if ( null !== $request['name'] ) {
			$name = trim( (string) $request['name'] );
			if ( '' === $name ) {
				return new WP_Error( 'tako_folders_empty_name', __( 'Please enter a folder name.', 'tako-folders' ), array( 'status' => 400 ) );
			}
			$args['name'] = $name;
		}

		if ( null !== $request['parent'] ) {
			$parent = (int) $request['parent'];
			if ( $parent ) {
				if ( ! Taxonomy::folder_exists( $parent, $post_type ) ) {
					return new WP_Error( 'tako_folders_invalid_parent', __( 'The parent folder does not exist.', 'tako-folders' ), array( 'status' => 400 ) );
				}
				// A folder cannot be moved into itself or one of its own subfolders.
				if ( $parent === $id || in_array( $id, get_ancestors( $parent, $taxonomy, 'taxonomy' ), true ) ) {
					return new WP_Error( 'tako_folders_invalid_parent', __( 'A folder cannot be moved into itself.', 'tako-folders' ), array( 'status' => 400 ) );
				}
			}
			$args['parent'] = $parent;
		}

		if ( $args ) {
			$result = wp_update_term( $id, $taxonomy, $args );
			if ( is_wp_error( $result ) ) {
				$result->add_data( array( 'status' => 400 ) );
				return $result;
			}
		}

		return rest_ensure_response( array( 'tree' => Taxonomy::tree( $post_type ) ) );
	}

	/**
	 * Delete a folder. Its subfolders move up one level; its items become uncategorized.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function delete_folder( WP_REST_Request $request ) {
		$post_type = (string) $request['post_type'];
		$id        = (int) $request['id'];

		if ( ! Taxonomy::folder_exists( $id, $post_type ) ) {
			return new WP_Error( 'tako_folders_not_found', __( 'Folder not found.', 'tako-folders' ), array( 'status' => 404 ) );
		}

		$result = wp_delete_term( $id, Taxonomy::name( $post_type ) );
		if ( is_wp_error( $result ) || ! $result ) {
			return new WP_Error( 'tako_folders_delete_failed', __( 'The folder could not be deleted.', 'tako-folders' ), array( 'status' => 500 ) );
		}

		return rest_ensure_response( array( 'tree' => Taxonomy::tree( $post_type ) ) );
	}

	/**
	 * Move items into a folder (folder 0 removes them from any folder).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function assign_items( WP_REST_Request $request ) {
		$post_type = (string) $request['post_type'];
		$folder    = (int) $request['folder'];

		if ( $folder && ! Taxonomy::folder_exists( $folder, $post_type ) ) {
			return new WP_Error( 'tako_folders_not_found', __( 'Folder not found.', 'tako-folders' ), array( 'status' => 404 ) );
		}

		$allowed = array();
		$skipped = 0;
		foreach ( array_unique( array_map( 'absint', (array) $request['ids'] ) ) as $id ) {
			// Each item must be of this post type and editable by the current user.
			if ( $id && get_post_type( $id ) === $post_type && current_user_can( 'edit_post', $id ) ) {
				$allowed[] = $id;
			} else {
				++$skipped;
			}
		}

		$moved = $allowed ? Taxonomy::assign( $allowed, $folder, $post_type ) : 0;

		return rest_ensure_response(
			array(
				'moved'   => $moved,
				'skipped' => $skipped,
				'tree'    => Taxonomy::tree( $post_type ),
			)
		);
	}
}
