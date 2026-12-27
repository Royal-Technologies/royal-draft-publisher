<?php
/**
 * REST route registration, ping, terms, slug checks, and media upload.
 *
 * @package RoyalPublisher
 */

defined( 'ABSPATH' ) || exit;

trait Royal_Publisher_Routes {

	/* ---------------------------------------------------------------------
	 * Routes
	 * ------------------------------------------------------------------- */

	public static function register_routes() {
		$auth = array( __CLASS__, 'authenticate' );

		register_rest_route( RPUB_NAMESPACE, '/ping', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'route_ping' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RPUB_NAMESPACE, '/categories', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'route_categories' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RPUB_NAMESPACE, '/terms', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'route_create_term' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RPUB_NAMESPACE, '/items', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'route_items' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RPUB_NAMESPACE, '/check-slug', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'route_check_slug' ),
			'permission_callback' => $auth,
			'args'                => array(
				'slug' => array( 'required' => true, 'type' => 'string' ),
			),
		) );
		register_rest_route( RPUB_NAMESPACE, '/media', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'route_create_media' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RPUB_NAMESPACE, '/posts', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'route_create_post' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RPUB_NAMESPACE, '/posts/(?P<id>\d+)', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'route_get_post' ),
				'permission_callback' => $auth,
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'route_update_post' ),
				'permission_callback' => $auth,
			),
		) );
		register_rest_route( RPUB_NAMESPACE, '/menus', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'route_menus' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RPUB_NAMESPACE, '/menus/(?P<menu_id>\d+)/items', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'route_menu_items' ),
				'permission_callback' => $auth,
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'route_create_menu_item' ),
				'permission_callback' => $auth,
			),
		) );
		register_rest_route( RPUB_NAMESPACE, '/menus/(?P<menu_id>\d+)/items/(?P<item_id>\d+)', array(
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'route_update_menu_item' ),
				'permission_callback' => $auth,
			),
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'route_delete_menu_item' ),
				'permission_callback' => $auth,
			),
		) );
		register_rest_route( RPUB_NAMESPACE, '/menus/(?P<menu_id>\d+)/items/(?P<item_id>\d+)/delete', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'route_delete_menu_item' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RPUB_NAMESPACE, '/taxonomies/(?P<taxonomy>[a-zA-Z0-9_-]+)/terms', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'route_taxonomy_terms' ),
				'permission_callback' => $auth,
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'route_create_taxonomy_term' ),
				'permission_callback' => $auth,
			),
		) );
		register_rest_route( RPUB_NAMESPACE, '/elementor/widgets', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'route_elementor_widgets' ),
			'permission_callback' => $auth,
		) );
	}

	private static function ok( $data, $status = 200 ) {
		return new WP_REST_Response( array( 'success' => true, 'data' => $data ), $status );
	}

	private static function error( $code, $message, $status = 400, $extra = array() ) {
		return new WP_Error( $code, $message, array_merge( array( 'status' => $status ), $extra ) );
	}

	private static function seo_plugin() {
		if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
			return 'rank-math';
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		return 'none';
	}

	public static function route_ping( $request ) {
		$settings           = self::settings();
		$author             = get_user_by( 'id', (int) $settings['author_id'] );
		$allowed_post_types   = self::active_allowed_post_types( $settings );
		$post_type            = self::default_post_type( $settings );
		$allowed_statuses     = self::active_allowed_statuses( $settings );
		$default_status       = self::default_post_status( $settings );
		$post_mode            = self::derive_post_mode( $allowed_statuses );
		$allow_create         = ! empty( $settings['allow_create'] );
		$allow_edit           = ! empty( $settings['allow_edit'] );
		$allow_edit_published = $allow_edit && ! empty( $settings['allow_edit_published'] );
		$candidate            = self::settings_schedule_candidate( $settings );
		$rate_limit           = self::rate_limit_status( $settings );

		return self::ok( array(
			'plugin'               => 'royal-publisher',
			'version'              => RPUB_VERSION,
			'site_name'            => get_bloginfo( 'name' ),
			'site_url'             => home_url( '/' ),
			'author_id'            => $author ? $author->ID : 0,
			'author_name'          => $author ? $author->display_name : '',
			'post_type'            => $post_type,
			'post_type_label'      => self::post_type_label( $post_type ),
			'allowed_post_types'   => $allowed_post_types,
			'post_types'           => self::ping_post_types_payload( $allowed_post_types ),
			'post_type_available'  => ! empty( $allowed_post_types ),
			'supports_categories'  => self::post_type_supports_taxonomy( $post_type, 'category' ),
			'supports_tags'        => self::post_type_supports_taxonomy( $post_type, 'post_tag' ),
			'draft_only'           => ( array( 'draft' ) === $allowed_statuses ),
			'post_mode'            => $post_mode,
			'allowed_statuses'     => $allowed_statuses,
			'default_status'       => $default_status,
			'allow_create'         => $allow_create,
			'allow_edit'           => $allow_edit,
			'allow_edit_published' => $allow_edit_published,
			'allowed_taxonomies'      => self::active_allowed_taxonomies( $settings, ! empty( $allowed_post_types ) ? $allowed_post_types : array( $post_type ) ),
			'allowed_read_meta_keys'  => self::active_readable_meta_keys( $settings ),
			'allowed_write_meta_keys' => self::active_writable_meta_keys( $settings ),
			'meta_max_length'         => self::sanitize_meta_max_length( $settings['meta_max_length'] ),
			'auto_create_terms'       => ! empty( $settings['auto_create_terms'] ),
			'allow_raw_html'          => ! empty( $settings['allow_raw_html'] ),
			'raw_html_active'         => self::raw_html_active( $settings ),
			'relax_featured_filename' => ! empty( $settings['relax_featured_filename'] ),
			'allow_page_template'     => ! empty( $settings['allow_page_template'] ),
			'menu_management'         => ! empty( $settings['allow_menu_management'] ),
			'allow_menu_management'   => ! empty( $settings['allow_menu_management'] ),
			'allowed_menus'           => ! empty( $settings['allow_menu_management'] ) ? self::menus_list_payload() : array(),
			'allowed_menu_locations'  => ! empty( $settings['allow_menu_management'] ) ? array_keys( get_registered_nav_menus() ) : array(),
			'allow_taxonomy_management'  => ! empty( $settings['allow_taxonomy_management'] ),
			'allowed_managed_taxonomies' => ! empty( $settings['allow_taxonomy_management'] ) ? self::active_allowed_managed_taxonomies( $settings ) : array(),
			'allow_elementor_discovery'  => ! empty( $settings['allow_elementor_discovery'] ),
			'elementor_active'           => self::is_elementor_active(),
			'schedule_enabled'        => ! empty( $settings['schedule_enabled'] ),
			'schedule_next'        => $candidate ? $candidate['post_date'] : '',
			'site_timezone'        => wp_timezone_string(),
			'seo_plugin'           => self::seo_plugin(),
			'max_image_mb'         => (int) $settings['max_image_mb'],
			'rate_limit_per_hour'  => (int) $rate_limit['limit'],
			'rate_limit_used'      => (int) $rate_limit['used'],
			'rate_limit_remaining' => (int) $rate_limit['remaining'],
			'retry_after_seconds'  => (int) $rate_limit['retry_after_seconds'],
			'key_prefix'           => $settings['key_prefix'],
		) );
	}

	public static function route_categories( $request ) {
		$terms = get_categories( array( 'hide_empty' => false, 'number' => 200 ) );
		$out   = array();
		foreach ( $terms as $term ) {
			$out[] = array(
				'id'     => $term->term_id,
				'name'   => $term->name,
				'slug'   => $term->slug,
				'parent' => $term->parent,
				'count'  => $term->count,
			);
		}
		return self::ok( array( 'categories' => $out ) );
	}

	public static function route_create_term( $request ) {
		$settings = self::settings();
		if ( empty( $settings['auto_create_terms'] ) ) {
			return self::error(
				'rpub_term_create_disabled',
				__( 'Creating new taxonomy terms via the API is disabled in plugin settings.', 'royal-publisher' ),
				403
			);
		}

		$raw_taxonomy = $request->get_param( 'taxonomy' );
		$taxonomy     = ( null === $raw_taxonomy || '' === $raw_taxonomy ) ? 'category' : ( is_string( $raw_taxonomy ) ? sanitize_key( $raw_taxonomy ) : '' );
		if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			return self::error( 'rpub_taxonomy_not_found', __( 'Provide a valid registered taxonomy slug.', 'royal-publisher' ), 422 );
		}

		$allowed_post_types = self::active_allowed_post_types( $settings );
		if ( in_array( $taxonomy, array( 'category', 'post_tag' ), true ) ) {
			$supported = false;
			foreach ( $allowed_post_types as $pt ) {
				if ( self::post_type_supports_taxonomy( $pt, $taxonomy ) ) {
					$supported = true;
					break;
				}
			}
			if ( ! $supported ) {
				return self::error(
					'rpub_taxonomy_not_supported',
					sprintf(
						/* translators: %s: taxonomy slug. */
						__( 'None of the enabled post types support the "%s" taxonomy.', 'royal-publisher' ),
						$taxonomy
					),
					422,
					array( 'taxonomy' => $taxonomy )
				);
			}
		} else {
			$saved_raw = self::saved_allowed_taxonomies( isset( $settings['allowed_taxonomies'] ) ? $settings['allowed_taxonomies'] : array() );
			$active    = self::active_allowed_taxonomies( $settings, $allowed_post_types );
			if ( ! in_array( $taxonomy, $active, true ) ) {
				return self::taxonomy_access_error( $taxonomy, $saved_raw, $active );
			}
		}

		$name = sanitize_text_field( self::str_param( $request, 'name' ) );
		if ( '' === $name || mb_strlen( $name ) > 200 ) {
			return self::error( 'rpub_invalid_term_name', __( 'A term name of 1-200 characters is required.', 'royal-publisher' ), 422 );
		}

		$raw_slug = self::str_param( $request, 'slug' );
		$slug     = '' !== $raw_slug ? sanitize_title( $raw_slug ) : sanitize_title( $name );
		if ( '' === $slug ) {
			return self::error( 'rpub_invalid_term_slug', __( 'Provide a valid term slug.', 'royal-publisher' ), 422 );
		}

		$existing = get_term_by( 'slug', $slug, $taxonomy );
		if ( $existing && ! is_wp_error( $existing ) ) {
			return self::ok(
				array(
					'term'    => array(
						'id'       => (int) $existing->term_id,
						'taxonomy' => $taxonomy,
						'name'     => $existing->name,
						'slug'     => $existing->slug,
						'parent'   => (int) $existing->parent,
						'count'    => (int) $existing->count,
					),
					'created' => false,
				)
			);
		}

		$args = array( 'slug' => $slug );
		$desc = sanitize_textarea_field( self::str_param( $request, 'description' ) );
		if ( '' !== $desc ) {
			if ( mb_strlen( $desc ) > 1000 ) {
				return self::error( 'rpub_invalid_term_description', __( 'Term description must be 1,000 characters or fewer.', 'royal-publisher' ), 422 );
			}
			$args['description'] = $desc;
		}

		$raw_parent = $request->get_param( 'parent' );
		if ( null !== $raw_parent && '' !== $raw_parent && 0 !== $raw_parent && '0' !== $raw_parent ) {
			if ( ! is_taxonomy_hierarchical( $taxonomy ) ) {
				return self::error( 'rpub_parent_not_supported', __( 'Only hierarchical taxonomies support a parent term.', 'royal-publisher' ), 422 );
			}
			$parent_term = false;
			if ( is_numeric( $raw_parent ) ) {
				$parent_term = get_term( absint( $raw_parent ), $taxonomy );
			} elseif ( is_string( $raw_parent ) ) {
				$parent_term = get_term_by( 'slug', sanitize_title( $raw_parent ), $taxonomy );
			}
			if ( ! $parent_term || is_wp_error( $parent_term ) ) {
				return self::error( 'rpub_parent_not_found', __( 'The specified parent term does not exist in this taxonomy.', 'royal-publisher' ), 422 );
			}
			$args['parent'] = (int) $parent_term->term_id;
		}

		$inserted = wp_insert_term( wp_slash( $name ), $taxonomy, wp_slash( $args ) );
		if ( is_wp_error( $inserted ) ) {
			return self::error(
				'rpub_term_create_failed',
				$inserted->get_error_message(),
				422,
				array( 'taxonomy' => $taxonomy )
			);
		}

		$term_id = (int) $inserted['term_id'];
		$term    = get_term( $term_id, $taxonomy );
		self::log( 'create_term', 'success', $term_id, $taxonomy . ':' . $slug );

		return self::ok(
			array(
				'term'    => array(
					'id'       => $term_id,
					'taxonomy' => $taxonomy,
					'name'     => $term && ! is_wp_error( $term ) ? $term->name : $name,
					'slug'     => $term && ! is_wp_error( $term ) ? $term->slug : $slug,
					'parent'   => $term && ! is_wp_error( $term ) ? (int) $term->parent : ( isset( $args['parent'] ) ? (int) $args['parent'] : 0 ),
					'count'    => $term && ! is_wp_error( $term ) ? (int) $term->count : 0,
				),
				'created' => true,
			),
			201
		);
	}

	private static function find_posts_by_slug( $slug, $exclude_id = 0, $post_type = null ) {
		if ( null === $post_type ) {
			$post_type = self::default_post_type( self::settings() );
		}
		$posts = get_posts( array(
			'post_type'      => $post_type,
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'name'           => $slug,
			'posts_per_page' => 10,
			'post__not_in'   => $exclude_id ? array( (int) $exclude_id ) : array(),
		) );
		return $posts;
	}

	public static function route_check_slug( $request ) {
		$settings = self::settings();
		$allowed  = self::active_allowed_post_types( $settings );
		if ( empty( $allowed ) ) {
			return self::post_type_unavailable_error( self::configured_post_type( $settings ) );
		}
		if ( null !== $request->get_param( 'post_type' ) ) {
			$resolved = self::resolve_request_post_type( $request, $settings );
			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}
			$target_types  = array( $resolved );
			$response_type = $resolved;
		} else {
			$target_types  = $allowed;
			$response_type = self::default_post_type( $settings );
		}
		$slug = sanitize_title( self::str_param( $request, 'slug' ) );
		if ( '' === $slug ) {
			return self::error( 'rpub_invalid_slug', __( 'A valid slug is required.', 'royal-publisher' ), 422 );
		}
		$found = array();
		foreach ( self::find_posts_by_slug( $slug, 0, $target_types ) as $post ) {
			$found[] = array(
				'id'        => $post->ID,
				'post_type' => $post->post_type,
				'title'     => $post->post_title,
				'status'    => $post->post_status,
				'slug'      => $post->post_name,
				'link'      => get_permalink( $post ),
			);
		}
		$page = get_page_by_path( $slug, OBJECT, 'page' );
		return self::ok( array(
			'slug'               => $slug,
			'post_type'          => $response_type,
			'checked_post_types' => $target_types,
			'exists'             => ! empty( $found ),
			'posts'              => $found,
			'page_exists'        => (bool) $page,
		) );
	}

	/* ---------------------------------------------------------------------
	 * Media upload
	 * ------------------------------------------------------------------- */

	private static function valid_request_id( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9_-]{8,128}$/', $value );
	}

	private static function find_by_request_id( $request_id, $post_type ) {
		$statuses = ( 'attachment' === $post_type )
			? array( 'inherit' )
			: array( 'draft', 'pending', 'publish', 'future', 'private' );
		$posts = get_posts( array(
			'post_type'      => $post_type,
			'post_status'    => $statuses,
			'posts_per_page' => 1,
			'meta_key'       => '_rpub_client_request_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small lookup by unique request ID.
			'meta_value'     => $request_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small lookup by unique request ID.
		) );
		return $posts ? $posts[0] : null;
	}

	private static function media_summary( $attachment_id ) {
		$file = get_attached_file( $attachment_id );
		$meta = wp_get_attachment_metadata( $attachment_id );
		return array(
			'id'       => (int) $attachment_id,
			'url'      => wp_get_attachment_url( $attachment_id ),
			'filename' => $file ? basename( $file ) : '',
			'alt_text' => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'title'    => get_the_title( $attachment_id ),
			'width'    => isset( $meta['width'] ) ? (int) $meta['width'] : 0,
			'height'   => isset( $meta['height'] ) ? (int) $meta['height'] : 0,
			'mime'     => get_post_mime_type( $attachment_id ),
		);
	}

	public static function route_create_media( $request ) {
		$settings   = self::settings();
		$request_id = self::str_param( $request, 'client_request_id' );
		if ( '' !== $request_id ) {
			if ( ! self::valid_request_id( $request_id ) ) {
				return self::error( 'rpub_invalid_request_id', __( 'client_request_id must be 8-128 letters, numbers, dashes or underscores.', 'royal-publisher' ), 422 );
			}
			$existing = self::find_by_request_id( $request_id, 'attachment' );
			if ( $existing ) {
				return self::ok( array( 'media' => self::media_summary( $existing->ID ), 'idempotent' => true ) );
			}
		}

		$files = $request->get_file_params();
		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return self::error( 'rpub_no_file', __( 'No image file was uploaded. Send it as multipart field "file".', 'royal-publisher' ), 422 );
		}
		$file = $files['file'];
		if ( ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return self::error( 'rpub_upload_error', __( 'The upload failed on the server.', 'royal-publisher' ), 422 );
		}

		$filename = isset( $file['name'] ) && is_string( $file['name'] ) ? $file['name'] : '';
		if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9_-]*\.(jpg|jpeg|png|webp)$/', $filename ) ) {
			return self::error( 'rpub_invalid_filename', __( 'Filename must be lowercase letters, numbers, dashes or underscores, ending in .jpg, .jpeg, .png or .webp.', 'royal-publisher' ), 422 );
		}

		$max_bytes = (int) $settings['max_image_mb'] * MB_IN_BYTES;
		if ( empty( $file['size'] ) || (int) $file['size'] > $max_bytes ) {
			return self::error(
				'rpub_file_too_large',
				sprintf(
					/* translators: %d: maximum size in MB. */
					__( 'Image exceeds the %d MB limit.', 'royal-publisher' ),
					(int) $settings['max_image_mb']
				),
				422
			);
		}

		$allowed_mimes = array(
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'webp'     => 'image/webp',
		);
		$check = wp_check_filetype_and_ext( $file['tmp_name'], $filename, $allowed_mimes );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) || false === @getimagesize( $file['tmp_name'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid image is handled as a validation error.
			return self::error( 'rpub_invalid_image', __( 'The uploaded file is not a valid JPG, PNG or WebP image.', 'royal-publisher' ), 422 );
		}

		// Never silently rename: an existing attachment with the same filename is a conflict.
		global $wpdb;
		$like_suffix = '%/' . $wpdb->esc_like( $filename );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- exact attachment filename conflict check.
		$same_name_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.post_id
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_wp_attached_file'
				AND ( pm.meta_value = %s OR pm.meta_value LIKE %s )
				AND p.post_type = 'attachment'
				AND p.post_status != 'trash'
				LIMIT 20",
				$filename,
				$like_suffix
			)
		);
		foreach ( $same_name_ids as $existing_id ) {
			$existing_id = (int) $existing_id;
			$attached    = get_attached_file( $existing_id );
			if ( $attached && basename( $attached ) === $filename ) {
				self::log( 'upload_media', 'filename_conflict', $existing_id, $filename );
				return self::error(
					'rpub_filename_conflict',
					__( 'An image with this exact filename already exists.', 'royal-publisher' ),
					409,
					array( 'media' => self::media_summary( $existing_id ) )
				);
			}
		}

		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return self::error( 'rpub_upload_dir_error', __( 'The uploads directory is not available.', 'royal-publisher' ), 500 );
		}
		if ( file_exists( trailingslashit( $uploads['path'] ) . $filename ) ) {
			return self::error( 'rpub_filename_conflict', __( 'A file with this exact filename already exists in the uploads folder.', 'royal-publisher' ), 409 );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		// Keep the exact filename: no "-scaled" rename for large images.
		add_filter( 'big_image_size_threshold', '__return_false' );
		$moved = wp_handle_upload( $file, array(
			'test_form'                => false,
			'mimes'                    => $allowed_mimes,
			'unique_filename_callback' => function () use ( $filename ) {
				return $filename;
			},
		) );

		if ( ! is_array( $moved ) || ! empty( $moved['error'] ) || empty( $moved['file'] ) ) {
			remove_filter( 'big_image_size_threshold', '__return_false' );
			return self::error( 'rpub_upload_error', __( 'The image could not be saved.', 'royal-publisher' ), 500 );
		}
		if ( basename( $moved['file'] ) !== $filename ) {
			// Another plugin or filter renamed the file; do not accept a different name.
			@unlink( $moved['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup of a rejected upload.
			remove_filter( 'big_image_size_threshold', '__return_false' );
			return self::error( 'rpub_filename_changed', __( 'The server changed the filename, so the upload was rejected.', 'royal-publisher' ), 500 );
		}

		$alt_text = sanitize_text_field( self::str_param( $request, 'alt_text' ) );
		$title    = sanitize_text_field( self::str_param( $request, 'title' ) );
		$caption  = sanitize_textarea_field( self::str_param( $request, 'caption' ) );
		$purpose  = sanitize_key( self::str_param( $request, 'purpose' ) );
		if ( ! in_array( $purpose, array( 'featured', 'inline' ), true ) ) {
			$purpose = 'inline';
		}
		if ( '' === $title ) {
			$title = pathinfo( $filename, PATHINFO_FILENAME );
		}

		$attachment_id = wp_insert_attachment( wp_slash( array(
			'post_mime_type' => $moved['type'],
			'post_title'     => $title,
			'post_excerpt'   => $caption,
			'post_status'    => 'inherit',
			'post_author'    => (int) $settings['author_id'],
			'guid'           => $moved['url'],
		) ), $moved['file'] );

		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			@unlink( $moved['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup of a failed attachment.
			remove_filter( 'big_image_size_threshold', '__return_false' );
			return self::error( 'rpub_attachment_error', __( 'The image could not be added to the media library.', 'royal-publisher' ), 500 );
		}

		$metadata = wp_generate_attachment_metadata( $attachment_id, $moved['file'] );
		if ( is_array( $metadata ) && ! empty( $metadata ) ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}
		remove_filter( 'big_image_size_threshold', '__return_false' );

		if ( '' !== $alt_text ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $alt_text ) );
		}
		update_post_meta( $attachment_id, '_rpub_purpose', $purpose );
		if ( '' !== $request_id ) {
			update_post_meta( $attachment_id, '_rpub_client_request_id', $request_id );
		}

		self::log( 'upload_media', 'success', $attachment_id, $filename );
		return self::ok( array( 'media' => self::media_summary( $attachment_id ), 'idempotent' => false ), 201 );
	}
}
