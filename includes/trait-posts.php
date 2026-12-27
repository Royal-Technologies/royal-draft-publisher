<?php
/**
 * Post create/list/get/update endpoints and activity logging.
 *
 * @package RoyalPublisher
 */

defined( 'ABSPATH' ) || exit;

trait Royal_Publisher_Posts {

	public static function route_create_post( $request ) {
		$settings  = self::settings();
		$post_type = self::resolve_request_post_type( $request, $settings );
		if ( is_wp_error( $post_type ) ) {
			return $post_type;
		}
		$request_id = self::str_param( $request, 'client_request_id' );
		if ( ! self::valid_request_id( $request_id ) ) {
			return self::error( 'rpub_invalid_request_id', __( 'A client_request_id of 8-128 letters, numbers, dashes or underscores is required.', 'royal-publisher' ), 422 );
		}
		$allowed_post_types = self::active_allowed_post_types( $settings );
		$existing           = self::find_by_request_id( $request_id, $allowed_post_types );
		if ( $existing ) {
			return self::ok( array( 'post' => self::post_summary( $existing ), 'idempotent' => true ) );
		}

		if ( empty( $settings['allow_create'] ) ) {
			return self::error(
				'rpub_create_disabled',
				__( 'Creating new items via the API is disabled in plugin settings.', 'royal-publisher' ),
				403
			);
		}

		$allowed_statuses = self::active_allowed_statuses( $settings );
		$raw_status       = $request->get_param( 'status' );
		if ( null !== $raw_status ) {
			if ( ! is_string( $raw_status ) || ! in_array( $raw_status, $allowed_statuses, true ) ) {
				return self::error(
					'rpub_status_not_allowed',
					__( 'The requested post status is not permitted by the current plugin settings.', 'royal-publisher' ),
					422,
					array( 'allowed_statuses' => $allowed_statuses )
				);
			}
			$target_status = $raw_status;
		} else {
			$target_status = self::default_post_status( $settings );
		}

		$needs_publish_cap = in_array( $target_status, array( 'future', 'publish' ), true );
		if ( ! self::valid_author( (int) $settings['author_id'], $needs_publish_cap, $post_type ) ) {
			return self::error(
				'rpub_invalid_author',
				sprintf(
					/* translators: %s: post type slug. */
					__( 'The configured post author does not have the required capabilities for the "%s" post type.', 'royal-publisher' ),
					$post_type
				),
				403,
				array( 'post_type' => $post_type )
			);
		}

		$title   = sanitize_text_field( self::str_param( $request, 'title' ) );
		$content = self::str_param( $request, 'content' );
		$slug    = self::str_param( $request, 'slug' );
		$excerpt = sanitize_textarea_field( self::str_param( $request, 'excerpt' ) );

		if ( '' === $title || mb_strlen( $title ) > 300 ) {
			return self::error( 'rpub_invalid_title', __( 'A title of up to 300 characters is required.', 'royal-publisher' ), 422 );
		}
		if ( '' === trim( $content ) || mb_strlen( $content ) > 500000 ) {
			return self::error( 'rpub_invalid_content', __( 'Content is required and must be under 500,000 characters.', 'royal-publisher' ), 422 );
		}
		$slug_check = self::validate_slug( $slug );
		if ( is_wp_error( $slug_check ) ) {
			return $slug_check;
		}

		$conflicts = self::find_posts_by_slug( $slug, 0, $post_type );
		if ( $conflicts ) {
			self::log( 'create_draft', 'slug_conflict', $conflicts[0]->ID, $slug );
			return self::error(
				'rpub_slug_conflict',
				__( 'A post with this slug already exists.', 'royal-publisher' ),
				409,
				array( 'existing_post' => self::post_summary( $conflicts[0] ) )
			);
		}

		$supports_categories = self::post_type_supports_taxonomy( $post_type, 'category' );
		$raw_categories      = $request->get_param( 'category_slugs' );
		$category_ids        = array();
		if ( $supports_categories ) {
			$category_ids = self::resolve_categories( $raw_categories, $settings );
			if ( is_wp_error( $category_ids ) ) {
				return $category_ids;
			}
		} elseif ( ( is_array( $raw_categories ) && ! empty( $raw_categories ) ) || ( null !== $raw_categories && ! is_array( $raw_categories ) ) ) {
			return self::error(
				'rpub_category_not_supported',
				sprintf(
					/* translators: %s: post type slug. */
					__( 'The "%s" post type does not support built-in categories.', 'royal-publisher' ),
					$post_type
				),
				422,
				array( 'post_type' => $post_type )
			);
		}

		$supports_tags = self::post_type_supports_taxonomy( $post_type, 'post_tag' );
		$raw_tags      = $request->get_param( 'tags' );
		if ( ! $supports_tags && ( ( is_array( $raw_tags ) && ! empty( $raw_tags ) ) || ( null !== $raw_tags && ! is_array( $raw_tags ) ) ) ) {
			return self::error(
				'rpub_tags_not_supported',
				sprintf(
					/* translators: %s: post type slug. */
					__( 'The "%s" post type does not support built-in tags.', 'royal-publisher' ),
					$post_type
				),
				422,
				array( 'post_type' => $post_type )
			);
		}

		$resolved_taxonomies = self::parse_and_resolve_taxonomies( $request, $settings, $post_type );
		if ( is_wp_error( $resolved_taxonomies ) ) {
			return $resolved_taxonomies;
		}

		$featured_id    = self::int_param( $request, 'featured_media_id' );
		$featured_check = self::validate_featured_image( $featured_id, $slug, $settings );
		if ( is_wp_error( $featured_check ) ) {
			return $featured_check;
		}

		$page_template = self::validate_page_template_param( $request, $settings, $post_type, null );
		if ( is_wp_error( $page_template ) ) {
			return $page_template;
		}

		$meta_updates = self::parse_meta_fields_param( $request, $settings, 0 );
		if ( is_wp_error( $meta_updates ) ) {
			return $meta_updates;
		}

		$post_date = self::parse_post_date( $request, true );
		if ( is_wp_error( $post_date ) ) {
			return $post_date;
		}
		$used_schedule_candidate = null;
		if ( null === $post_date && 'publish' !== $target_status ) {
			$candidate = self::settings_schedule_candidate( $settings );
			if ( $candidate ) {
				$post_date               = $candidate['post_date'];
				$used_schedule_candidate = $candidate['date'];
			}
		}
		if ( 'future' === $target_status ) {
			$future_dt = self::validate_future_post_date( $post_date );
			if ( is_wp_error( $future_dt ) ) {
				return $future_dt;
			}
		} elseif ( 'publish' === $target_status && null !== $post_date ) {
			$pub_dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $post_date, wp_timezone() );
			if ( $pub_dt && $pub_dt->getTimestamp() > ( time() + 120 ) ) {
				return self::error(
					'rpub_future_date_for_publish',
					__( 'Use status "future" when setting a future post_date more than 2 minutes ahead.', 'royal-publisher' ),
					422
				);
			}
		}

