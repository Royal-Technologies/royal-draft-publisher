<?php
/**
 * Content sanitization, taxonomies, SEO, meta whitelist, and schedule helpers.
 *
 * @package RoyalPublisher
 */

defined( 'ABSPATH' ) || exit;

trait Royal_Publisher_Content {

	/* ---------------------------------------------------------------------
	 * Posts
	 * ------------------------------------------------------------------- */

	private static function sanitize_content( $content, $settings = null ) {
		if ( null === $settings ) {
			$settings = self::settings();
		}
		if ( self::raw_html_active( $settings ) ) {
			return (string) $content;
		}
		$content = strip_shortcodes( (string) $content );

		$allowed_blocks = array(
			'paragraph', 'heading', 'list', 'list-item', 'quote', 'pullquote',
			'image', 'table', 'separator', 'spacer', 'buttons', 'button',
			'columns', 'column', 'group', 'preformatted', 'code', 'verse',
			'details', 'media-text',
		);

		// Keep only safe core block delimiters, with a small attribute whitelist.
		$content = preg_replace_callback(
			'/<!--\s*(\/?)wp:([a-z0-9\/_-]+)(?:\s+(\{.*?\}))?\s*(\/?)-->/s',
			function ( $matches ) use ( $allowed_blocks ) {
				$name = $matches[2];
				if ( 0 === strpos( $name, 'core/' ) ) {
					$name = substr( $name, 5 );
				}
				if ( ! in_array( $name, $allowed_blocks, true ) ) {
					return '';
				}
				if ( '/' === $matches[1] ) {
					return '<!-- /wp:' . $name . ' -->';
				}
				$attrs = array();
				if ( ! empty( $matches[3] ) ) {
					$decoded = json_decode( $matches[3], true );
					if ( is_array( $decoded ) ) {
						if ( isset( $decoded['level'] ) ) {
							$attrs['level'] = max( 1, min( 6, (int) $decoded['level'] ) );
						}
						if ( isset( $decoded['ordered'] ) ) {
							$attrs['ordered'] = (bool) $decoded['ordered'];
						}
						if ( isset( $decoded['id'] ) ) {
							$attrs['id'] = absint( $decoded['id'] );
						}
						if ( isset( $decoded['sizeSlug'] ) && is_string( $decoded['sizeSlug'] ) ) {
							$attrs['sizeSlug'] = sanitize_key( $decoded['sizeSlug'] );
						}
						if ( isset( $decoded['align'] ) && in_array( $decoded['align'], array( 'left', 'center', 'right', 'wide', 'full' ), true ) ) {
							$attrs['align'] = $decoded['align'];
						}
						if ( isset( $decoded['textAlign'] ) && in_array( $decoded['textAlign'], array( 'left', 'center', 'right' ), true ) ) {
							$attrs['textAlign'] = $decoded['textAlign'];
						}
					}
				}
				$attr_text = $attrs ? ' ' . wp_json_encode( $attrs ) : '';
				if ( '/' === $matches[4] ) {
					return '<!-- wp:' . $name . $attr_text . ' /-->';
				}
				return '<!-- wp:' . $name . $attr_text . ' -->';
			},
			$content
		);
		if ( ! is_string( $content ) ) {
			return '';
		}

		return wp_kses_post( $content );
	}

	private static function resolve_categories( $slugs, $settings = null ) {
		if ( null === $settings ) {
			$settings = self::settings();
		}
		if ( ! is_array( $slugs ) || empty( $slugs ) ) {
			return self::error( 'rpub_no_category', __( 'At least one existing category slug is required.', 'royal-publisher' ), 422 );
		}
		$auto_create = ! empty( $settings['auto_create_terms'] );
		$ids         = array();
		$missing     = array();
		foreach ( array_slice( $slugs, 0, 10 ) as $slug ) {
			$slug = is_scalar( $slug ) ? sanitize_title( (string) $slug ) : '';
			$term = '' !== $slug ? get_term_by( 'slug', $slug, 'category' ) : false;
			if ( $term && ! is_wp_error( $term ) ) {
				$ids[] = (int) $term->term_id;
			} elseif ( $auto_create && '' !== $slug ) {
				$created = wp_insert_term( wp_slash( self::english_label_from_slug( $slug ) ), 'category', array( 'slug' => $slug ) );
				if ( ! is_wp_error( $created ) && ! empty( $created['term_id'] ) ) {
					$ids[] = (int) $created['term_id'];
					self::log( 'create_term', 'success', (int) $created['term_id'], 'category:' . $slug );
				} else {
					$missing[] = $slug;
				}
			} else {
				$missing[] = $slug;
			}
		}
		if ( $missing ) {
			return self::error(
				'rpub_category_not_found',
				__( 'These categories do not exist on the site. Create them in WordPress first.', 'royal-publisher' ),
				422,
				array( 'missing_categories' => $missing )
			);
		}
		return array_values( array_unique( $ids ) );
	}

