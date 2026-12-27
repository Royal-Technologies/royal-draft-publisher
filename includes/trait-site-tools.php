<?php
/**
 * Opt-in menu management, managed taxonomy terms, and Elementor widget discovery.
 *
 * @package RoyalPublisher
 */

defined( 'ABSPATH' ) || exit;

trait Royal_Publisher_Site_Tools {

	/* ---------------------------------------------------------------------
	 * Managed taxonomy helpers
	 * ------------------------------------------------------------------- */

	private static function excluded_managed_taxonomies() {
		return array(
			'nav_menu',
			'link_category',
			'post_format',
			'wp_theme',
			'wp_template_part_area',
			'wp_pattern_category',
			'post_translations',
			'term_language',
			'term_translations',
		);
	}

	private static function available_managed_taxonomies() {
		$all      = get_taxonomies( array(), 'objects' );
		$excluded = self::excluded_managed_taxonomies();
		$out      = array();
		if ( is_array( $all ) ) {
			foreach ( $all as $slug => $tax ) {
				if ( ! is_object( $tax ) ) {
					continue;
				}
				$slug = sanitize_key( (string) $slug );
				if ( '' === $slug || in_array( $slug, $excluded, true ) ) {
					continue;
				}
				if ( empty( $tax->show_ui ) && empty( $tax->public ) && 'product_cat' !== $slug ) {
					continue;
				}
				$out[ $slug ] = $tax;
			}
		}
		$ordered = array();
		foreach ( array( 'product_cat', 'product_tag', 'category', 'post_tag' ) as $priority ) {
			if ( isset( $out[ $priority ] ) ) {
				$ordered[ $priority ] = $out[ $priority ];
				unset( $out[ $priority ] );
			}
		}
		ksort( $out );
		return array_merge( $ordered, $out );
	}