		$insert = array(
			'post_type'    => $post_type,
			'post_status'  => $target_status,
			'post_author'  => (int) $settings['author_id'],
			'post_title'   => $title,
			'post_name'    => $slug,
			'post_content' => self::sanitize_content( $content, $settings ),
			'post_excerpt' => $excerpt,
		);
		if ( 'post' === $post_type && $supports_categories ) {
			$insert['post_category'] = $category_ids;
		}
		if ( null !== $page_template ) {
			$insert['page_template'] = $page_template;
		}
		if ( null !== $post_date ) {
			$dt                      = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $post_date, wp_timezone() );
			$insert['post_date']     = $post_date;
			$insert['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $dt->getTimestamp() );
			$insert['edit_date']     = true;
		}

		$post_id = wp_insert_post( wp_slash( $insert ), true );

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return self::error( 'rpub_create_failed', __( 'The post could not be created.', 'royal-publisher' ), 500 );
		}

		if ( null !== $used_schedule_candidate ) {
			self::advance_schedule_next_date( $used_schedule_candidate );
		}

		if ( 'post' !== $post_type && $supports_categories && ! empty( $category_ids ) ) {
			wp_set_post_terms( $post_id, $category_ids, 'category', false );
		}

		if ( $supports_tags ) {
			$tag_ids = self::resolve_tags( $raw_tags );
			if ( $tag_ids ) {
				wp_set_post_terms( $post_id, $tag_ids, 'post_tag', false );
			}
		}
		if ( $featured_id ) {
			set_post_thumbnail( $post_id, $featured_id );
		}
		update_post_meta( $post_id, '_rpub_client_request_id', $request_id );
		update_post_meta( $post_id, '_rpub_source', 'royal-publisher' );
		$seo = self::apply_seo( $post_id, $request );

		$create_log_action = 'create_draft';
		if ( 'publish' === $target_status ) {
			$create_log_action = 'create_published';
		} elseif ( 'future' === $target_status ) {
			$create_log_action = 'create_scheduled';
		}

		$taxonomy_apply = self::apply_post_taxonomies( $post_id, $resolved_taxonomies, true );
		if ( is_wp_error( $taxonomy_apply ) ) {
			self::log( $create_log_action, 'taxonomy_error', $post_id, $slug );
			return $taxonomy_apply;
		}

		$meta_result = self::apply_meta_updates( $post_id, $meta_updates );

		self::log( $create_log_action, 'success', $post_id, $slug );
		$response = array(
			'post'       => self::post_summary( get_post( $post_id ) ),
			'seo'        => $seo,
			'idempotent' => false,
		);
		if ( is_array( $meta_updates ) ) {
			$response['meta_updated']  = $meta_result['updated'];
			$response['rejected_keys'] = array();
		}
		if ( null !== $meta_result['elementor_css'] ) {
			$response['elementor_css'] = $meta_result['elementor_css'];
		}
		return self::ok( $response, 201 );
	}

	public static function route_items( $request ) {
		$settings  = self::settings();
		$post_type = self::resolve_request_post_type( $request, $settings );
		if ( is_wp_error( $post_type ) ) {
			return $post_type;
		}
		$allowed_read_statuses = array( 'publish', 'draft', 'future', 'pending' );
		$raw_status            = $request->get_param( 'status' );
		if ( null === $raw_status || '' === $raw_status ) {
			$status = 'publish';
		} elseif ( is_string( $raw_status ) && in_array( $raw_status, $allowed_read_statuses, true ) ) {
			$status = $raw_status;
		} else {
			return self::error(
				'rpub_invalid_status',
				__( 'status must be one of: publish, draft, future, pending.', 'royal-publisher' ),
				422,
				array( 'allowed_statuses' => $allowed_read_statuses )
			);
		}
		$raw_page = $request->get_param( 'page' );
		if ( null !== $raw_page && '' !== $raw_page && ( ! is_scalar( $raw_page ) || ! is_numeric( $raw_page ) ) ) {
			return self::error( 'rpub_invalid_pagination', __( 'page must be a positive integer.', 'royal-publisher' ), 422 );
		}
		$page = ( null === $raw_page || '' === $raw_page ) ? 1 : max( 1, absint( $raw_page ) );

		$raw_per_page = $request->get_param( 'per_page' );
		if ( null !== $raw_per_page && '' !== $raw_per_page && ( ! is_scalar( $raw_per_page ) || ! is_numeric( $raw_per_page ) ) ) {
			return self::error( 'rpub_invalid_pagination', __( 'per_page must be an integer between 1 and 200.', 'royal-publisher' ), 422 );
		}
		$per_page = ( null === $raw_per_page || '' === $raw_per_page ) ? 100 : max( 1, min( 200, absint( $raw_per_page ) ) );

		$query = new WP_Query( array(
			'post_type'              => $post_type,
			'post_status'            => $status,
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => false,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
		) );

		$read_meta_keys = self::active_readable_meta_keys( $settings );
		$items          = array();
		if ( is_array( $query->posts ) ) {
			foreach ( $query->posts as $post ) {
				$thumbnail_id = (int) get_post_thumbnail_id( $post->ID );
				$thumb_url    = $thumbnail_id ? wp_get_attachment_image_url( $thumbnail_id, 'full' ) : '';
				$items[]      = array(
					'id'                 => (int) $post->ID,
					'post_type'          => $post->post_type,
					'title'              => $post->post_title,
					'slug'               => $post->post_name,
					'status'             => $post->post_status,
					'link'               => get_permalink( $post ),
					'edit_link'          => get_edit_post_link( $post->ID, 'raw' ),
					'featured_media_id'  => $thumbnail_id,
					'featured_image_url' => is_string( $thumb_url ) ? $thumb_url : '',
					'page_template'      => self::current_page_template( $post->ID ),
					'meta'               => self::read_whitelisted_meta( $post->ID, $read_meta_keys ),
				);
			}
		}

		self::log( 'list_items', 'success', 0, $post_type . ':p' . $page );
		return self::ok( array(
			'items'       => $items,
			'post_type'   => $post_type,
			'status'      => $status,
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'page'        => $page,
			'per_page'    => $per_page,
		) );
	}

	public static function route_get_post( $request ) {
		$settings           = self::settings();
		$allowed_post_types = self::active_allowed_post_types( $settings );
		if ( empty( $allowed_post_types ) ) {
			return self::post_type_unavailable_error( self::configured_post_type( $settings ) );
		}
		$post = get_post( absint( $request['id'] ) );
		if ( ! $post || ! in_array( $post->post_type, $allowed_post_types, true ) || ! in_array( $post->post_status, array( 'draft', 'pending', 'publish', 'future' ), true ) ) {
			return self::error( 'rpub_post_not_found', __( 'Post not found.', 'royal-publisher' ), 404 );
		}
		return self::ok( array( 'post' => self::post_summary( $post ) ) );
	}

	public static function route_update_post( $request ) {
		$settings           = self::settings();
		$allowed_post_types = self::active_allowed_post_types( $settings );
		if ( empty( $allowed_post_types ) ) {
			return self::post_type_unavailable_error( self::configured_post_type( $settings ) );
		}
		if ( empty( $settings['allow_edit'] ) ) {
			return self::error(
				'rpub_edit_disabled',
				__( 'Editing existing items via the API is disabled in plugin settings.', 'royal-publisher' ),
				403
			);
		}
		$allowed_statuses     = self::active_allowed_statuses( $settings );
		$allow_edit_published = ! empty( $settings['allow_edit_published'] );

		$post = get_post( absint( $request['id'] ) );
		if ( ! $post || ! in_array( $post->post_type, $allowed_post_types, true ) ) {
			return self::error( 'rpub_post_not_found', __( 'Post not found.', 'royal-publisher' ), 404 );
		}
		$post_type     = $post->post_type;
		$req_post_type = $request->get_param( 'post_type' );
		if ( null !== $req_post_type ) {
			$req_slug = is_string( $req_post_type ) ? sanitize_key( $req_post_type ) : '';
			if ( '' === $req_slug || $req_slug !== $req_post_type || $req_slug !== $post_type ) {
				return self::error(
					'rpub_post_type_mismatch',
					__( 'Changing an existing item\'s post_type is not allowed.', 'royal-publisher' ),
					422,
					array(
						'current_post_type' => $post_type,
					)
				);
			}
		}
		if ( 'publish' === $post->post_status ) {
			if ( ! $allow_edit_published ) {
				return self::error(
					'rpub_published_edit_disabled',
					__( 'Editing already-published items is disabled in plugin settings.', 'royal-publisher' ),
					409,
					array(
						'current_status'   => $post->post_status,
						'allowed_statuses' => $allowed_statuses,
					)
				);
			}
		} elseif ( ! in_array( $post->post_status, $allowed_statuses, true ) ) {
			return self::error(
				'rpub_not_draft',
				__( 'This post status cannot be updated under the current plugin settings.', 'royal-publisher' ),
				409,
				array(
					'current_status'   => $post->post_status,
					'allowed_statuses' => $allowed_statuses,
				)
			);
		}
		$raw_status = $request->get_param( 'status' );
		if ( null !== $raw_status ) {
			if ( ! is_string( $raw_status ) || ! in_array( $raw_status, $allowed_statuses, true ) ) {
				return self::error(
					'rpub_status_not_allowed',
					__( 'The requested post status is not permitted by the current plugin settings.', 'royal-publisher' ),
					422,
					array( 'allowed_statuses' => $allowed_statuses )
				);
			}
			$target_status = $raw_status;
		} else {
			$target_status = $post->post_status;
		}
		$needs_publish_cap = ( 'publish' === $post->post_status ) || in_array( $target_status, array( 'future', 'publish' ), true );
		if ( ! self::valid_author( (int) $settings['author_id'], $needs_publish_cap, $post_type ) ) {
			return self::error(
				'rpub_invalid_author',
				sprintf(
					/* translators: %s: post type slug. */
					__( 'The configured post author does not have the required capabilities for the "%s" post type.', 'royal-publisher' ),
					$post_type
				),
				403,
				array( 'post_type' => $post_type )
			);
		}

		$update        = array( 'ID' => $post->ID, 'post_status' => $target_status );
		$has_work      = ( $target_status !== $post->post_status );
		$has_non_meta  = $has_work;
		$slug_provided = null !== $request->get_param( 'slug' );

		if ( null !== $request->get_param( 'title' ) ) {
			$title = sanitize_text_field( self::str_param( $request, 'title' ) );
			if ( '' === $title || mb_strlen( $title ) > 300 ) {
				return self::error( 'rpub_invalid_title', __( 'Title must be 1-300 characters.', 'royal-publisher' ), 422 );
			}
			$update['post_title'] = $title;
			$has_work             = true;
			$has_non_meta         = true;
		}
		if ( null !== $request->get_param( 'content' ) ) {
			$content = self::str_param( $request, 'content' );
			if ( '' === trim( $content ) || mb_strlen( $content ) > 500000 ) {
				return self::error( 'rpub_invalid_content', __( 'Content must be non-empty and under 500,000 characters.', 'royal-publisher' ), 422 );
			}
			$update['post_content'] = self::sanitize_content( $content, $settings );
			$has_work               = true;
			$has_non_meta           = true;
		}
		if ( null !== $request->get_param( 'excerpt' ) ) {
			$update['post_excerpt'] = sanitize_textarea_field( self::str_param( $request, 'excerpt' ) );
			$has_work               = true;
			$has_non_meta           = true;
		}

		$final_slug = $post->post_name;
		if ( $slug_provided ) {
			$final_slug = self::str_param( $request, 'slug' );
			$slug_check = self::validate_slug( $final_slug );
			if ( is_wp_error( $slug_check ) ) {
				return $slug_check;
			}
			$conflicts = self::find_posts_by_slug( $final_slug, $post->ID, $post_type );
			if ( $conflicts ) {
				return self::error(
					'rpub_slug_conflict',
					__( 'A post with this slug already exists.', 'royal-publisher' ),
					409,
					array( 'existing_post' => self::post_summary( $conflicts[0] ) )
				);
			}
			$update['post_name'] = $final_slug;
			$has_work            = true;
			$has_non_meta        = true;
		}

		$supports_categories = self::post_type_supports_taxonomy( $post_type, 'category' );
		$category_ids        = null;
		$raw_categories      = $request->get_param( 'category_slugs' );
		if ( null !== $raw_categories ) {
			if ( $supports_categories ) {
				$category_ids = self::resolve_categories( $raw_categories, $settings );
				if ( is_wp_error( $category_ids ) ) {
					return $category_ids;
				}
				$has_work     = true;
				$has_non_meta = true;
			} elseif ( ( is_array( $raw_categories ) && ! empty( $raw_categories ) ) || ! is_array( $raw_categories ) ) {
				return self::error(
					'rpub_category_not_supported',
					sprintf(
						/* translators: %s: post type slug. */
						__( 'The "%s" post type does not support built-in categories.', 'royal-publisher' ),
						$post_type
					),
					422,
					array( 'post_type' => $post_type )
				);
			}
		}

		$resolved_taxonomies = self::parse_and_resolve_taxonomies( $request, $settings, $post_type );
		if ( is_wp_error( $resolved_taxonomies ) ) {
			return $resolved_taxonomies;
		}
		if ( ! empty( $resolved_taxonomies ) ) {
			$has_work     = true;
			$has_non_meta = true;
		}

		$featured_provided = null !== $request->get_param( 'featured_media_id' );
		$final_featured    = $featured_provided ? self::int_param( $request, 'featured_media_id' ) : (int) get_post_thumbnail_id( $post->ID );
		if ( $featured_provided || $slug_provided ) {
			$featured_check = self::validate_featured_image( $final_featured, $final_slug, $settings );
			if ( is_wp_error( $featured_check ) ) {
				return $featured_check;
			}
		}
		if ( $featured_provided ) {
			$has_work     = true;
			$has_non_meta = true;
		}

		$post_date_provided = null !== $request->get_param( 'post_date' );
		$effective_date     = $post->post_date;
		if ( $post_date_provided ) {
			$post_date = self::parse_post_date( $request, false );
			if ( is_wp_error( $post_date ) ) {
				return $post_date;
			}
			$dt                      = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $post_date, wp_timezone() );
			$update['post_date']     = $post_date;
			$update['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $dt->getTimestamp() );
			$update['edit_date']     = true;
			$effective_date          = $post_date;
			$has_work                = true;
			$has_non_meta            = true;
		}
		if ( 'future' === $target_status ) {
			$future_dt = self::validate_future_post_date( $effective_date );
			if ( is_wp_error( $future_dt ) ) {
				return $future_dt;
			}
			if ( ! $post_date_provided ) {
				$update['post_date']     = $effective_date;
				$update['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $future_dt->getTimestamp() );
				$update['edit_date']     = true;
				$has_non_meta            = true;
			}
		} elseif ( 'publish' === $target_status && $post_date_provided ) {
			$pub_dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $effective_date, wp_timezone() );
			if ( $pub_dt && $pub_dt->getTimestamp() > ( time() + 120 ) ) {
				return self::error(
					'rpub_future_date_for_publish',
					__( 'Use status "future" when setting a future post_date more than 2 minutes ahead.', 'royal-publisher' ),
					422
				);
			}
		}

		$supports_tags = self::post_type_supports_taxonomy( $post_type, 'post_tag' );
		$raw_tags      = $request->get_param( 'tags' );
		if ( null !== $raw_tags ) {
			if ( $supports_tags ) {
				$has_work     = true;
				$has_non_meta = true;
			} elseif ( ( is_array( $raw_tags ) && ! empty( $raw_tags ) ) || ! is_array( $raw_tags ) ) {
				return self::error(
					'rpub_tags_not_supported',
					sprintf(
						/* translators: %s: post type slug. */
						__( 'The "%s" post type does not support built-in tags.', 'royal-publisher' ),
						$post_type
					),
					422,
					array( 'post_type' => $post_type )
				);
			}
		}
		foreach ( array( 'seo_title', 'meta_description', 'focus_keyword' ) as $seo_field ) {
			if ( null !== $request->get_param( $seo_field ) ) {
				$has_work     = true;
				$has_non_meta = true;
			}
		}
		$page_template = self::validate_page_template_param( $request, $settings, $post_type, $post );
		if ( is_wp_error( $page_template ) ) {
			return $page_template;
		}
		if ( null !== $page_template ) {
			$update['page_template'] = $page_template;
			$has_work                = true;
			$has_non_meta            = true;
		}
		$meta_updates = self::parse_meta_fields_param( $request, $settings, $post->ID );
		if ( is_wp_error( $meta_updates ) ) {
			return $meta_updates;
		}
		if ( is_array( $meta_updates ) && ! empty( $meta_updates ) ) {
			$has_work = true;
		}
		if ( ! $has_work ) {
			return self::error( 'rpub_nothing_to_update', __( 'No updatable fields were provided.', 'royal-publisher' ), 422 );
		}

		if ( $has_non_meta ) {
			$result = wp_update_post( wp_slash( $update ), true );
			if ( is_wp_error( $result ) || ! $result ) {
				return self::error( 'rpub_update_failed', __( 'The post could not be updated.', 'royal-publisher' ), 500 );
			}
			if ( $supports_categories && null !== $category_ids ) {
				wp_set_post_terms( $post->ID, $category_ids, 'category', false );
			}
			if ( $supports_tags && null !== $raw_tags ) {
				wp_set_post_terms( $post->ID, self::resolve_tags( $raw_tags ), 'post_tag', false );
			}
		}
		$update_log_action = 'update_draft';
		if ( 'publish' === $target_status ) {
			$update_log_action = 'update_published';
		} elseif ( 'future' === $target_status ) {
			$update_log_action = 'update_scheduled';
		}
		if ( $has_non_meta && ! empty( $resolved_taxonomies ) ) {
			$taxonomy_apply = self::apply_post_taxonomies( $post->ID, $resolved_taxonomies, false );
			if ( is_wp_error( $taxonomy_apply ) ) {
				self::log( $update_log_action, 'taxonomy_error', $post->ID, $final_slug );
				return $taxonomy_apply;
			}
		}
		if ( $featured_provided ) {
			if ( $final_featured ) {
				set_post_thumbnail( $post->ID, $final_featured );
			} else {
				delete_post_thumbnail( $post->ID );
			}
		}
		$seo = $has_non_meta ? self::apply_seo( $post->ID, $request ) : array( 'plugin' => self::seo_plugin(), 'written' => array(), 'warning' => null );

		$meta_result = self::apply_meta_updates( $post->ID, $meta_updates );

		self::log( $update_log_action, 'success', $post->ID, $final_slug );
		$response = array(
			'post' => self::post_summary( get_post( $post->ID ) ),
			'seo'  => $seo,
		);
		if ( is_array( $meta_updates ) ) {
			$response['meta_updated']  = $meta_result['updated'];
			$response['rejected_keys'] = array();
		}
		if ( null !== $meta_result['elementor_css'] ) {
			$response['elementor_css'] = $meta_result['elementor_css'];
		}
		return self::ok( $response );
	}

	/* ---------------------------------------------------------------------
	 * Logging (never stores the key or post content)
	 * ------------------------------------------------------------------- */

	private static function log( $action, $result, $object_id, $slug ) {
		$log = get_option( RPUB_LOG_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift( $log, array(
			'time'      => current_time( 'mysql' ),
			'action'    => sanitize_key( $action ),
			'result'    => sanitize_key( $result ),
			'object_id' => (int) $object_id,
			'slug'      => sanitize_text_field( (string) $slug ),
			'ip_hash'   => substr( hash( 'sha256', self::client_ip() ), 0, 12 ),
		) );
		update_option( RPUB_LOG_OPTION, array_slice( $log, 0, 50 ), false );
	}
}