	private static function resolve_tags( $names ) {
		$ids = array();
		if ( ! is_array( $names ) ) {
			return $ids;
		}
		foreach ( array_slice( $names, 0, 20 ) as $name ) {
			$name = is_scalar( $name ) ? sanitize_text_field( (string) $name ) : '';
			if ( '' === $name || mb_strlen( $name ) > 100 ) {
				continue;
			}
			$term = term_exists( $name, 'post_tag' );
			if ( ! $term ) {
				$term = wp_insert_term( $name, 'post_tag' );
			}
			if ( is_array( $term ) && ! empty( $term['term_id'] ) ) {
				$ids[] = (int) $term['term_id'];
			}
		}
		return array_values( array_unique( $ids ) );
	}

	private static function excluded_custom_taxonomies() {
		return array( 'category', 'post_tag', 'post_format', 'post_translations' );
	}

	private static function available_custom_taxonomies( $post_types = null ) {
		if ( null === $post_types ) {
			$settings = self::settings();
			$active   = self::active_allowed_post_types( $settings );
			$types    = ! empty( $active ) ? $active : array( self::default_post_type( $settings ) );
		} elseif ( is_array( $post_types ) ) {
			$types = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'sanitize_post_type' ), $post_types ) ) ) );
		} else {
			$types = array( self::sanitize_post_type( $post_types ) );
		}
		$excluded = self::excluded_custom_taxonomies();
		$out      = array();
		foreach ( $types as $pt_slug ) {
			$taxonomies = get_object_taxonomies( $pt_slug, 'objects' );
			if ( ! is_array( $taxonomies ) ) {
				continue;
			}
			foreach ( $taxonomies as $slug => $tax ) {
				if ( ! is_object( $tax ) ) {
					continue;
				}
				$slug = sanitize_key( (string) $slug );
				if ( '' === $slug || in_array( $slug, $excluded, true ) || ! empty( $tax->_builtin ) ) {
					continue;
				}
				if ( empty( $tax->show_ui ) && empty( $tax->public ) && 'language' !== $slug ) {
					continue;
				}
				$out[ $slug ] = $tax;
			}
		}
		ksort( $out );
		return $out;
	}

	private static function saved_allowed_taxonomies( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$excluded = self::excluded_custom_taxonomies();
		$out      = array();
		foreach ( $raw as $slug ) {
			if ( ! is_scalar( $slug ) ) {
				continue;
			}
			$slug = sanitize_key( (string) $slug );
			if ( '' !== $slug && ! in_array( $slug, $excluded, true ) ) {
				$out[] = $slug;
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function sanitize_allowed_taxonomies_for_save( $raw, $post_types = null ) {
		$available = array_keys( self::available_custom_taxonomies( $post_types ) );
		$saved     = self::saved_allowed_taxonomies( $raw );
		return array_values( array_intersect( $saved, $available ) );
	}

	private static function active_allowed_taxonomies( $settings, $post_types = null ) {
		if ( null === $post_types ) {
			$active     = self::active_allowed_post_types( $settings );
			$post_types = ! empty( $active ) ? $active : array( self::default_post_type( $settings ) );
		}
		$available = array_keys( self::available_custom_taxonomies( $post_types ) );
		$saved     = self::saved_allowed_taxonomies( isset( $settings['allowed_taxonomies'] ) ? $settings['allowed_taxonomies'] : array() );
		return array_values( array_intersect( $saved, $available ) );
	}

	private static function resolve_taxonomy_terms( $taxonomy, $slugs, $post_type = null, $settings = null ) {
		if ( null === $settings ) {
			$settings = self::settings();
		}
		if ( null === $post_type ) {
			$post_type = self::configured_post_type( $settings );
		}
		if ( ! taxonomy_exists( $taxonomy ) || ! is_object_in_taxonomy( $post_type, $taxonomy ) ) {
			return self::error(
				'rpub_taxonomy_not_found',
				sprintf(
					/* translators: 1: taxonomy slug, 2: post type slug. */
					__( 'The "%1$s" taxonomy is not currently registered for the "%2$s" post type on this site.', 'royal-publisher' ),
					$taxonomy,
					$post_type
				),
				422,
				array(
					'taxonomy'  => $taxonomy,
					'post_type' => $post_type,
				)
			);
		}
		if ( ! is_array( $slugs ) ) {
			return self::error(
				'rpub_invalid_taxonomy_slugs',
				sprintf(
					/* translators: %s: taxonomy slug. */
					__( 'Slugs for taxonomy "%s" must be provided as an array.', 'royal-publisher' ),
					$taxonomy
				),
				422,
				array( 'taxonomy' => $taxonomy )
			);
		}
		if ( empty( $slugs ) ) {
			return array();
		}
		$auto_create = ! empty( $settings['auto_create_terms'] );
		$ids         = array();
		$missing     = array();
		foreach ( array_slice( $slugs, 0, 20 ) as $raw_slug ) {
			$slug = is_scalar( $raw_slug ) ? sanitize_title( (string) $raw_slug ) : '';
			$term = '' !== $slug ? get_term_by( 'slug', $slug, $taxonomy ) : false;
			if ( $term && ! is_wp_error( $term ) && isset( $term->term_id ) ) {
				$ids[] = (int) $term->term_id;
			} elseif ( $auto_create && '' !== $slug ) {
				$created = wp_insert_term( wp_slash( self::english_label_from_slug( $slug ) ), $taxonomy, array( 'slug' => $slug ) );
				if ( ! is_wp_error( $created ) && ! empty( $created['term_id'] ) ) {
					$ids[] = (int) $created['term_id'];
					self::log( 'create_term', 'success', (int) $created['term_id'], $taxonomy . ':' . $slug );
				} else {
					$missing[] = $slug;
				}
			} else {
				$missing[] = $slug;
			}
		}
		if ( $missing ) {
			return self::error(
				'rpub_term_not_found',
				sprintf(
					/* translators: %s: taxonomy slug. */
					__( 'Some terms do not exist in the "%s" taxonomy. Create them in WordPress first.', 'royal-publisher' ),
					$taxonomy
				),
				422,
				array(
					'taxonomy'      => $taxonomy,
					'missing_terms' => $missing,
				)
			);
		}
		return array_values( array_unique( $ids ) );
	}

	private static function taxonomy_access_error( $taxonomy, $saved_raw, $active ) {
		if ( in_array( $taxonomy, $saved_raw, true ) ) {
			return self::error(
				'rpub_taxonomy_not_found',
				sprintf(
					/* translators: %s: taxonomy slug. */
					__( 'The "%s" taxonomy is not currently registered for posts on this site.', 'royal-publisher' ),
					$taxonomy
				),
				422,
				array( 'taxonomy' => $taxonomy )
			);
		}
		return self::error(
			'rpub_taxonomy_not_allowed',
			sprintf(
				/* translators: %s: taxonomy slug. */
				__( 'Taxonomy "%s" is not enabled in plugin settings.', 'royal-publisher' ),
				$taxonomy
			),
			422,
			array(
				'taxonomy'           => $taxonomy,
				'allowed_taxonomies' => $active,
			)
		);
	}

	private static function parse_and_resolve_taxonomies( $request, $settings, $post_type = null ) {
		if ( null === $post_type ) {
			$post_type = self::configured_post_type( $settings );
		}
		$available = array_keys( self::available_custom_taxonomies( $post_type ) );
		$saved_raw = self::saved_allowed_taxonomies( isset( $settings['allowed_taxonomies'] ) ? $settings['allowed_taxonomies'] : array() );
		$active    = array_values( array_intersect( $saved_raw, $available ) );
		$excluded  = self::excluded_custom_taxonomies();
		$requested = array();

		$raw_map = $request->get_param( 'taxonomies' );
		if ( null !== $raw_map ) {
			if ( ! is_array( $raw_map ) ) {
				return self::error(
					'rpub_invalid_taxonomies',
					__( 'taxonomies must be an object mapping taxonomy slugs to arrays of term slugs.', 'royal-publisher' ),
					422
				);
			}
			foreach ( $raw_map as $raw_tax => $raw_slugs ) {
				if ( ! is_string( $raw_tax ) ) {
					return self::error(
						'rpub_invalid_taxonomies',
						__( 'taxonomies keys must be taxonomy slug strings.', 'royal-publisher' ),
						422
					);
				}
				$tax_slug = sanitize_key( $raw_tax );
				if ( '' === $tax_slug || $tax_slug !== $raw_tax || in_array( $tax_slug, $excluded, true ) || ! in_array( $tax_slug, $active, true ) ) {
					return self::taxonomy_access_error( $raw_tax, $saved_raw, $active );
				}
				$requested[ $tax_slug ] = $raw_slugs;
			}
		}

		$shortcut_candidates = array_unique( array_merge( $available, $saved_raw, array( 'language' ) ) );
		foreach ( $shortcut_candidates as $tax_slug ) {
			if ( in_array( $tax_slug, $excluded, true ) ) {
				continue;
			}
			$raw_slugs = $request->get_param( $tax_slug . '_slugs' );
			if ( null === $raw_slugs ) {
				continue;
			}
			if ( ! in_array( $tax_slug, $active, true ) ) {
				return self::taxonomy_access_error( $tax_slug, $saved_raw, $active );
			}
			if ( array_key_exists( $tax_slug, $requested ) ) {
				return self::error(
					'rpub_duplicate_taxonomy_param',
					sprintf(
						/* translators: %s: taxonomy slug. */
						__( 'Provide "%1$s" either inside "taxonomies" or via "%1$s_slugs", not both.', 'royal-publisher' ),
						$tax_slug
					),
					422,
					array( 'taxonomy' => $tax_slug )
				);
			}
			$requested[ $tax_slug ] = $raw_slugs;
		}

		$resolved = array();
		foreach ( $requested as $tax_slug => $raw_slugs ) {
			$term_ids = self::resolve_taxonomy_terms( $tax_slug, $raw_slugs, $post_type, $settings );
			if ( is_wp_error( $term_ids ) ) {
				return $term_ids;
			}
			$resolved[ $tax_slug ] = $term_ids;
		}
		return $resolved;
	}

	private static function apply_post_taxonomies( $post_id, $resolved_taxonomies, $skip_empty = false ) {
		foreach ( $resolved_taxonomies as $tax_slug => $term_ids ) {
			if ( $skip_empty && empty( $term_ids ) ) {
				continue;
			}
			$result = wp_set_post_terms( $post_id, $term_ids, $tax_slug, false );
			if ( is_wp_error( $result ) ) {
				return self::error(
					'rpub_taxonomy_assign_failed',
					sprintf(
						/* translators: %s: taxonomy slug. */
						__( 'Could not assign terms for the "%s" taxonomy.', 'royal-publisher' ),
						$tax_slug
					),
					500,
					array(
						'post_id'  => (int) $post_id,
						'taxonomy' => $tax_slug,
					)
				);
			}
		}
		return true;
	}

	private static function validate_featured_image( $media_id, $slug, $settings = null ) {
		$media_id = absint( $media_id );
		if ( ! $media_id ) {
			return true;
		}
		if ( null === $settings ) {
			$settings = self::settings();
		}
		$attachment = get_post( $media_id );
		if ( ! $attachment || 'attachment' !== $attachment->post_type || 0 !== strpos( (string) $attachment->post_mime_type, 'image/' ) ) {
			return self::error( 'rpub_invalid_featured_image', __( 'Featured media ID is not an image in the media library.', 'royal-publisher' ), 422 );
		}
		if ( ! empty( $settings['relax_featured_filename'] ) ) {
			return true;
		}
		$file = get_attached_file( $media_id );
		$base = $file ? pathinfo( basename( $file ), PATHINFO_FILENAME ) : '';
		if ( $base !== $slug ) {
			return self::error(
				'rpub_featured_filename_mismatch',
				__( 'Featured image filename must be exactly the same as the post slug.', 'royal-publisher' ),
				422,
				array( 'expected_filename_base' => $slug, 'actual_filename' => $file ? basename( $file ) : '' )
			);
		}
		return true;
	}

	private static function apply_seo( $post_id, $request ) {
		$fields = array(
			'seo_title'        => sanitize_text_field( self::str_param( $request, 'seo_title' ) ),
			'meta_description' => sanitize_textarea_field( self::str_param( $request, 'meta_description' ) ),
			'focus_keyword'    => sanitize_text_field( self::str_param( $request, 'focus_keyword' ) ),
		);
		$provided = array();
		foreach ( $fields as $key => $value ) {
			if ( null !== $request->get_param( $key ) && '' !== $value ) {
				$provided[ $key ] = $value;
			}
		}
		$plugin = self::seo_plugin();
		if ( empty( $provided ) ) {
			return array( 'plugin' => $plugin, 'written' => array(), 'warning' => null );
		}
		if ( 'none' === $plugin ) {
			return array(
				'plugin'  => $plugin,
				'written' => array(),
				'warning' => __( 'No supported SEO plugin was detected, so SEO fields were not saved.', 'royal-publisher' ),
			);
		}
		$map = ( 'rank-math' === $plugin )
			? array(
				'seo_title'        => 'rank_math_title',
				'meta_description' => 'rank_math_description',
				'focus_keyword'    => 'rank_math_focus_keyword',
			)
			: array(
				'seo_title'        => '_yoast_wpseo_title',
				'meta_description' => '_yoast_wpseo_metadesc',
				'focus_keyword'    => '_yoast_wpseo_focuskw',
			);
		$written = array();
		foreach ( $provided as $key => $value ) {
			update_post_meta( $post_id, $map[ $key ], wp_slash( $value ) );
			$written[] = $key;
		}
		return array( 'plugin' => $plugin, 'written' => $written, 'warning' => null );
	}

	private static function read_seo( $post_id ) {
		$plugin = self::seo_plugin();
		if ( 'rank-math' === $plugin ) {
			return array(
				'plugin'           => $plugin,
				'seo_title'        => (string) get_post_meta( $post_id, 'rank_math_title', true ),
				'meta_description' => (string) get_post_meta( $post_id, 'rank_math_description', true ),
				'focus_keyword'    => (string) get_post_meta( $post_id, 'rank_math_focus_keyword', true ),
			);
		}
		if ( 'yoast' === $plugin ) {
			return array(
				'plugin'           => $plugin,
				'seo_title'        => (string) get_post_meta( $post_id, '_yoast_wpseo_title', true ),
				'meta_description' => (string) get_post_meta( $post_id, '_yoast_wpseo_metadesc', true ),
				'focus_keyword'    => (string) get_post_meta( $post_id, '_yoast_wpseo_focuskw', true ),
			);
		}
		return array( 'plugin' => $plugin, 'seo_title' => '', 'meta_description' => '', 'focus_keyword' => '' );
	}

	/* ---------------------------------------------------------------------
	 * Generic opt-in custom meta whitelist
	 * ------------------------------------------------------------------- */

	private static function blocked_meta_keys() {
		$blocked = array(
			'_edit_lock',
			'_edit_last',
			'_wp_attached_file',
			'_wp_attachment_metadata',
			'_wp_attachment_image_alt',
			'_thumbnail_id',
			'_wp_page_template',
			'_wp_old_slug',
			'_wp_old_date',
			'_wp_trash_meta_status',
			'_wp_trash_meta_time',
			'_wp_desired_post_slug',
			'_encloseme',
			'_pingme',
			'_rpub_client_request_id',
			'_rpub_source',
			'_rpub_purpose',
			'rank_math_title',
			'rank_math_description',
			'rank_math_focus_keyword',
			'_yoast_wpseo_title',
			'_yoast_wpseo_metadesc',
			'_yoast_wpseo_focuskw',
		);
		$filtered = apply_filters( 'rpub_blocked_meta_keys', $blocked );
		if ( ! is_array( $filtered ) ) {
			return $blocked;
		}
		$out = array();
		foreach ( $filtered as $key ) {
			if ( is_string( $key ) && '' !== trim( $key ) ) {
				$out[] = trim( $key );
			}
		}
		return array_values( array_unique( array_merge( $blocked, $out ) ) );
	}

	private static function is_valid_meta_key( $key ) {
		return is_string( $key ) && 1 === preg_match( '/^_?[a-zA-Z0-9][a-zA-Z0-9_-]{0,126}$/', $key );
	}

	private static function parse_meta_keys_with_rejected( $raw ) {
		if ( is_string( $raw ) ) {
			$parts = preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );
			$raw   = is_array( $parts ) ? $parts : array();
		}
		if ( ! is_array( $raw ) ) {
			return array(
				'allowed'  => array(),
				'rejected' => array(),
			);
		}
		$blocked       = self::blocked_meta_keys();
		$out           = array();
		$rejected      = array();
		$rejected_seen = array();
		foreach ( $raw as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			$key = trim( $item );
			if ( '' === $key ) {
				continue;
			}
			if ( in_array( $key, $blocked, true ) ) {
				if ( ! isset( $rejected_seen[ $key ] ) ) {
					$rejected_seen[ $key ] = true;
					$rejected[]            = array(
						'key'    => sanitize_text_field( $key ),
						'reason' => 'blocked',
					);
				}
				continue;
			}
			if ( ! self::is_valid_meta_key( $key ) ) {
				if ( ! isset( $rejected_seen[ $key ] ) ) {
					$rejected_seen[ $key ] = true;
					$rejected[]            = array(
						'key'    => sanitize_text_field( $key ),
						'reason' => 'invalid',
					);
				}
				continue;
			}
			if ( count( $out ) >= 100 ) {
				break;
			}
			if ( ! in_array( $key, $out, true ) ) {
				$out[] = $key;
			}
		}
		return array(
			'allowed'  => $out,
			'rejected' => $rejected,
		);
	}

	private static function parse_meta_keys_input( $raw ) {
		$parsed = self::parse_meta_keys_with_rejected( $raw );
		return $parsed['allowed'];
	}

	private static function current_page_template( $post_id ) {
		$tpl = get_post_meta( (int) $post_id, '_wp_page_template', true );
		if ( is_string( $tpl ) && '' !== trim( $tpl ) ) {
			return trim( $tpl );
		}
		return 'default';
	}

	private static function validate_page_template_param( $request, $settings, $post_type, $post = null ) {
		$raw = $request->get_param( 'page_template' );
		if ( null === $raw ) {
			return null;
		}
		if ( empty( $settings['allow_page_template'] ) ) {
			return self::error(
				'rpub_page_template_disabled',
				__( 'Setting page_template via the API is disabled in plugin settings.', 'royal-publisher' ),
				403
			);
		}
		$allowed_templates = array_keys( self::available_page_templates( $post_type, $post ) );
		if ( ! is_string( $raw ) ) {
			return self::error(
				'rpub_invalid_page_template',
				__( 'page_template must be a valid template slug string registered for this post type.', 'royal-publisher' ),
				422,
				array(
					'post_type'              => $post_type,
					'allowed_page_templates' => $allowed_templates,
				)
			);
		}
		$value = trim( $raw );
		if ( '' === $value ) {
			$value = 'default';
		}
		if ( false !== strpos( $value, "\0" ) || false !== strpos( $value, '..' ) || false !== strpos( $value, '\\' ) || ! in_array( $value, $allowed_templates, true ) ) {
			return self::error(
				'rpub_invalid_page_template',
				sprintf(
					/* translators: %s: post type slug. */
					__( 'The requested page_template is not registered for the "%s" post type.', 'royal-publisher' ),
					$post_type
				),
				422,
				array(
					'post_type'              => $post_type,
					'allowed_page_templates' => $allowed_templates,
				)
			);
		}
		return $value;
	}

	private static function active_writable_meta_keys( $settings ) {
		$saved    = self::parse_meta_keys_input( isset( $settings['allowed_write_meta_keys'] ) ? $settings['allowed_write_meta_keys'] : array() );
		$filtered = apply_filters( 'rpub_allowed_write_meta_keys', $saved, $settings );
		return self::parse_meta_keys_input( is_array( $filtered ) ? $filtered : $saved );
	}

	private static function active_readable_meta_keys( $settings ) {
		$read_saved = self::parse_meta_keys_input( isset( $settings['allowed_read_meta_keys'] ) ? $settings['allowed_read_meta_keys'] : array() );
		$writable   = self::active_writable_meta_keys( $settings );
		$merged     = array_values( array_unique( array_merge( $read_saved, $writable ) ) );
		$filtered   = apply_filters( 'rpub_allowed_read_meta_keys', $merged, $settings );
		return self::parse_meta_keys_input( is_array( $filtered ) ? $filtered : $merged );
	}

	private static function sanitize_meta_value( $value, $depth = 0, $max_length = 10000, $raw_html = false ) {
		if ( $depth > 3 ) {
			return self::error( 'rpub_invalid_meta_value', __( 'Meta value nesting exceeds the maximum allowed depth of 3.', 'royal-publisher' ), 422 );
		}
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			if ( is_float( $value ) && ( is_nan( $value ) || is_infinite( $value ) ) ) {
				return self::error( 'rpub_invalid_meta_value', __( 'Meta numeric value must be finite.', 'royal-publisher' ), 422 );
			}
			return $value;
		}
		if ( is_string( $value ) ) {
			$max_length = self::sanitize_meta_max_length( $max_length );
			if ( mb_strlen( $value ) > $max_length ) {
				return self::error(
					'rpub_invalid_meta_value',
					sprintf(
						/* translators: %s: maximum allowed character length. */
						__( 'Meta string value must be %s characters or fewer.', 'royal-publisher' ),
						number_format_i18n( $max_length )
					),
					422
				);
			}
			if ( $raw_html ) {
				return $value;
			}
			$trimmed = trim( $value );
			if ( 1 === preg_match( '#^https?://#i', $trimmed ) && false === strpos( $trimmed, "\n" ) && false === strpos( $trimmed, "\r" ) ) {
				return esc_url_raw( $trimmed, array( 'http', 'https' ) );
			}
			return sanitize_textarea_field( $value );
		}
		if ( is_array( $value ) ) {
			if ( count( $value ) > 100 ) {
				return self::error( 'rpub_invalid_meta_value', __( 'Meta array value must contain 100 items or fewer.', 'royal-publisher' ), 422 );
			}
			$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
			$out     = array();
			foreach ( $value as $k => $v ) {
				$clean_v = self::sanitize_meta_value( $v, $depth + 1, $max_length, $raw_html );
				if ( is_wp_error( $clean_v ) ) {
					return $clean_v;
				}
				if ( $is_list ) {
					$out[] = $clean_v;
				} else {
					if ( ! is_string( $k ) || ! self::is_valid_meta_key( $k ) ) {
						return self::error( 'rpub_invalid_meta_value', __( 'Meta object contains an invalid nested key.', 'royal-publisher' ), 422 );
					}
					$out[ $k ] = $clean_v;
				}
			}
			return $out;
		}
		return self::error( 'rpub_invalid_meta_value', __( 'Meta values must be strings, numbers, booleans, arrays, or null.', 'royal-publisher' ), 422 );
	}

	private static function read_whitelisted_meta( $post_id, $meta_keys ) {
		if ( empty( $meta_keys ) ) {
			return new stdClass();
		}
		$out = array();
		foreach ( $meta_keys as $key ) {
			if ( metadata_exists( 'post', $post_id, $key ) ) {
				$val = get_post_meta( $post_id, $key, true );
			} else {
				$val = '';
			}
			$out[ $key ] = apply_filters( 'rpub_format_meta_value', $val, $key, (int) $post_id );
		}
		return $out;
	}

	private static function parse_meta_fields_param( $request, $settings, $post_id ) {
		$raw = $request->get_param( 'meta_fields' );
		if ( null === $raw ) {
			return null;
		}
		if ( ! is_array( $raw ) ) {
			return self::error( 'rpub_invalid_meta_fields', __( 'meta_fields must be a JSON object mapping allowed meta keys to values.', 'royal-publisher' ), 422 );
		}
		if ( empty( $raw ) ) {
			return array();
		}
		// Reject sequential JSON lists such as ["foo", "bar"].
		if ( array_keys( $raw ) === range( 0, count( $raw ) - 1 ) ) {
			return self::error( 'rpub_invalid_meta_fields', __( 'meta_fields must be a JSON object mapping allowed meta keys to values.', 'royal-publisher' ), 422 );
		}
		$allowed_write = self::active_writable_meta_keys( $settings );
		$blocked       = self::blocked_meta_keys();
		$rejected      = array();
		foreach ( array_keys( $raw ) as $raw_key ) {
			if ( ! is_string( $raw_key ) || ! self::is_valid_meta_key( $raw_key ) || in_array( $raw_key, $blocked, true ) || ! in_array( $raw_key, $allowed_write, true ) ) {
				$rejected[] = is_scalar( $raw_key ) ? (string) $raw_key : '(invalid-key)';
			}
		}
		if ( ! empty( $rejected ) ) {
			return self::error(
				'rpub_meta_key_not_allowed',
				__( 'One or more meta_fields keys are not allowed for writing in plugin settings.', 'royal-publisher' ),
				422,
				array( 'rejected_keys' => array_values( $rejected ) )
			);
		}
		$sanitized  = array();
		$max_length = self::sanitize_meta_max_length( $settings['meta_max_length'] );
		$raw_html   = self::raw_html_active( $settings );
		foreach ( $raw as $key => $value ) {
			$clean = self::sanitize_meta_value( $value, 0, $max_length, $raw_html );
			if ( is_wp_error( $clean ) ) {
				return self::error(
					$clean->get_error_code(),
					$clean->get_error_message(),
					422,
					array( 'meta_key' => $key )
				);
			}
			$sanitized[ $key ] = apply_filters( 'rpub_sanitize_meta_value', $clean, $key, $value, (int) $post_id );
		}
		return $sanitized;
	}

	private static function apply_meta_updates( $post_id, $meta_updates ) {
		$updated_keys      = array();
		$elementor_touched = false;
		if ( is_array( $meta_updates ) && ! empty( $meta_updates ) ) {
			foreach ( $meta_updates as $meta_key => $meta_val ) {
				update_post_meta( (int) $post_id, $meta_key, wp_slash( $meta_val ) );
				$updated_keys[] = $meta_key;
				if ( 0 === strpos( $meta_key, '_elementor_' ) ) {
					$elementor_touched = true;
				}
			}
		}
		$elementor_css = $elementor_touched ? self::regenerate_elementor_css( (int) $post_id ) : null;
		return array(
			'updated'       => $updated_keys,
			'elementor_css' => $elementor_css,
		);
	}

	private static function post_summary( $post ) {
		$categories = array();
		if ( self::post_type_supports_taxonomy( $post->post_type, 'category' ) ) {
			foreach ( get_the_category( $post->ID ) as $term ) {
				$categories[] = array( 'id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug );
			}
		}
		$tags = array();
		if ( self::post_type_supports_taxonomy( $post->post_type, 'post_tag' ) ) {
			$tag_terms = get_the_tags( $post->ID );
			if ( $tag_terms ) {
				foreach ( $tag_terms as $term ) {
					$tags[] = $term->name;
				}
			}
		}
		$taxonomies        = new stdClass();
		$active_taxonomies = self::active_allowed_taxonomies( self::settings(), $post->post_type );
		if ( ! empty( $active_taxonomies ) ) {
			$tax_map = array();
			foreach ( $active_taxonomies as $tax_slug ) {
				$terms = get_the_terms( $post->ID, $tax_slug );
				$items = array();
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term ) {
						$items[] = array(
							'id'   => (int) $term->term_id,
							'name' => $term->name,
							'slug' => $term->slug,
						);
					}
				}
				$tax_map[ $tax_slug ] = $items;
			}
			$taxonomies = $tax_map;
		}
		$thumbnail_id   = (int) get_post_thumbnail_id( $post->ID );
		$plain          = trim( wp_strip_all_tags( $post->post_content ) );
		$words          = '' === $plain ? 0 : count( preg_split( '/\s+/u', $plain ) );
		$read_meta_keys = self::active_readable_meta_keys( self::settings() );

		return array(
			'id'             => $post->ID,
			'post_type'      => $post->post_type,
			'title'          => $post->post_title,
			'slug'           => $post->post_name,
			'status'         => $post->post_status,
			'author_id'      => (int) $post->post_author,
			'excerpt'        => $post->post_excerpt,
			'categories'     => $categories,
			'tags'           => $tags,
			'taxonomies'     => $taxonomies,
			'page_template'  => self::current_page_template( $post->ID ),
			'meta'           => self::read_whitelisted_meta( $post->ID, $read_meta_keys ),
			'featured_media' => $thumbnail_id ? self::media_summary( $thumbnail_id ) : null,
			'seo'            => self::read_seo( $post->ID ),
			'content_length' => mb_strlen( $post->post_content ),
			'word_count'     => $words,
			'post_date'      => $post->post_date,
			'post_date_gmt'  => $post->post_date_gmt,
			'modified'       => $post->post_modified,
			'link'           => get_permalink( $post ),
			'preview_link'   => get_preview_post_link( $post ),
			'edit_link'      => get_edit_post_link( $post->ID, 'raw' ),
		);
	}

	private static function parse_post_date( $request, $allow_empty = true ) {
		$raw_param = $request->get_param( 'post_date' );
		if ( null === $raw_param ) {
			return null;
		}
		if ( ! is_scalar( $raw_param ) ) {
			return self::error( 'rpub_invalid_post_date', __( 'post_date must use the Y-m-d H:i:s format in site time.', 'royal-publisher' ), 422 );
		}
		$raw = trim( (string) $raw_param );
		if ( '' === $raw ) {
			if ( $allow_empty ) {
				return null;
			}
			return self::error( 'rpub_invalid_post_date', __( 'post_date must use the Y-m-d H:i:s format in site time.', 'royal-publisher' ), 422 );
		}
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $raw, wp_timezone() );
		if ( ! $dt || $dt->format( 'Y-m-d H:i:s' ) !== $raw ) {
			return self::error( 'rpub_invalid_post_date', __( 'post_date must use the Y-m-d H:i:s format in site time.', 'royal-publisher' ), 422 );
		}
		return $raw;
	}

	private static function validate_future_post_date( $post_date ) {
		if ( null === $post_date || '' === $post_date ) {
			return self::error( 'rpub_schedule_date_required', __( 'A future post_date is required to schedule a post, or enable schedule date automation in settings.', 'royal-publisher' ), 422 );
		}
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $post_date, wp_timezone() );
		if ( ! $dt || $dt->format( 'Y-m-d H:i:s' ) !== $post_date ) {
			return self::error( 'rpub_invalid_post_date', __( 'post_date must use the Y-m-d H:i:s format in site time.', 'royal-publisher' ), 422 );
		}
		// Require at least 120 seconds in the future so WordPress never auto-transitions 'future' to 'publish'.
		if ( $dt->getTimestamp() <= ( time() + 120 ) ) {
			return self::error( 'rpub_past_schedule_date', __( 'Scheduled post_date must be at least 2 minutes in the future so it cannot publish immediately.', 'royal-publisher' ), 422 );
		}
		return $dt;
	}

	private static function settings_schedule_candidate( $settings ) {
		if ( empty( $settings['schedule_enabled'] ) || '' === $settings['schedule_start_date'] ) {
			return null;
		}
		$next = (string) $settings['schedule_next_date'];
		if ( '' === $next || $next < $settings['schedule_start_date'] ) {
			$next = (string) $settings['schedule_start_date'];
		}
		$time = ! empty( $settings['schedule_time'] ) ? (string) $settings['schedule_time'] : '09:00';
		return array(
			'date'      => $next,
			'post_date' => $next . ' ' . $time . ':00',
		);
	}

	private static function advance_schedule_next_date( $used_date_ymd ) {
		$settings = self::settings();
		if ( empty( $settings['schedule_enabled'] ) ) {
			return;
		}
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d', $used_date_ymd, wp_timezone() );
		if ( ! $dt ) {
			return;
		}
		$interval                       = max( 1, min( 30, (int) $settings['schedule_interval_days'] ) );
		$settings['schedule_next_date'] = $dt->modify( '+' . $interval . ' days' )->format( 'Y-m-d' );
		self::save_settings( $settings );
	}

	private static function validate_slug( $slug ) {
		if ( ! is_string( $slug ) || 1 !== preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) || strlen( $slug ) > 200 ) {
			return self::error( 'rpub_invalid_slug', __( 'Slug must be lowercase letters, numbers and single dashes only.', 'royal-publisher' ), 422 );
		}
		return true;
	}
}