	private static function saved_allowed_managed_taxonomies( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$excluded = self::excluded_managed_taxonomies();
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

	private static function sanitize_allowed_managed_taxonomies_for_save( $raw ) {
		$available = array_keys( self::available_managed_taxonomies() );
		$saved     = self::saved_allowed_managed_taxonomies( $raw );
		return array_values( array_intersect( $saved, $available ) );
	}

	private static function active_allowed_managed_taxonomies( $settings ) {
		$available = array_keys( self::available_managed_taxonomies() );
		$saved     = self::saved_allowed_managed_taxonomies( isset( $settings['allowed_managed_taxonomies'] ) ? $settings['allowed_managed_taxonomies'] : array() );
		return array_values( array_intersect( $saved, $available ) );
	}

	private static function format_managed_term( $term, $taxonomy ) {
		$link = get_term_link( $term, $taxonomy );
		return array(
			'id'          => (int) $term->term_id,
			'taxonomy'    => (string) $taxonomy,
			'name'        => (string) $term->name,
			'slug'        => (string) $term->slug,
			'parent_id'   => (int) $term->parent,
			'count'       => (int) $term->count,
			'link'        => is_wp_error( $link ) ? '' : (string) $link,
			'description' => (string) $term->description,
		);
	}

	private static function find_term_by_request_id( $request_id, $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 1,
				'meta_key'   => '_rpub_client_request_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small lookup by unique request ID.
				'meta_value' => $request_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small lookup by unique request ID.
			)
		);
		if ( is_wp_error( $terms ) || empty( $terms ) || ! is_object( $terms[0] ) ) {
			return null;
		}
		return $terms[0];
	}

	/* ---------------------------------------------------------------------
	 * Menu helpers
	 * ------------------------------------------------------------------- */

	private static function menu_locations_by_id() {
		$by_id     = array();
		$locations = get_nav_menu_locations();
		if ( is_array( $locations ) ) {
			foreach ( $locations as $location => $menu_id ) {
				$menu_id = (int) $menu_id;
				if ( $menu_id > 0 ) {
					if ( ! isset( $by_id[ $menu_id ] ) ) {
						$by_id[ $menu_id ] = array();
					}
					$by_id[ $menu_id ][] = (string) $location;
				}
			}
		}
		return $by_id;
	}

	private static function format_menu( $menu, $locations_by_id = null, $item_count = null ) {
		if ( null === $locations_by_id ) {
			$locations_by_id = self::menu_locations_by_id();
		}
		$menu_id = (int) $menu->term_id;
		if ( null === $item_count ) {
			$items      = wp_get_nav_menu_items( $menu_id, array( 'update_post_term_cache' => false ) );
			$item_count = is_array( $items ) ? count( $items ) : (int) $menu->count;
		}
		return array(
			'id'         => $menu_id,
			'name'       => (string) $menu->name,
			'slug'       => (string) $menu->slug,
			'locations'  => isset( $locations_by_id[ $menu_id ] ) ? array_values( $locations_by_id[ $menu_id ] ) : array(),
			'item_count' => (int) $item_count,
		);
	}

	private static function menus_list_payload() {
		$menus           = wp_get_nav_menus();
		$locations_by_id = self::menu_locations_by_id();
		$out             = array();
		if ( is_array( $menus ) ) {
			foreach ( $menus as $menu ) {
				$out[] = self::format_menu( $menu, $locations_by_id );
			}
		}
		return $out;
	}

	private static function sanitize_mega_menu_meta_value( $value, $depth = 0 ) {
		if ( $depth > 3 ) {
			return null;
		}
		if ( is_null( $value ) || is_bool( $value ) || is_int( $value ) || is_float( $value ) || is_string( $value ) ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				if ( is_object( $v ) ) {
					continue;
				}
				$out[ $k ] = self::sanitize_mega_menu_meta_value( $v, $depth + 1 );
			}
			return $out;
		}
		return null;
	}

	private static function wp_core_menu_item_meta_keys() {
		return array(
			'_menu_item_type',
			'_menu_item_menu_item_parent',
			'_menu_item_object_id',
			'_menu_item_object',
			'_menu_item_target',
			'_menu_item_classes',
			'_menu_item_xfn',
			'_menu_item_url',
			'_menu_item_orphaned',
		);
	}

	private static function theme_mega_menu_meta_keys() {
		return array(
			'_menu_item_design',
			'_menu_item_width',
			'_menu_item_height',
			'_menu_item_padding',
			'_menu_item_block',
		);
	}

	private static function allowed_menu_item_designs() {
		return array( 'default', 'full-width', 'full-height', 'set-sizes', 'sized', 'aside' );
	}

	private static function normalize_menu_item_design( $design ) {
		$design = sanitize_key( (string) $design );
		if ( 'set-sizes' === $design ) {
			return 'sized';
		}
		return $design;
	}

	private static function menu_item_accepted_fields( $is_create = false ) {
		$fields = array(
			'title',
			'url',
			'object_type',
			'object_id',
			'parent_id',
			'menu_order',
			'css_classes',
			'target',
			'attr_title',
			'description',
			'mega_menu',
			'design',
			'dropdown_design',
			'dropdown_width',
			'dropdown_height',
			'dropdown_padding',
			'html_block_id',
		);
		if ( $is_create ) {
			$fields[] = 'client_request_id';
		}
		return $fields;
	}

	private static function unknown_menu_item_fields( $request, $is_create = false ) {
		$raw_keys = array();
		if ( method_exists( $request, 'get_json_params' ) ) {
			$json = $request->get_json_params();
			if ( is_array( $json ) ) {
				$raw_keys = array_merge( $raw_keys, array_keys( $json ) );
			}
		}
		if ( method_exists( $request, 'get_body_params' ) ) {
			$body = $request->get_body_params();
			if ( is_array( $body ) ) {
				$raw_keys = array_merge( $raw_keys, array_keys( $body ) );
			}
		}
		$accepted = self::menu_item_accepted_fields( $is_create );
		$unknown  = array();
		foreach ( $raw_keys as $key ) {
			$key = (string) $key;
			if ( ! in_array( $key, $accepted, true ) && ! in_array( $key, $unknown, true ) ) {
				$unknown[] = sanitize_text_field( $key );
			}
		}
		return $unknown;
	}

	private static function parse_menu_dimension_value( $raw, $field_name, $max = 5000 ) {
		if ( null === $raw ) {
			return '';
		}
		if ( ! is_scalar( $raw ) ) {
			return self::error(
				'rpub_invalid_menu_dimension',
				sprintf(
					/* translators: %s: field name. */
					__( '%s must be a non-negative pixel integer or empty string.', 'royal-publisher' ),
					$field_name
				),
				422
			);
		}
		$str = trim( (string) $raw );
		if ( '' === $str ) {
			return '';
		}
		$str = preg_replace( '/px$/i', '', $str );
		$str = trim( (string) $str );
		if ( 1 !== preg_match( '/^\d+$/', $str ) ) {
			return self::error(
				'rpub_invalid_menu_dimension',
				sprintf(
					/* translators: %s: field name. */
					__( '%s must be a non-negative pixel integer or empty string.', 'royal-publisher' ),
					$field_name
				),
				422
			);
		}
		$num = (int) $str;
		if ( $num < 0 || $num > $max ) {
			return self::error(
				'rpub_invalid_menu_dimension',
				sprintf(
					/* translators: 1: field name, 2: max value. */
					__( '%1$s must be between 0 and %2$d.', 'royal-publisher' ),
					$field_name,
					$max
				),
				422
			);
		}
		return (string) $num;
	}

	private static function request_has_param_key( $request, $key ) {
		if ( method_exists( $request, 'has_param' ) && $request->has_param( $key ) ) {
			return true;
		}
		if ( method_exists( $request, 'get_json_params' ) ) {
			$json = $request->get_json_params();
			if ( is_array( $json ) && array_key_exists( $key, $json ) ) {
				return true;
			}
		}
		if ( method_exists( $request, 'get_body_params' ) ) {
			$body = $request->get_body_params();
			if ( is_array( $body ) && array_key_exists( $key, $body ) ) {
				return true;
			}
		}
		return null !== $request->get_param( $key );
	}

	private static function parse_theme_menu_fields_param( $request ) {
		$fields          = array();
		$has_design      = self::request_has_param_key( $request, 'design' );
		$has_dd_design   = self::request_has_param_key( $request, 'dropdown_design' );
		$allowed_designs = self::allowed_menu_item_designs();

		if ( $has_design || $has_dd_design ) {
			$design_val    = null;
			$dd_design_val = null;
			if ( $has_design ) {
				$raw_d = $request->get_param( 'design' );
				if ( null === $raw_d ) {
					$design_val = '';
				} elseif ( ! is_scalar( $raw_d ) ) {
					return self::error(
						'rpub_invalid_menu_design',
						__( 'design must be one of: default, full-width, full-height, set-sizes, sized, aside (or empty string to clear).', 'royal-publisher' ),
						422,
						array( 'allowed_designs' => $allowed_designs )
					);
				} else {
					$trim_d = trim( (string) $raw_d );
					if ( '' === $trim_d ) {
						$design_val = '';
					} else {
						$norm_d = sanitize_key( $trim_d );
						if ( ! in_array( $norm_d, $allowed_designs, true ) ) {
							return self::error(
								'rpub_invalid_menu_design',
								__( 'design must be one of: default, full-width, full-height, set-sizes, sized, aside (or empty string to clear).', 'royal-publisher' ),
								422,
								array( 'allowed_designs' => $allowed_designs )
							);
						}
						$design_val = self::normalize_menu_item_design( $norm_d );
					}
				}
			}
			if ( $has_dd_design ) {
				$raw_dd = $request->get_param( 'dropdown_design' );
				if ( null === $raw_dd ) {
					$dd_design_val = '';
				} elseif ( ! is_scalar( $raw_dd ) ) {
					return self::error(
						'rpub_invalid_menu_design',
						__( 'dropdown_design must be one of: default, full-width, full-height, set-sizes, sized, aside (or empty string to clear).', 'royal-publisher' ),
						422,
						array( 'allowed_designs' => $allowed_designs )
					);
				} else {
					$trim_dd = trim( (string) $raw_dd );
					if ( '' === $trim_dd ) {
						$dd_design_val = '';
					} else {
						$norm_dd = sanitize_key( $trim_dd );
						if ( ! in_array( $norm_dd, $allowed_designs, true ) ) {
							return self::error(
								'rpub_invalid_menu_design',
								__( 'dropdown_design must be one of: default, full-width, full-height, set-sizes, sized, aside (or empty string to clear).', 'royal-publisher' ),
								422,
								array( 'allowed_designs' => $allowed_designs )
							);
						}
						$dd_design_val = self::normalize_menu_item_design( $norm_dd );
					}
				}
			}
			if ( $has_design && $has_dd_design && $design_val !== $dd_design_val ) {
				return self::error(
					'rpub_conflicting_menu_design',
					__( 'Provide either design or dropdown_design, or pass matching values.', 'royal-publisher' ),
					422
				);
			}
			$fields['_menu_item_design'] = $has_design ? $design_val : $dd_design_val;
		}

		if ( self::request_has_param_key( $request, 'dropdown_width' ) ) {
			$width = self::parse_menu_dimension_value( $request->get_param( 'dropdown_width' ), 'dropdown_width', 5000 );
			if ( is_wp_error( $width ) ) {
				return $width;
			}
			$fields['_menu_item_width'] = ( '0' === $width ) ? '' : $width;
		}

		if ( self::request_has_param_key( $request, 'dropdown_height' ) ) {
			$height = self::parse_menu_dimension_value( $request->get_param( 'dropdown_height' ), 'dropdown_height', 5000 );
			if ( is_wp_error( $height ) ) {
				return $height;
			}
			$fields['_menu_item_height'] = ( '0' === $height ) ? '' : $height;
		}

		if ( self::request_has_param_key( $request, 'dropdown_padding' ) ) {
			$padding = self::parse_menu_dimension_value( $request->get_param( 'dropdown_padding' ), 'dropdown_padding', 500 );
			if ( is_wp_error( $padding ) ) {
				return $padding;
			}
			// Preserve explicit "0" padding because themes like Royal-Mart/WoodMart treat "0" as zero padding.
			$fields['_menu_item_padding'] = $padding;
		}

		if ( self::request_has_param_key( $request, 'html_block_id' ) ) {
			$raw_block = $request->get_param( 'html_block_id' );
			if ( null === $raw_block || '' === $raw_block || 0 === $raw_block || '0' === $raw_block ) {
				$fields['_menu_item_block'] = '';
			} else {
				if ( ! is_scalar( $raw_block ) || ! is_numeric( $raw_block ) ) {
					return self::error( 'rpub_invalid_html_block_id', __( 'html_block_id must be a valid post ID integer or 0 to clear.', 'royal-publisher' ), 422 );
				}
				$block_id = absint( $raw_block );
				$block    = $block_id > 0 ? get_post( $block_id ) : null;
				if ( ! $block || in_array( $block->post_type, array( 'nav_menu_item', 'revision', 'attachment' ), true ) || 'trash' === $block->post_status ) {
					return self::error( 'rpub_invalid_html_block_id', __( 'The specified html_block_id does not reference a valid HTML block post.', 'royal-publisher' ), 422 );
				}
				$fields['_menu_item_block'] = (string) $block_id;
			}
		}

		return $fields;
	}

	private static function apply_theme_menu_fields( $item_id, $theme_fields, $mega_menu = null ) {
		$item_id = (int) $item_id;
		$applied = is_array( $theme_fields ) ? $theme_fields : array();

		// When mega_menu.enabled is true and caller did not explicitly pass design/dropdown_design,
		// automatically sync the theme's _menu_item_design meta so the wide mega menu actually renders.
		if ( is_array( $mega_menu ) && ! empty( $mega_menu['enabled'] ) && ! array_key_exists( '_menu_item_design', $applied ) ) {
			$layout = isset( $mega_menu['layout'] ) ? (string) $mega_menu['layout'] : '';
			$norm   = self::normalize_menu_item_design( $layout );
			if ( in_array( $norm, array( 'full-width', 'full-height', 'sized', 'aside' ), true ) ) {
				$applied['_menu_item_design'] = $norm;
			} else {
				$current_design = (string) get_post_meta( $item_id, '_menu_item_design', true );
				if ( '' === $current_design || 'default' === $current_design ) {
					$applied['_menu_item_design'] = 'full-width';
				}
			}
		}

		foreach ( $applied as $meta_key => $meta_val ) {
			if ( '' === $meta_val ) {
				delete_post_meta( $item_id, $meta_key );
			} else {
				update_post_meta( $item_id, $meta_key, wp_slash( (string) $meta_val ) );
			}
		}
		return $applied;
	}

	private static function extract_mega_menu( $item_id ) {
		$item_id = (int) $item_id;
		$stored  = get_post_meta( $item_id, '_rpub_mega_menu', true );
		$mega    = array(
			'enabled' => false,
			'columns' => 0,
			'layout'  => '',
			'meta'    => new stdClass(),
		);
		if ( is_array( $stored ) ) {
			$mega['enabled'] = ! empty( $stored['enabled'] );
			$mega['columns'] = isset( $stored['columns'] ) ? max( 0, min( 12, (int) $stored['columns'] ) ) : 0;
			$mega['layout']  = isset( $stored['layout'] ) && is_string( $stored['layout'] ) ? sanitize_key( $stored['layout'] ) : '';
		}

		$all_meta   = get_post_meta( $item_id );
		$theme_meta = array();
		$core_keys  = self::wp_core_menu_item_meta_keys();
		$known_keys = self::theme_mega_menu_meta_keys();
		if ( is_array( $all_meta ) ) {
			foreach ( $all_meta as $key => $values ) {
				if ( '_rpub_mega_menu' === $key || '_rpub_client_request_id' === $key || in_array( $key, $core_keys, true ) ) {
					continue;
				}
				if ( ! in_array( $key, $known_keys, true ) && 1 !== preg_match( '/mega|dropdown|submenu|sub_menu|column|layout|full.?width|html_block|badge|menu_icon|design|width|height|padding|block/i', (string) $key ) ) {
					continue;
				}
				$raw_val = get_post_meta( $item_id, $key, true );
				if ( is_object( $raw_val ) ) {
					continue;
				}
				$clean_val = self::sanitize_mega_menu_meta_value( $raw_val );
				if ( null !== $clean_val && '' !== $clean_val ) {
					$theme_meta[ $key ] = $clean_val;
				}
			}
		}
		if ( ! empty( $theme_meta ) ) {
			$mega['meta'] = $theme_meta;
		}
		return apply_filters( 'rpub_read_menu_item_mega_menu', $mega, $item_id );
	}

	private static function format_menu_item( $item, $menu_id = 0 ) {
		$item_id = (int) $item->ID;
		$classes = array();
		if ( isset( $item->classes ) && is_array( $item->classes ) ) {
			foreach ( $item->classes as $cls ) {
				$cls = is_scalar( $cls ) ? trim( (string) $cls ) : '';
				if ( '' !== $cls ) {
					$classes[] = $cls;
				}
			}
		}
		$design   = get_post_meta( $item_id, '_menu_item_design', true );
		$width    = get_post_meta( $item_id, '_menu_item_width', true );
		$height   = get_post_meta( $item_id, '_menu_item_height', true );
		$padding  = get_post_meta( $item_id, '_menu_item_padding', true );
		$block_id = get_post_meta( $item_id, '_menu_item_block', true );

		return array(
			'id'               => $item_id,
			'menu_id'          => (int) $menu_id,
			'title'            => (string) $item->title,
			'url'              => (string) $item->url,
			'parent_id'        => (int) $item->menu_item_parent,
			'menu_order'       => (int) $item->menu_order,
			'object_type'      => (string) $item->object,
			'object_id'        => (int) $item->object_id,
			'type'             => (string) $item->type,
			'css_classes'      => array_values( $classes ),
			'target'           => (string) $item->target,
			'attr_title'       => (string) $item->attr_title,
			'description'      => (string) $item->description,
			'design'           => is_scalar( $design ) ? (string) $design : '',
			'dropdown_width'   => is_scalar( $width ) ? (string) $width : '',
			'dropdown_height'  => is_scalar( $height ) ? (string) $height : '',
			'dropdown_padding' => is_scalar( $padding ) ? (string) $padding : '',
			'html_block_id'    => is_numeric( $block_id ) ? (int) $block_id : 0,
			'mega_menu'        => self::extract_mega_menu( $item_id ),
		);
	}

	private static function get_formatted_menu_item( $item_id, $menu_id ) {
		$items = wp_get_nav_menu_items( (int) $menu_id, array( 'update_post_term_cache' => false ) );
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				if ( (int) $item->ID === (int) $item_id ) {
					return self::format_menu_item( $item, (int) $menu_id );
				}
			}
		}
		$post = get_post( (int) $item_id );
		if ( $post && 'nav_menu_item' === $post->post_type && function_exists( 'wp_setup_nav_menu_item' ) ) {
			return self::format_menu_item( wp_setup_nav_menu_item( $post ), (int) $menu_id );
		}
		return null;
	}

	private static function resolve_menu_by_id( $menu_id ) {
		$menu_id = absint( $menu_id );
		if ( $menu_id < 1 ) {
			return self::error( 'rpub_menu_not_found', __( 'Menu not found.', 'royal-publisher' ), 404 );
		}
		$menu = wp_get_nav_menu_object( $menu_id );
		if ( ! $menu || is_wp_error( $menu ) ) {
			return self::error( 'rpub_menu_not_found', __( 'Menu not found.', 'royal-publisher' ), 404 );
		}
		return $menu;
	}

	private static function menu_item_belongs_to_menu( $item_id, $menu_id ) {
		$post = get_post( (int) $item_id );
		if ( ! $post || 'nav_menu_item' !== $post->post_type ) {
			return false;
		}
		$terms = wp_get_object_terms( (int) $item_id, 'nav_menu', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return false;
		}
		return in_array( (int) $menu_id, array_map( 'intval', $terms ), true );
	}

	private static function sanitize_menu_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( '#' === $url || 0 === strpos( $url, '/' ) || 0 === strpos( $url, '#' ) ) {
			if ( false !== strpos( $url, "\n" ) || false !== strpos( $url, "\r" ) || false !== strpos( $url, "\0" ) ) {
				return self::error( 'rpub_invalid_url', __( 'Provide a valid menu item URL.', 'royal-publisher' ), 422 );
			}
			return $url;
		}
		$clean = esc_url_raw( $url, array( 'http', 'https', 'mailto', 'tel' ) );
		if ( '' === $clean ) {
			return self::error( 'rpub_invalid_url', __( 'Provide a valid http(s), mailto, tel, or relative menu item URL.', 'royal-publisher' ), 422 );
		}
		return $clean;
	}

	private static function parse_mega_menu_param( $request, $existing = null ) {
		$raw = $request->get_param( 'mega_menu' );
		if ( null === $raw ) {
			return null;
		}
		if ( ! is_array( $raw ) ) {
			return self::error( 'rpub_invalid_mega_menu', __( 'mega_menu must be a JSON object with optional enabled, columns, and layout fields.', 'royal-publisher' ), 422 );
		}
		$base = array(
			'enabled' => false,
			'columns' => 0,
			'layout'  => '',
		);
		if ( is_array( $existing ) ) {
			$base['enabled'] = ! empty( $existing['enabled'] );
			$base['columns'] = isset( $existing['columns'] ) ? max( 0, min( 12, (int) $existing['columns'] ) ) : 0;
			$base['layout']  = isset( $existing['layout'] ) && is_string( $existing['layout'] ) ? sanitize_key( $existing['layout'] ) : '';
		}
		if ( array_key_exists( 'enabled', $raw ) ) {
			$base['enabled'] = (bool) $raw['enabled'];
		}
		if ( array_key_exists( 'columns', $raw ) ) {
			if ( ! is_numeric( $raw['columns'] ) ) {
				return self::error( 'rpub_invalid_mega_menu', __( 'mega_menu.columns must be an integer between 0 and 12.', 'royal-publisher' ), 422 );
			}
			$base['columns'] = max( 0, min( 12, absint( $raw['columns'] ) ) );
		}
		if ( array_key_exists( 'layout', $raw ) ) {
			if ( ! is_scalar( $raw['layout'] ) ) {
				return self::error( 'rpub_invalid_mega_menu', __( 'mega_menu.layout must be a string slug.', 'royal-publisher' ), 422 );
			}
			$base['layout'] = substr( sanitize_key( (string) $raw['layout'] ), 0, 64 );
		}
		return $base;
	}

	private static function sanitize_menu_css_classes( $raw ) {
		if ( ! is_array( $raw ) ) {
			return self::error( 'rpub_invalid_css_classes', __( 'css_classes must be an array of class name strings.', 'royal-publisher' ), 422 );
		}
		$out = array();
		foreach ( array_slice( $raw, 0, 50 ) as $cls ) {
			if ( ! is_scalar( $cls ) ) {
				continue;
			}
			$clean = sanitize_html_class( (string) $cls );
			if ( '' !== $clean ) {
				$out[] = $clean;
			}
		}
		return implode( ' ', array_values( array_unique( $out ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Menu endpoints
	 * ------------------------------------------------------------------- */

	public static function route_menus( $request ) {
		$settings = self::settings();
		if ( empty( $settings['allow_menu_management'] ) ) {
			return self::error(
				'rpub_menu_management_disabled',
				__( 'Menu management via the API is disabled in plugin settings.', 'royal-publisher' ),
				403
			);
		}
		return self::ok( array( 'menus' => self::menus_list_payload() ) );
	}

	public static function route_menu_items( $request ) {
		$settings = self::settings();
		if ( empty( $settings['allow_menu_management'] ) ) {
			return self::error(
				'rpub_menu_management_disabled',
				__( 'Menu management via the API is disabled in plugin settings.', 'royal-publisher' ),
				403
			);
		}
		$menu = self::resolve_menu_by_id( $request['menu_id'] );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$items = wp_get_nav_menu_items(
			(int) $menu->term_id,
			array(
				'order'                  => 'ASC',
				'orderby'                => 'menu_order',
				'update_post_term_cache' => false,
			)
		);
		$out   = array();
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				$out[] = self::format_menu_item( $item, (int) $menu->term_id );
			}
		}
		return self::ok(
			array(
				'menu'  => self::format_menu( $menu, null, count( $out ) ),
				'items' => $out,
			)
		);
	}

	public static function route_create_menu_item( $request ) {
		$settings = self::settings();
		if ( empty( $settings['allow_menu_management'] ) ) {
			return self::error(
				'rpub_menu_management_disabled',
				__( 'Menu management via the API is disabled in plugin settings.', 'royal-publisher' ),
				403
			);
		}
		$menu = self::resolve_menu_by_id( $request['menu_id'] );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$menu_id = (int) $menu->term_id;

		$request_id = self::str_param( $request, 'client_request_id' );
		if ( '' !== $request_id ) {
			if ( ! self::valid_request_id( $request_id ) ) {
				return self::error( 'rpub_invalid_request_id', __( 'client_request_id must be 8-128 letters, numbers, dashes or underscores.', 'royal-publisher' ), 422 );
			}
			$existing = self::find_by_request_id( $request_id, 'nav_menu_item' );
			if ( $existing ) {
				$existing_menus = wp_get_object_terms( (int) $existing->ID, 'nav_menu', array( 'fields' => 'ids' ) );
				$orig_menu_id   = ( ! is_wp_error( $existing_menus ) && ! empty( $existing_menus ) ) ? (int) $existing_menus[0] : $menu_id;
				return self::ok(
					array(
						'item'       => self::get_formatted_menu_item( (int) $existing->ID, $orig_menu_id ),
						'idempotent' => true,
					)
				);
			}
		}

		$raw_object_type = $request->get_param( 'object_type' );
		$object_type     = is_string( $raw_object_type ) ? sanitize_key( $raw_object_type ) : '';
		$object_id       = self::int_param( $request, 'object_id' );
		$raw_url         = $request->get_param( 'url' );
		$title           = sanitize_text_field( self::str_param( $request, 'title' ) );

		if ( mb_strlen( $title ) > 200 ) {
			return self::error( 'rpub_invalid_title', __( 'Menu item title must be 200 characters or fewer.', 'royal-publisher' ), 422 );
		}

		$args = array(
			'menu-item-status' => 'publish',
		);

		if ( '' !== $object_type && $object_id > 0 ) {
			if ( taxonomy_exists( $object_type ) ) {
				$term = get_term( $object_id, $object_type );
				if ( ! $term || is_wp_error( $term ) ) {
					return self::error( 'rpub_menu_object_not_found', __( 'The linked taxonomy term does not exist.', 'royal-publisher' ), 422 );
				}
				$args['menu-item-type']      = 'taxonomy';
				$args['menu-item-object']    = $object_type;
				$args['menu-item-object-id'] = (int) $term->term_id;
				if ( '' === $title ) {
					$title = (string) $term->name;
				}
			} elseif ( post_type_exists( $object_type ) ) {
				$post_obj = get_post( $object_id );
				if ( ! $post_obj || $post_obj->post_type !== $object_type ) {
					return self::error( 'rpub_menu_object_not_found', __( 'The linked post object does not exist for the given object_type.', 'royal-publisher' ), 422 );
				}
				$args['menu-item-type']      = 'post_type';
				$args['menu-item-object']    = $object_type;
				$args['menu-item-object-id'] = (int) $post_obj->ID;
				if ( '' === $title ) {
					$title = (string) $post_obj->post_title;
				}
			} else {
				return self::error( 'rpub_invalid_menu_object_type', __( 'object_type must be a registered post type or taxonomy slug.', 'royal-publisher' ), 422 );
			}
		} elseif ( null !== $raw_url && '' !== trim( self::str_param( $request, 'url' ) ) ) {
			$clean_url = self::sanitize_menu_url( self::str_param( $request, 'url' ) );
			if ( is_wp_error( $clean_url ) ) {
				return $clean_url;
			}
			if ( '' === $title ) {
				return self::error( 'rpub_invalid_title', __( 'A title is required for custom URL menu items.', 'royal-publisher' ), 422 );
			}
			$args['menu-item-type'] = 'custom';
			$args['menu-item-url']  = $clean_url;
		} else {
			return self::error( 'rpub_missing_menu_target', __( 'Provide either url or object_type and object_id.', 'royal-publisher' ), 422 );
		}

		$args['menu-item-title'] = $title;

		$parent_id = self::int_param( $request, 'parent_id' );
		if ( $parent_id > 0 && ! self::menu_item_belongs_to_menu( $parent_id, $menu_id ) ) {
			return self::error( 'rpub_invalid_parent_id', __( 'parent_id must reference an existing item in this menu.', 'royal-publisher' ), 422 );
		}
		$args['menu-item-parent-id'] = $parent_id;

		if ( null !== $request->get_param( 'menu_order' ) ) {
			$args['menu-item-position'] = self::int_param( $request, 'menu_order' );
		}

		$raw_classes = $request->get_param( 'css_classes' );
		if ( null !== $raw_classes ) {
			$classes = self::sanitize_menu_css_classes( $raw_classes );
			if ( is_wp_error( $classes ) ) {
				return $classes;
			}
			$args['menu-item-classes'] = $classes;
		}

		if ( null !== $request->get_param( 'target' ) ) {
			$target = trim( self::str_param( $request, 'target' ) );
			if ( ! in_array( $target, array( '', '_blank', '_self' ), true ) ) {
				return self::error( 'rpub_invalid_target', __( 'target must be empty, "_blank", or "_self".', 'royal-publisher' ), 422 );
			}
			$args['menu-item-target'] = $target;
		}

		if ( null !== $request->get_param( 'attr_title' ) ) {
			$attr_title = sanitize_text_field( self::str_param( $request, 'attr_title' ) );
			if ( mb_strlen( $attr_title ) > 200 ) {
				return self::error( 'rpub_invalid_attr_title', __( 'attr_title must be 200 characters or fewer.', 'royal-publisher' ), 422 );
			}
			$args['menu-item-attr-title'] = $attr_title;
		}

		if ( null !== $request->get_param( 'description' ) ) {
			$description = sanitize_textarea_field( self::str_param( $request, 'description' ) );
			if ( mb_strlen( $description ) > 1000 ) {
				return self::error( 'rpub_invalid_description', __( 'description must be 1,000 characters or fewer.', 'royal-publisher' ), 422 );
			}
			$args['menu-item-description'] = $description;
		}

		$mega_menu = self::parse_mega_menu_param( $request, null );
		if ( is_wp_error( $mega_menu ) ) {
			return $mega_menu;
		}

		$theme_fields = self::parse_theme_menu_fields_param( $request );
		if ( is_wp_error( $theme_fields ) ) {
			return $theme_fields;
		}

		$item_id = wp_update_nav_menu_item( $menu_id, 0, wp_slash( $args ) );
		if ( is_wp_error( $item_id ) || ! $item_id ) {
			$message = is_wp_error( $item_id ) ? $item_id->get_error_message() : __( 'The menu item could not be created.', 'royal-publisher' );
			return self::error( 'rpub_menu_item_create_failed', $message, 500 );
		}
		$item_id = (int) $item_id;

		if ( '' !== $request_id ) {
			update_post_meta( $item_id, '_rpub_client_request_id', $request_id );
		}
		if ( null !== $mega_menu ) {
			update_post_meta( $item_id, '_rpub_mega_menu', $mega_menu );
			do_action( 'rpub_save_menu_item_mega_menu', $item_id, $mega_menu, $menu_id );
		}
		if ( ! empty( $theme_fields ) || ( is_array( $mega_menu ) && ! empty( $mega_menu['enabled'] ) ) ) {
			self::apply_theme_menu_fields( $item_id, $theme_fields, $mega_menu );
		}

		self::log( 'create_menu_item', 'success', $item_id, $menu->slug );
		return self::ok(
			array(
				'item'       => self::get_formatted_menu_item( $item_id, $menu_id ),
				'idempotent' => false,
			),
			201
		);
	}

	public static function route_update_menu_item( $request ) {
		$settings = self::settings();
		if ( empty( $settings['allow_menu_management'] ) ) {
			return self::error(
				'rpub_menu_management_disabled',
				__( 'Menu management via the API is disabled in plugin settings.', 'royal-publisher' ),
				403
			);
		}
		$menu = self::resolve_menu_by_id( $request['menu_id'] );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$menu_id = (int) $menu->term_id;
		$item_id = absint( $request['item_id'] );
		if ( $item_id < 1 || ! self::menu_item_belongs_to_menu( $item_id, $menu_id ) ) {
			return self::error( 'rpub_menu_item_not_found', __( 'Menu item not found in this menu.', 'royal-publisher' ), 404 );
		}

		$current_post = get_post( $item_id );
		$current_item = function_exists( 'wp_setup_nav_menu_item' ) ? wp_setup_nav_menu_item( $current_post ) : $current_post;
		$existing_classes = ( isset( $current_item->classes ) && is_array( $current_item->classes ) )
			? implode( ' ', array_filter( array_map( 'strval', $current_item->classes ), 'strlen' ) )
			: '';

		$args = array(
			'menu-item-status'      => 'publish',
			'menu-item-title'       => (string) ( isset( $current_item->title ) ? $current_item->title : '' ),
			'menu-item-type'        => (string) ( isset( $current_item->type ) ? $current_item->type : 'custom' ),
			'menu-item-object'      => (string) ( isset( $current_item->object ) ? $current_item->object : '' ),
			'menu-item-object-id'   => (int) ( isset( $current_item->object_id ) ? $current_item->object_id : 0 ),
			'menu-item-url'         => (string) ( isset( $current_item->url ) ? $current_item->url : '' ),
			'menu-item-parent-id'   => (int) ( isset( $current_item->menu_item_parent ) ? $current_item->menu_item_parent : 0 ),
			'menu-item-position'    => (int) ( isset( $current_item->menu_order ) ? $current_item->menu_order : 0 ),
			'menu-item-classes'     => $existing_classes,
			'menu-item-target'      => (string) ( isset( $current_item->target ) ? $current_item->target : '' ),
			'menu-item-attr-title'  => (string) ( isset( $current_item->attr_title ) ? $current_item->attr_title : '' ),
			'menu-item-description' => (string) ( isset( $current_item->description ) ? $current_item->description : '' ),
		);

		$has_work     = false;
		$has_non_meta = false;

		if ( null !== $request->get_param( 'title' ) ) {
			$title = sanitize_text_field( self::str_param( $request, 'title' ) );
			if ( '' === $title || mb_strlen( $title ) > 200 ) {
				return self::error( 'rpub_invalid_title', __( 'Menu item title must be 1-200 characters.', 'royal-publisher' ), 422 );
			}
			$args['menu-item-title'] = $title;
			$has_work                = true;
			$has_non_meta            = true;
		}

		if ( null !== $request->get_param( 'object_type' ) || null !== $request->get_param( 'object_id' ) ) {
			$raw_object_type = $request->get_param( 'object_type' );
			$object_type     = is_string( $raw_object_type ) ? sanitize_key( $raw_object_type ) : (string) $args['menu-item-object'];
			$object_id       = null !== $request->get_param( 'object_id' ) ? self::int_param( $request, 'object_id' ) : (int) $args['menu-item-object-id'];
			if ( $object_id < 1 ) {
				return self::error( 'rpub_menu_object_not_found', __( 'object_id must be a positive integer.', 'royal-publisher' ), 422 );
			}
			if ( taxonomy_exists( $object_type ) ) {
				$term = get_term( $object_id, $object_type );
				if ( ! $term || is_wp_error( $term ) ) {
					return self::error( 'rpub_menu_object_not_found', __( 'The linked taxonomy term does not exist.', 'royal-publisher' ), 422 );
				}
				$args['menu-item-type']      = 'taxonomy';
				$args['menu-item-object']    = $object_type;
				$args['menu-item-object-id'] = (int) $term->term_id;
				$args['menu-item-url']       = '';
			} elseif ( post_type_exists( $object_type ) ) {
				$post_obj = get_post( $object_id );
				if ( ! $post_obj || $post_obj->post_type !== $object_type ) {
					return self::error( 'rpub_menu_object_not_found', __( 'The linked post object does not exist for the given object_type.', 'royal-publisher' ), 422 );
				}
				$args['menu-item-type']      = 'post_type';
				$args['menu-item-object']    = $object_type;
				$args['menu-item-object-id'] = (int) $post_obj->ID;
				$args['menu-item-url']       = '';
			} else {
				return self::error( 'rpub_invalid_menu_object_type', __( 'object_type must be a registered post type or taxonomy slug.', 'royal-publisher' ), 422 );
			}
			$has_work     = true;
			$has_non_meta = true;
		} elseif ( null !== $request->get_param( 'url' ) ) {
			$clean_url = self::sanitize_menu_url( self::str_param( $request, 'url' ) );
			if ( is_wp_error( $clean_url ) ) {
				return $clean_url;
			}
			$args['menu-item-type']      = 'custom';
			$args['menu-item-object']    = '';
			$args['menu-item-object-id'] = 0;
			$args['menu-item-url']       = $clean_url;
			$has_work                    = true;
			$has_non_meta                = true;
		}

		if ( null !== $request->get_param( 'parent_id' ) ) {
			$parent_id = self::int_param( $request, 'parent_id' );
			if ( $parent_id === $item_id ) {
				return self::error( 'rpub_invalid_parent_id', __( 'A menu item cannot be its own parent.', 'royal-publisher' ), 422 );
			}
			if ( $parent_id > 0 && ! self::menu_item_belongs_to_menu( $parent_id, $menu_id ) ) {
				return self::error( 'rpub_invalid_parent_id', __( 'parent_id must reference an existing item in this menu.', 'royal-publisher' ), 422 );
			}
			$args['menu-item-parent-id'] = $parent_id;
			$has_work                    = true;
			$has_non_meta                = true;
		}

		if ( null !== $request->get_param( 'menu_order' ) ) {
			$args['menu-item-position'] = self::int_param( $request, 'menu_order' );
			$has_work                   = true;
			$has_non_meta               = true;
		}

		if ( null !== $request->get_param( 'css_classes' ) ) {
			$classes = self::sanitize_menu_css_classes( $request->get_param( 'css_classes' ) );
			if ( is_wp_error( $classes ) ) {
				return $classes;
			}
			$args['menu-item-classes'] = $classes;
			$has_work                  = true;
			$has_non_meta              = true;
		}

		if ( null !== $request->get_param( 'target' ) ) {
			$target = trim( self::str_param( $request, 'target' ) );
			if ( ! in_array( $target, array( '', '_blank', '_self' ), true ) ) {
				return self::error( 'rpub_invalid_target', __( 'target must be empty, "_blank", or "_self".', 'royal-publisher' ), 422 );
			}
			$args['menu-item-target'] = $target;
			$has_work                 = true;
			$has_non_meta             = true;
		}

		if ( null !== $request->get_param( 'attr_title' ) ) {
			$attr_title = sanitize_text_field( self::str_param( $request, 'attr_title' ) );
			if ( mb_strlen( $attr_title ) > 200 ) {
				return self::error( 'rpub_invalid_attr_title', __( 'attr_title must be 200 characters or fewer.', 'royal-publisher' ), 422 );
			}
			$args['menu-item-attr-title'] = $attr_title;
			$has_work                     = true;
			$has_non_meta                 = true;
		}

		if ( null !== $request->get_param( 'description' ) ) {
			$description = sanitize_textarea_field( self::str_param( $request, 'description' ) );
			if ( mb_strlen( $description ) > 1000 ) {
				return self::error( 'rpub_invalid_description', __( 'description must be 1,000 characters or fewer.', 'royal-publisher' ), 422 );
			}
			$args['menu-item-description'] = $description;
			$has_work                      = true;
			$has_non_meta                  = true;
		}

		$existing_mega = get_post_meta( $item_id, '_rpub_mega_menu', true );
		$mega_menu     = self::parse_mega_menu_param( $request, is_array( $existing_mega ) ? $existing_mega : null );
		if ( is_wp_error( $mega_menu ) ) {
			return $mega_menu;
		}
		if ( null !== $mega_menu ) {
			$has_work = true;
		}

		$theme_fields = self::parse_theme_menu_fields_param( $request );
		if ( is_wp_error( $theme_fields ) ) {
			return $theme_fields;
		}
		if ( ! empty( $theme_fields ) ) {
			$has_work = true;
		}

		$unknown_fields  = self::unknown_menu_item_fields( $request, false );
		$accepted_fields = self::menu_item_accepted_fields( false );

		if ( ! $has_work ) {
			if ( ! empty( $unknown_fields ) ) {
				$msg = sprintf(
					/* translators: 1: unknown field names, 2: accepted field names. */
					__( 'No updatable fields were provided. Unknown field(s): %1$s. Accepted fields: %2$s.', 'royal-publisher' ),
					implode( ', ', $unknown_fields ),
					implode( ', ', $accepted_fields )
				);
			} else {
				$msg = sprintf(
					/* translators: %s: accepted field names. */
					__( 'No updatable fields were provided. Accepted fields: %s.', 'royal-publisher' ),
					implode( ', ', $accepted_fields )
				);
			}
			return self::error(
				'rpub_nothing_to_update',
				$msg,
				422,
				array(
					'unknown_fields'  => $unknown_fields,
					'accepted_fields' => $accepted_fields,
				)
			);
		}

		if ( $has_non_meta ) {
			$updated = wp_update_nav_menu_item( $menu_id, $item_id, wp_slash( $args ) );
			if ( is_wp_error( $updated ) || ! $updated ) {
				$message = is_wp_error( $updated ) ? $updated->get_error_message() : __( 'The menu item could not be updated.', 'royal-publisher' );
				return self::error( 'rpub_menu_item_update_failed', $message, 500 );
			}
		}

		if ( null !== $mega_menu ) {
			update_post_meta( $item_id, '_rpub_mega_menu', $mega_menu );
			do_action( 'rpub_save_menu_item_mega_menu', $item_id, $mega_menu, $menu_id );
		}
		if ( ! empty( $theme_fields ) || ( is_array( $mega_menu ) && ! empty( $mega_menu['enabled'] ) ) ) {
			self::apply_theme_menu_fields( $item_id, $theme_fields, $mega_menu );
		}

		self::log( 'update_menu_item', 'success', $item_id, $menu->slug );
		$response = array( 'item' => self::get_formatted_menu_item( $item_id, $menu_id ) );
		if ( ! empty( $unknown_fields ) ) {
			$response['ignored_unknown_fields'] = $unknown_fields;
			$response['accepted_fields']        = $accepted_fields;
		}
		return self::ok( $response );
	}

	public static function route_delete_menu_item( $request ) {
		$settings = self::settings();
		if ( empty( $settings['allow_menu_management'] ) ) {
			return self::error(
				'rpub_menu_management_disabled',
				__( 'Menu management via the API is disabled in plugin settings.', 'royal-publisher' ),
				403
			);
		}
		$menu = self::resolve_menu_by_id( $request['menu_id'] );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$menu_id = (int) $menu->term_id;
		$item_id = absint( $request['item_id'] );
		if ( $item_id < 1 || ! self::menu_item_belongs_to_menu( $item_id, $menu_id ) ) {
			return self::error( 'rpub_menu_item_not_found', __( 'Menu item not found in this menu.', 'royal-publisher' ), 404 );
		}

		$post = get_post( $item_id );
		// Safety guard: never delete anything other than a nav_menu_item post.
		if ( ! $post || 'nav_menu_item' !== $post->post_type ) {
			return self::error( 'rpub_menu_item_not_found', __( 'Menu item not found.', 'royal-publisher' ), 404 );
		}

		$object_type = (string) get_post_meta( $item_id, '_menu_item_object', true );
		$object_id   = (int) get_post_meta( $item_id, '_menu_item_object_id', true );

		$deleted = wp_delete_post( $item_id, true );
		if ( ! $deleted ) {
			return self::error( 'rpub_menu_item_delete_failed', __( 'The menu item could not be deleted.', 'royal-publisher' ), 500 );
		}

		self::log( 'delete_menu_item', 'success', $item_id, $menu->slug );
		return self::ok(
			array(
				'deleted'     => true,
				'item_id'     => $item_id,
				'menu_id'     => $menu_id,
				'object_type' => $object_type,
				'object_id'   => $object_id,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Managed taxonomy term endpoints
	 * ------------------------------------------------------------------- */

	private static function check_managed_taxonomy_access( $request, $settings ) {
		if ( empty( $settings['allow_taxonomy_management'] ) ) {
			return self::error(
				'rpub_taxonomy_management_disabled',
				__( 'Taxonomy term management via the API is disabled in plugin settings.', 'royal-publisher' ),
				403
			);
		}
		$taxonomy = sanitize_key( (string) $request['taxonomy'] );
		if ( '' === $taxonomy ) {
			return self::error( 'rpub_taxonomy_not_found', __( 'Provide a valid registered taxonomy slug.', 'royal-publisher' ), 422 );
		}
		$saved   = self::saved_allowed_managed_taxonomies( isset( $settings['allowed_managed_taxonomies'] ) ? $settings['allowed_managed_taxonomies'] : array() );
		$allowed = self::active_allowed_managed_taxonomies( $settings );
		if ( ! in_array( $taxonomy, $allowed, true ) ) {
			if ( in_array( $taxonomy, $saved, true ) && ! taxonomy_exists( $taxonomy ) ) {
				return self::error( 'rpub_taxonomy_not_found', __( 'The requested taxonomy is not registered on this site.', 'royal-publisher' ), 404 );
			}
			return self::error(
				'rpub_taxonomy_not_allowed',
				sprintf(
					/* translators: %s: taxonomy slug. */
					__( 'Taxonomy "%s" is not enabled in the managed taxonomies whitelist.', 'royal-publisher' ),
					$taxonomy
				),
				403,
				array(
					'taxonomy'           => $taxonomy,
					'allowed_taxonomies' => $allowed,
				)
			);
		}
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return self::error( 'rpub_taxonomy_not_found', __( 'The requested taxonomy is not registered on this site.', 'royal-publisher' ), 404 );
		}
		return $taxonomy;
	}

	public static function route_taxonomy_terms( $request ) {
		$settings = self::settings();
		$taxonomy = self::check_managed_taxonomy_access( $request, $settings );
		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}

		$raw_per_page = $request->get_param( 'per_page' );
		$per_page     = ( null === $raw_per_page || '' === $raw_per_page ) ? 200 : max( 1, min( 500, absint( $raw_per_page ) ) );
		$raw_page     = $request->get_param( 'page' );
		$page         = ( null === $raw_page || '' === $raw_page ) ? 1 : max( 1, absint( $raw_page ) );
		$raw_hide_empty = $request->get_param( 'hide_empty' );
		$hide_empty     = ! empty( $raw_hide_empty ) && '0' !== (string) $raw_hide_empty && 'false' !== strtolower( (string) $raw_hide_empty );

		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => $hide_empty,
			'orderby'    => 'name',
			'order'      => 'ASC',
			'number'     => $per_page,
			'offset'     => ( $page - 1 ) * $per_page,
		);
		$search = sanitize_text_field( self::str_param( $request, 'search' ) );
		if ( '' !== $search ) {
			$args['search'] = $search;
		}
		if ( null !== $request->get_param( 'parent' ) && '' !== self::str_param( $request, 'parent' ) ) {
			$args['parent'] = self::int_param( $request, 'parent' );
		}

		$terms = get_terms( $args );
		if ( is_wp_error( $terms ) ) {
			return self::error( 'rpub_terms_query_failed', $terms->get_error_message(), 500 );
		}

		$out = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$out[] = self::format_managed_term( $term, $taxonomy );
			}
		}

		$count_args           = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => $hide_empty,
		);
		if ( '' !== $search ) {
			$count_args['search'] = $search;
		}
		if ( array_key_exists( 'parent', $args ) ) {
			$count_args['parent'] = $args['parent'];
		}
		$total = wp_count_terms( $count_args );
		$total = is_wp_error( $total ) ? count( $out ) : (int) $total;

		return self::ok(
			array(
				'taxonomy' => $taxonomy,
				'terms'    => $out,
				'total'    => $total,
				'page'     => $page,
				'per_page' => $per_page,
			)
		);
	}

	public static function route_create_taxonomy_term( $request ) {
		$settings = self::settings();
		$taxonomy = self::check_managed_taxonomy_access( $request, $settings );
		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}

		$request_id = self::str_param( $request, 'client_request_id' );
		if ( '' !== $request_id ) {
			if ( ! self::valid_request_id( $request_id ) ) {
				return self::error( 'rpub_invalid_request_id', __( 'client_request_id must be 8-128 letters, numbers, dashes or underscores.', 'royal-publisher' ), 422 );
			}
			$existing_by_req = self::find_term_by_request_id( $request_id, $taxonomy );
			if ( $existing_by_req ) {
				return self::ok(
					array(
						'term'       => self::format_managed_term( $existing_by_req, $taxonomy ),
						'created'    => false,
						'idempotent' => true,
					)
				);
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
					'term'       => self::format_managed_term( $existing, $taxonomy ),
					'created'    => false,
					'idempotent' => true,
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

		$raw_parent = $request->get_param( 'parent_id' );
		if ( null === $raw_parent ) {
			$raw_parent = $request->get_param( 'parent' );
		}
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
		if ( '' !== $request_id ) {
			update_term_meta( $term_id, '_rpub_client_request_id', $request_id );
		}
		$term = get_term( $term_id, $taxonomy );
		self::log( 'create_term', 'success', $term_id, $taxonomy . ':' . $slug );

		return self::ok(
			array(
				'term'       => ( $term && ! is_wp_error( $term ) )
					? self::format_managed_term( $term, $taxonomy )
					: array(
						'id'          => $term_id,
						'taxonomy'    => $taxonomy,
						'name'        => $name,
						'slug'        => $slug,
						'parent_id'   => isset( $args['parent'] ) ? (int) $args['parent'] : 0,
						'count'       => 0,
						'link'        => '',
						'description' => $desc,
					),
				'created'    => true,
				'idempotent' => false,
			),
			201
		);
	}

	/* ---------------------------------------------------------------------
	 * Elementor widget discovery (read-only)
	 * ------------------------------------------------------------------- */

	private static function is_elementor_active() {
		return ( did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' ) )
			&& class_exists( '\Elementor\Plugin' )
			&& isset( \Elementor\Plugin::$instance->widgets_manager )
			&& is_object( \Elementor\Plugin::$instance->widgets_manager );
	}

	private static function regenerate_elementor_css( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return 'skipped';
		}
		delete_post_meta( $post_id, '_elementor_css' );
		delete_post_meta( $post_id, '_elementor_element_cache' );
		if ( ! class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			return 'meta_cleared';
		}
		try {
			$css_file = \Elementor\Core\Files\CSS\Post::create( $post_id );
			if ( is_object( $css_file ) ) {
				if ( method_exists( $css_file, 'delete' ) ) {
					$css_file->delete();
				}
				if ( method_exists( $css_file, 'update' ) ) {
					$css_file->update();
					return 'regenerated';
				}
				return 'cleared';
			}
		} catch ( Throwable $e ) {
			return 'cleared';
		}
		return 'meta_cleared';
	}

	private static function normalize_control_value( $value, $depth = 0 ) {
		if ( $depth > 3 ) {
			return null;
		}
		if ( is_null( $value ) || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return mb_strlen( $value ) > 300 ? mb_substr( $value, 0, 300 ) : $value;
		}
		if ( is_array( $value ) ) {
			$out   = array();
			$count = 0;
			foreach ( $value as $k => $v ) {
				if ( $count >= 100 ) {
					break;
				}
				if ( is_object( $v ) || $v instanceof Closure || is_resource( $v ) ) {
					continue;
				}
				$out[ $k ] = self::normalize_control_value( $v, $depth + 1 );
				++$count;
			}
			return $out;
		}
		return null;
	}

	private static function format_elementor_control( $control, $include_fields = true ) {
		if ( ! is_array( $control ) ) {
			return null;
		}
		$type = isset( $control['type'] ) && is_string( $control['type'] ) ? $control['type'] : '';
		$name = isset( $control['name'] ) && is_string( $control['name'] ) ? $control['name'] : '';
		if ( '' === $name || '' === $type ) {
			return null;
		}
		$skip_types = array( 'section', 'divider', 'heading', 'tabs', 'tab', 'raw_html', 'deprecated_notice', 'alert', 'notice' );
		if ( in_array( $type, $skip_types, true ) ) {
			return null;
		}
		$options           = array();
		$skip_option_types = array( 'font', 'icons', 'icon' );
		if ( ! in_array( $type, $skip_option_types, true ) && isset( $control['options'] ) && is_array( $control['options'] ) ) {
			$slice           = count( $control['options'] ) > 100 ? array_slice( $control['options'], 0, 100, true ) : $control['options'];
			$normalized_opts = self::normalize_control_value( $slice, 0 );
			if ( is_array( $normalized_opts ) ) {
				$options = $normalized_opts;
			}
		}
		$entry = array(
			'name'    => $name,
			'type'    => $type,
			'label'   => isset( $control['label'] ) && is_scalar( $control['label'] ) ? (string) $control['label'] : '',
			'default' => array_key_exists( 'default', $control ) ? self::normalize_control_value( $control['default'], 0 ) : null,
			'options' => empty( $options ) ? new stdClass() : $options,
		);
		if ( isset( $control['tab'] ) && is_string( $control['tab'] ) && '' !== $control['tab'] ) {
			$entry['tab'] = $control['tab'];
		}
		if ( $include_fields && 'repeater' === $type && isset( $control['fields'] ) && is_array( $control['fields'] ) ) {
			$fields = array();
			$count  = 0;
			foreach ( $control['fields'] as $field ) {
				if ( $count >= 50 ) {
					break;
				}
				$formatted_field = self::format_elementor_control( $field, false );
				if ( null !== $formatted_field ) {
					$fields[] = $formatted_field;
					++$count;
				}
			}
			$entry['fields'] = $fields;
		}
		return $entry;
	}

	private static function parse_bool_query_flag( $value ) {
		if ( null === $value || '' === $value ) {
			return null;
		}
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$val = strtolower( trim( (string) $value ) );
		if ( in_array( $val, array( '1', 'true', 'yes' ), true ) ) {
			return true;
		}
		if ( in_array( $val, array( '0', 'false', 'no' ), true ) ) {
			return false;
		}
		return null;
	}

	public static function route_elementor_widgets( $request ) {
		$settings = self::settings();
		if ( empty( $settings['allow_elementor_discovery'] ) ) {
			return self::error(
				'rpub_elementor_discovery_disabled',
				__( 'Elementor widget discovery via the API is disabled in plugin settings.', 'royal-publisher' ),
				403
			);
		}
		if ( ! self::is_elementor_active() ) {
			return self::error(
				'rpub_elementor_not_active',
				__( 'Elementor is not currently active on this site.', 'royal-publisher' ),
				404
			);
		}

		$search_raw = trim( self::str_param( $request, 'search' ) );
		if ( '' === $search_raw ) {
			$search_raw = trim( self::str_param( $request, 'q' ) );
		}
		$search   = strtolower( $search_raw );
		$category = sanitize_key( self::str_param( $request, 'category' ) );

		$widget_filter = array();
		$raw_type      = trim( self::str_param( $request, 'widget_type' ) );
		if ( '' === $raw_type ) {
			$raw_type = trim( self::str_param( $request, 'widget' ) );
		}
		if ( '' !== $raw_type ) {
			foreach ( explode( ',', $raw_type ) as $part ) {
				$part = trim( $part );
				if ( '' !== $part ) {
					$widget_filter[] = $part;
				}
			}
		}

		// Default to lightweight metadata only; include controls only when explicitly requested or filtering specific widget(s).
		$controls_flag = self::parse_bool_query_flag( $request->get_param( 'controls' ) );
		if ( null === $controls_flag ) {
			$controls_flag = self::parse_bool_query_flag( $request->get_param( 'include_controls' ) );
		}
		$include_controls = ( null !== $controls_flag ) ? $controls_flag : ! empty( $widget_filter );

		$raw_page = $request->get_param( 'page' );
		if ( null !== $raw_page && '' !== $raw_page && ( ! is_scalar( $raw_page ) || ! is_numeric( $raw_page ) ) ) {
			return self::error( 'rpub_invalid_pagination', __( 'page must be a positive integer.', 'royal-publisher' ), 422 );
		}
		$page = ( null === $raw_page || '' === $raw_page ) ? 1 : max( 1, absint( $raw_page ) );

		$raw_limit = $request->get_param( 'limit' );
		if ( null === $raw_limit || '' === $raw_limit ) {
			$raw_limit = $request->get_param( 'per_page' );
		}
		$max_limit     = $include_controls ? 25 : 500;
		$default_limit = $include_controls ? ( ! empty( $widget_filter ) ? 25 : 10 ) : 200;
		if ( null !== $raw_limit && '' !== $raw_limit && ( ! is_scalar( $raw_limit ) || ! is_numeric( $raw_limit ) ) ) {
			return self::error(
				'rpub_invalid_pagination',
				sprintf(
					/* translators: %d: maximum limit value. */
					__( 'limit must be an integer between 1 and %d.', 'royal-publisher' ),
					$max_limit
				),
				422
			);
		}
		$limit = ( null === $raw_limit || '' === $raw_limit ) ? $default_limit : max( 1, min( $max_limit, absint( $raw_limit ) ) );

		$widget_types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
		$matched      = array();

		$widget_filter_lower = array_map( 'strtolower', $widget_filter );

		if ( is_array( $widget_types ) ) {
			foreach ( $widget_types as $slug => $widget ) {
				if ( ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) ) {
					continue;
				}
				$name       = (string) $widget->get_name();
				$title      = method_exists( $widget, 'get_title' ) ? (string) $widget->get_title() : $name;
				$categories = method_exists( $widget, 'get_categories' ) ? array_values( array_map( 'strval', (array) $widget->get_categories() ) ) : array();

				if ( ! empty( $widget_filter_lower ) && ! in_array( strtolower( $name ), $widget_filter_lower, true ) && ! in_array( strtolower( (string) $slug ), $widget_filter_lower, true ) ) {
					continue;
				}
				if ( '' !== $category && ! in_array( $category, $categories, true ) ) {
					continue;
				}
				if ( '' !== $search ) {
					$cat_haystack = strtolower( implode( ' ', $categories ) );
					if ( false === strpos( strtolower( $name ), $search )
						&& false === strpos( strtolower( $title ), $search )
						&& false === strpos( $cat_haystack, $search ) ) {
						continue;
					}
				}

				$matched[] = array(
					'widget_type' => $name,
					'title'       => $title,
					'categories'  => $categories,
					'icon'        => method_exists( $widget, 'get_icon' ) ? (string) $widget->get_icon() : '',
					'widget'      => $widget,
				);
			}
		}

		usort(
			$matched,
			function ( $a, $b ) {
				return strcmp( $a['widget_type'], $b['widget_type'] );
			}
		);

		$total       = count( $matched );
		$total_pages = $total > 0 ? (int) ceil( $total / $limit ) : 0;
		$offset      = ( $page - 1 ) * $limit;
		$page_slice  = array_slice( $matched, $offset, $limit );
		unset( $matched, $widget_types );

		$widgets = array();
		foreach ( $page_slice as $item ) {
			$entry = array(
				'widget_type' => $item['widget_type'],
				'title'       => $item['title'],
				'categories'  => $item['categories'],
				'icon'        => $item['icon'],
			);

			if ( $include_controls && method_exists( $item['widget'], 'get_controls' ) ) {
				$controls = array();
				try {
					$raw_controls = $item['widget']->get_controls();
					if ( is_array( $raw_controls ) ) {
						foreach ( $raw_controls as $ctrl ) {
							$formatted = self::format_elementor_control( $ctrl, true );
							if ( null !== $formatted ) {
								$controls[] = $formatted;
							}
						}
					}
					unset( $raw_controls );
				} catch ( Throwable $e ) {
					$controls = array();
				}
				$entry['controls'] = $controls;
			}

			$widgets[] = $entry;
		}

		return self::ok(
			array(
				'elementor_version' => defined( 'ELEMENTOR_VERSION' ) ? (string) ELEMENTOR_VERSION : '',
				'controls_included' => $include_controls,
				'total'             => $total,
				'total_pages'       => $total_pages,
				'page'              => $page,
				'limit'             => $limit,
				'per_page'          => $limit,
				'has_more'          => ( $page < $total_pages ),
				'count'             => count( $widgets ),
				'widgets'           => $widgets,
			)
		);
	}
}
