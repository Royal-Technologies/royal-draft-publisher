<?php
/**
 * Defaults, status/post-type helpers, and option sanitizers.
 *
 * @package RoyalPublisher
 */

defined( 'ABSPATH' ) || exit;

trait Royal_Publisher_Settings {

	private static function defaults() {
		return array(
			'enabled'                => false,
			'key_hash'               => '',
			'key_prefix'             => '',
			'key_created'            => '',
			'author_id'              => 0,
			'max_image_mb'           => 5,
			'hourly_limit'           => 120,
			'post_type'              => 'post',
			'allowed_post_types'     => null,
			'post_mode'              => 'draft',
			'allowed_statuses'       => null,
			'default_status'         => '',
			'allow_create'           => true,
			'allow_edit'             => true,
			'allow_edit_published'   => false,
			'schedule_enabled'       => false,
			'schedule_start_date'    => '',
			'schedule_time'          => '09:00',
			'schedule_interval_days' => 1,
			'schedule_next_date'      => '',
			'allowed_taxonomies'      => array(),
			'allowed_read_meta_keys'  => array(),
			'allowed_write_meta_keys' => array(),
			'meta_max_length'         => 10000,
			'auto_create_terms'       => false,
			'allow_raw_html'          => false,
			'relax_featured_filename'    => false,
			'allow_page_template'        => false,
			'allow_menu_management'      => false,
			'allow_taxonomy_management'  => false,
			'allowed_managed_taxonomies' => array(),
			'allow_elementor_discovery'  => false,
			'allow_public_docs'          => false,
		);
	}

	private static function sanitize_post_mode( $mode ) {
		return in_array( $mode, array( 'draft', 'future', 'both', 'publish', 'all', 'custom' ), true ) ? $mode : 'draft';
	}

	private static function supported_post_statuses() {
		return array( 'draft', 'future', 'publish' );
	}

	private static function status_label( $status ) {
		if ( 'future' === $status ) {
			return __( 'Schedule', 'royal-publisher' );
		}
		if ( 'publish' === $status ) {
			return __( 'Publish', 'royal-publisher' );
		}
		return __( 'Draft', 'royal-publisher' );
	}

	private static function sanitize_allowed_statuses( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$supported = self::supported_post_statuses();
		$out       = array();
		foreach ( $raw as $status ) {
			if ( ! is_scalar( $status ) ) {
				continue;
			}
			$status = sanitize_key( (string) $status );
			if ( in_array( $status, $supported, true ) ) {
				$out[] = $status;
			}
		}
		// Keep canonical order: draft, future, publish.
		return array_values( array_intersect( $supported, array_unique( $out ) ) );
	}

	private static function active_allowed_statuses( $settings ) {
		if ( isset( $settings['allowed_statuses'] ) && is_array( $settings['allowed_statuses'] ) ) {
			$sanitized = self::sanitize_allowed_statuses( $settings['allowed_statuses'] );
			if ( ! empty( $sanitized ) ) {
				return $sanitized;
			}
		}
		return self::allowed_post_statuses( isset( $settings['post_mode'] ) ? $settings['post_mode'] : 'draft' );
	}

	private static function default_post_status( $settings ) {
		$allowed = self::active_allowed_statuses( $settings );
		$saved   = isset( $settings['default_status'] ) && is_scalar( $settings['default_status'] )
			? sanitize_key( (string) $settings['default_status'] )
			: '';
		if ( '' !== $saved && in_array( $saved, $allowed, true ) ) {
			return $saved;
		}
		if ( in_array( 'draft', $allowed, true ) ) {
			return 'draft';
		}
		return ! empty( $allowed ) ? $allowed[0] : 'draft';
	}

	private static function derive_post_mode( $allowed_statuses ) {
		$allowed = self::sanitize_allowed_statuses( $allowed_statuses );
		if ( array( 'draft' ) === $allowed ) {
			return 'draft';
		}
		if ( array( 'future' ) === $allowed ) {
			return 'future';
		}
		if ( array( 'draft', 'future' ) === $allowed ) {
			return 'both';
		}
		if ( array( 'publish' ) === $allowed ) {
			return 'publish';
		}
		if ( array( 'draft', 'future', 'publish' ) === $allowed ) {
			return 'all';
		}
		return 'custom';
	}

	private static function requires_publish_capability( $settings_or_statuses, $allow_edit_published = null ) {
		if ( is_array( $settings_or_statuses ) && array_key_exists( 'post_mode', $settings_or_statuses ) ) {
			$statuses = self::active_allowed_statuses( $settings_or_statuses );
			$edit_pub = ! empty( $settings_or_statuses['allow_edit_published'] );
		} else {
			$statuses = self::sanitize_allowed_statuses( is_array( $settings_or_statuses ) ? $settings_or_statuses : array() );
			$edit_pub = (bool) $allow_edit_published;
		}
		return $edit_pub || in_array( 'future', $statuses, true ) || in_array( 'publish', $statuses, true );
	}

	private static function excluded_post_types() {
		return array(
			'attachment',
			'revision',
			'nav_menu_item',
			'custom_css',
			'customize_changeset',
			'oembed_cache',
			'user_request',
			'wp_block',
			'wp_template',
			'wp_template_part',
			'wp_global_styles',
			'wp_navigation',
			'wp_font_family',
			'wp_font_face',
			'acf-field-group',
			'acf-field',
			'acf-post-type',
			'acf-taxonomy',
			'acf-ui-options-page',
			'elementor_library',
		);
	}

	private static function sanitize_post_type( $post_type ) {
		$slug = is_scalar( $post_type ) ? sanitize_key( (string) $post_type ) : '';
		return '' !== $slug ? $slug : 'post';
	}

	private static function configured_post_type( $settings ) {
		return self::sanitize_post_type( isset( $settings['post_type'] ) ? $settings['post_type'] : 'post' );
	}

	private static function saved_allowed_post_types( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$excluded = self::excluded_post_types();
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

	private static function raw_allowed_post_types_from_settings( $settings ) {
		if ( isset( $settings['allowed_post_types'] ) && is_array( $settings['allowed_post_types'] ) ) {
			$saved = self::saved_allowed_post_types( $settings['allowed_post_types'] );
			if ( ! empty( $saved ) ) {
				return $saved;
			}
		}
		return array( self::configured_post_type( $settings ) );
	}

	private static function active_allowed_post_types( $settings ) {
		$available = array_keys( self::available_post_types() );
		$saved     = self::raw_allowed_post_types_from_settings( $settings );
		return array_values( array_intersect( $saved, $available ) );
	}

	private static function unavailable_saved_post_types( $settings ) {
		$available = array_keys( self::available_post_types() );
		$saved     = self::raw_allowed_post_types_from_settings( $settings );
		return array_values( array_diff( $saved, $available ) );
	}

	private static function default_post_type( $settings ) {
		$allowed = self::active_allowed_post_types( $settings );
		$saved   = self::configured_post_type( $settings );
		if ( in_array( $saved, $allowed, true ) ) {
			return $saved;
		}
		return ! empty( $allowed ) ? $allowed[0] : $saved;
	}

	private static function post_types_kpi_label( $allowed_post_types, $default_post_type ) {
		$count = count( $allowed_post_types );
		if ( 0 === $count ) {
			return self::post_type_label( $default_post_type );
		}
		if ( 1 === $count ) {
			return self::post_type_label( $allowed_post_types[0] );
		}
		return sprintf(
			/* translators: 1: default post type label, 2: number of additional allowed post types. */
			__( '%1$s +%2$d', 'royal-publisher' ),
			self::post_type_label( $default_post_type ),
			$count - 1
		);
	}

	private static function is_custom_post_type( $pto ) {
		return is_object( $pto ) && empty( $pto->_builtin );
	}

	private static function missing_author_caps_for_types( $user_id, $post_types, $require_publish = false ) {
		$missing_edit    = array();
		$missing_publish = array();
		foreach ( $post_types as $pt_slug ) {
			if ( ! self::valid_author( $user_id, false, $pt_slug ) ) {
				$missing_edit[] = $pt_slug;
			} elseif ( $require_publish && ! self::valid_author( $user_id, true, $pt_slug ) ) {
				$missing_publish[] = $pt_slug;
			}
		}
		return array(
			'edit'    => $missing_edit,
			'publish' => $missing_publish,
		);
	}

	private static function resolve_request_post_type( $request, $settings ) {
		$allowed = self::active_allowed_post_types( $settings );
		if ( empty( $allowed ) ) {
			return self::post_type_unavailable_error( self::configured_post_type( $settings ) );
		}
		$raw = $request->get_param( 'post_type' );
		if ( null === $raw ) {
			return self::default_post_type( $settings );
		}
		if ( ! is_string( $raw ) ) {
			return self::error(
				'rpub_post_type_not_allowed',
				__( 'post_type must be a valid enabled post type slug string.', 'royal-publisher' ),
				422,
				array( 'allowed_post_types' => $allowed )
			);
		}
		$slug = sanitize_key( $raw );
		if ( '' === $slug || $slug !== $raw || ! in_array( $slug, $allowed, true ) ) {
			return self::error(
				'rpub_post_type_not_allowed',
				sprintf(
					/* translators: %s: post type slug. */
					__( 'Post type "%s" is not enabled in plugin settings.', 'royal-publisher' ),
					$raw
				),
				422,
				array(
					'post_type'          => $raw,
					'allowed_post_types' => $allowed,
				)
			);
		}
		return $slug;
	}

	private static function available_page_templates( $post_type, $post = null ) {
		$templates = array(
			'default' => __( 'Default template', 'royal-publisher' ),
		);
		$theme = function_exists( 'wp_get_theme' ) ? wp_get_theme() : null;
		if ( is_object( $theme ) && method_exists( $theme, 'get_page_templates' ) ) {
			$registered = $theme->get_page_templates( $post, (string) $post_type );
			if ( is_array( $registered ) ) {
				foreach ( $registered as $file => $label ) {
					$file = is_string( $file ) ? trim( $file ) : '';
					if ( '' === $file || 'default' === $file ) {
						continue;
					}
					if ( false !== strpos( $file, "\0" ) || false !== strpos( $file, '..' ) || false !== strpos( $file, '\\' ) ) {
						continue;
					}
					$templates[ $file ] = is_string( $label ) && '' !== trim( $label ) ? trim( $label ) : $file;
				}
			}
		}
		return $templates;
	}

	private static function ping_post_types_payload( $allowed_post_types ) {
		$out = array();
		foreach ( $allowed_post_types as $pt_slug ) {
			$tax_slugs = array_keys( self::available_custom_taxonomies( $pt_slug ) );
			$out[]     = array(
				'slug'                => $pt_slug,
				'label'               => self::post_type_label( $pt_slug ),
				'supports_categories' => self::post_type_supports_taxonomy( $pt_slug, 'category' ),
				'supports_tags'       => self::post_type_supports_taxonomy( $pt_slug, 'post_tag' ),
				'custom_taxonomies'   => $tax_slugs,
				'page_templates'      => array_keys( self::available_page_templates( $pt_slug ) ),
			);
		}
		return $out;
	}

	private static function available_post_types() {
		$all      = get_post_types( array(), 'objects' );
		$excluded = self::excluded_post_types();
		$out      = array();
		if ( is_array( $all ) ) {
			foreach ( $all as $slug => $pto ) {
				if ( ! is_object( $pto ) ) {
					continue;
				}
				$slug = sanitize_key( (string) $slug );
				if ( '' === $slug || in_array( $slug, $excluded, true ) ) {
					continue;
				}
				if ( empty( $pto->show_ui ) && empty( $pto->public ) && 'post' !== $slug ) {
					continue;
				}
				$out[ $slug ] = $pto;
			}
		}
		$ordered = array();
		foreach ( array( 'post', 'page' ) as $core_type ) {
			if ( isset( $out[ $core_type ] ) ) {
				$ordered[ $core_type ] = $out[ $core_type ];
				unset( $out[ $core_type ] );
			}
		}
		ksort( $out );
		return array_merge( $ordered, $out );
	}

	private static function is_post_type_available( $post_type ) {
		$post_type = self::sanitize_post_type( $post_type );
		return array_key_exists( $post_type, self::available_post_types() );
	}

	private static function english_label_from_slug( $slug ) {
		return ucwords( trim( str_replace( array( '-', '_' ), ' ', (string) $slug ) ) );
	}

	private static function post_type_label( $post_type ) {
		$post_type = self::sanitize_post_type( $post_type );
		if ( 'post' === $post_type ) {
			return __( 'Post', 'royal-publisher' );
		}
		if ( 'page' === $post_type ) {
			return __( 'Page', 'royal-publisher' );
		}
		$types = self::available_post_types();
		if ( isset( $types[ $post_type ] ) ) {
			$pto = $types[ $post_type ];
			foreach ( array( 'singular_name', 'name' ) as $prop ) {
				if ( isset( $pto->labels->$prop ) && is_string( $pto->labels->$prop ) && '' !== trim( $pto->labels->$prop ) ) {
					$label = trim( $pto->labels->$prop );
					// Avoid leaking another plugin's or WordPress core's Bengali translation into the default English UI.
					if ( 1 !== preg_match( '/[\x{0980}-\x{09FF}]/u', $label ) ) {
						return $label;
					}
				}
			}
		}
		return self::english_label_from_slug( $post_type );
	}

	private static function taxonomy_label( $tax_slug, $tax_obj ) {
		$tax_slug = sanitize_key( (string) $tax_slug );
		if ( 'language' === $tax_slug ) {
			return __( 'Languages', 'royal-publisher' );
		}
		if ( is_object( $tax_obj ) && isset( $tax_obj->labels->name ) && is_string( $tax_obj->labels->name ) && '' !== trim( $tax_obj->labels->name ) ) {
			$label = trim( $tax_obj->labels->name );
			if ( 1 !== preg_match( '/[\x{0980}-\x{09FF}]/u', $label ) ) {
				return $label;
			}
		}
		return self::english_label_from_slug( $tax_slug );
	}

	private static function post_type_caps( $post_type ) {
		$post_type = self::sanitize_post_type( $post_type );
		$pto       = post_type_exists( $post_type ) ? get_post_type_object( $post_type ) : null;
		$edit      = ( $pto && isset( $pto->cap->edit_posts ) && is_string( $pto->cap->edit_posts ) && '' !== $pto->cap->edit_posts )
			? $pto->cap->edit_posts
			: 'edit_posts';
		$publish   = ( $pto && isset( $pto->cap->publish_posts ) && is_string( $pto->cap->publish_posts ) && '' !== $pto->cap->publish_posts )
			? $pto->cap->publish_posts
			: 'publish_posts';
		return array(
			'edit'    => $edit,
			'publish' => $publish,
		);
	}

	private static function post_type_supports_taxonomy( $post_type, $taxonomy ) {
		$post_type = self::sanitize_post_type( $post_type );
		return taxonomy_exists( $taxonomy ) && is_object_in_taxonomy( $post_type, $taxonomy );
	}

	private static function post_type_unavailable_error( $post_type ) {
		return self::error(
			'rpub_post_type_unavailable',
			sprintf(
				/* translators: %s: post type slug. */
				__( 'The configured post type "%s" is not currently registered or available on this site.', 'royal-publisher' ),
				$post_type
			),
			422,
			array( 'post_type' => $post_type )
		);
	}

	private static function post_type_taxonomies_data( $post_type ) {
		$items = array();
		foreach ( self::available_custom_taxonomies( $post_type ) as $tax_slug => $tax_obj ) {
			$tax_label  = self::taxonomy_label( $tax_slug, $tax_obj );
			$term_count = wp_count_terms( array( 'taxonomy' => $tax_slug, 'hide_empty' => false ) );
			$term_count = is_wp_error( $term_count ) ? 0 : (int) $term_count;
			$items[]    = array(
				'slug'       => $tax_slug,
				'label'      => $tax_label,
				'term_count' => $term_count,
			);
		}
		return $items;
	}

	private static function post_types_ui_map() {
		$map = array();
		foreach ( self::available_post_types() as $slug => $pto ) {
			$map[ $slug ] = array(
				'label'               => self::post_type_label( $slug ),
				'is_custom'           => self::is_custom_post_type( $pto ),
				'supports_categories' => self::post_type_supports_taxonomy( $slug, 'category' ),
				'supports_tags'       => self::post_type_supports_taxonomy( $slug, 'post_tag' ),
				'taxonomies'          => self::post_type_taxonomies_data( $slug ),
			);
		}
		return $map;
	}

	private static function sanitize_hourly_limit( $limit ) {
		$limit = absint( $limit );
		if ( $limit < 1 ) {
			return 120;
		}
		return max( 10, min( 5000, $limit ) );
	}

	private static function sanitize_meta_max_length( $length ) {
		$length = absint( $length );
		if ( $length < 1 ) {
			return 10000;
		}
		return max( 1000, min( 200000, $length ) );
	}

	/**
	 * Raw HTML mode is effective only when enabled and the configured author may post unfiltered HTML.
	 */
	private static function raw_html_active( $settings ) {
		return ! empty( $settings['allow_raw_html'] ) && user_can( (int) $settings['author_id'], 'unfiltered_html' );
	}

	private static function allowed_post_statuses( $post_mode ) {
		$post_mode = self::sanitize_post_mode( $post_mode );
		if ( 'future' === $post_mode ) {
			return array( 'future' );
		}
		if ( 'both' === $post_mode ) {
			return array( 'draft', 'future' );
		}
		if ( 'publish' === $post_mode ) {
			return array( 'publish' );
		}
		if ( 'all' === $post_mode ) {
			return array( 'draft', 'future', 'publish' );
		}
		return array( 'draft' );
	}

	private static function mode_label( $post_mode, $allowed_statuses = null ) {
		if ( is_array( $allowed_statuses ) && ! empty( $allowed_statuses ) ) {
			$statuses = self::sanitize_allowed_statuses( $allowed_statuses );
		} else {
			$statuses = self::allowed_post_statuses( $post_mode );
		}
		if ( array( 'draft' ) === $statuses ) {
			return __( 'Draft-Only', 'royal-publisher' );
		}
		if ( array( 'future' ) === $statuses ) {
			return __( 'Schedule-Only', 'royal-publisher' );
		}
		if ( array( 'publish' ) === $statuses ) {
			return __( 'Publish-Only', 'royal-publisher' );
		}
		if ( array( 'draft', 'future' ) === $statuses ) {
			return __( 'Draft & Schedule', 'royal-publisher' );
		}
		if ( array( 'draft', 'publish' ) === $statuses ) {
			return __( 'Draft & Publish', 'royal-publisher' );
		}
		if ( array( 'future', 'publish' ) === $statuses ) {
			return __( 'Schedule & Publish', 'royal-publisher' );
		}
		if ( array( 'draft', 'future', 'publish' ) === $statuses ) {
			return __( 'Draft, Schedule & Publish', 'royal-publisher' );
		}
		return __( 'Custom Statuses', 'royal-publisher' );
	}

	private static function maybe_migrate_legacy_settings() {
		$legacy = get_option( 'rdp_settings', false );
		if ( ! is_array( $legacy ) || empty( $legacy ) ) {
			return array();
		}
		$defaults = self::defaults();
		$migrated = $defaults;
		// Never silently re-enable or reuse a legacy API key hash across the rename.
		$skip_keys = array( 'enabled', 'key_hash', 'key_prefix', 'key_created' );
		foreach ( $defaults as $key => $default_val ) {
			if ( in_array( $key, $skip_keys, true ) ) {
				continue;
			}
			if ( array_key_exists( $key, $legacy ) ) {
				$migrated[ $key ] = $legacy[ $key ];
			}
		}
		$existing = get_option( RPUB_OPTION, false );
		if ( false === $existing ) {
			add_option( RPUB_OPTION, $migrated, '', false );
		} elseif ( ! is_array( $existing ) || empty( $existing ) ) {
			update_option( RPUB_OPTION, $migrated, false );
		}
		return $migrated;
	}

	private static function settings() {
		$saved = get_option( RPUB_OPTION, false );
		if ( false === $saved || ! is_array( $saved ) || empty( $saved ) ) {
			$saved = self::maybe_migrate_legacy_settings();
		}
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	private static function save_settings( $settings ) {
		update_option( RPUB_OPTION, $settings, false );
	}
}
