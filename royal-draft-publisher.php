<?php
/**
 * Plugin Name:       Royal Draft Publisher
 * Plugin URI:        https://github.com/Royal-Technologies/royal-draft-publisher
 * Update URI:        https://github.com/Royal-Technologies/royal-draft-publisher
 * Description:       Private REST API for creating and editing WordPress posts (draft, scheduled, or published when enabled) and uploading featured images with a scoped API key. No delete endpoint.
 * Version:           26.12.26.1
 * Author:            Royal Technologies
 * Author URI:        https://www.royaltechbd.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       royal-draft-publisher
 * Requires at least: 6.0
 * Requires PHP:      7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RDP_VERSION', '26.12.26.1' );
define( 'RDP_FILE', __FILE__ );
define( 'RDP_OPTION', 'rdp_settings' );
define( 'RDP_LOG_OPTION', 'rdp_log' );
define( 'RDP_NAMESPACE', 'royal-draft/v1' );
define( 'RDP_PATH', __DIR__ . '/' );
define( 'RDP_URL', function_exists( 'plugin_dir_url' ) ? plugin_dir_url( __FILE__ ) : '' );
define( 'RDP_UPDATE_JSON_URL', 'https://raw.githubusercontent.com/Royal-Technologies/royal-draft-publisher/main/royal-draft-publisher.json' );

if ( file_exists( RDP_PATH . 'includes/updater.php' ) ) {
	require_once RDP_PATH . 'includes/updater.php';
}

final class Royal_Draft_Publisher {

	/**
	 * Per-request authentication memoization so rest_send_allow_header()
	 * does not count a single REST request multiple times against limits.
	 *
	 * @var array<int, array{request: object, sig: string, result: bool|WP_Error}>
	 */
	private static $auth_cache = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'init_updater' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_rdp_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_rdp_generate_key', array( __CLASS__, 'handle_generate_key' ) );
		add_action( 'admin_post_rdp_revoke_key', array( __CLASS__, 'handle_revoke_key' ) );
		add_action( 'admin_post_rdp_clear_log', array( __CLASS__, 'handle_clear_log' ) );
		add_action( 'admin_post_rdp_reset_rate_limit', array( __CLASS__, 'handle_reset_rate_limit' ) );
		add_action( 'wp_ajax_rdp_save_settings', array( __CLASS__, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_rdp_generate_key', array( __CLASS__, 'ajax_generate_key' ) );
		add_action( 'wp_ajax_rdp_revoke_key', array( __CLASS__, 'ajax_revoke_key' ) );
		add_action( 'wp_ajax_rdp_clear_log', array( __CLASS__, 'ajax_clear_log' ) );
		add_action( 'wp_ajax_rdp_reset_rate_limit', array( __CLASS__, 'ajax_reset_rate_limit' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'settings_link' ) );
	}

	public static function init_updater() {
		if ( class_exists( 'Royal_Draft_Publisher_Updater' ) ) {
			new Royal_Draft_Publisher_Updater( RDP_FILE, RDP_UPDATE_JSON_URL );
		}
	}

	public static function activate() {
		$settings = self::settings();
		if ( empty( $settings['author_id'] ) ) {
			$settings['author_id'] = get_current_user_id();
			self::save_settings( $settings );
		}
		if ( false === get_option( RDP_LOG_OPTION, false ) ) {
			add_option( RDP_LOG_OPTION, array(), '', false );
		}
	}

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
			return __( 'Schedule', 'royal-draft-publisher' );
		}
		if ( 'publish' === $status ) {
			return __( 'Publish', 'royal-draft-publisher' );
		}
		return __( 'Draft', 'royal-draft-publisher' );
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
			__( '%1$s +%2$d', 'royal-draft-publisher' ),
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
				'rdp_post_type_not_allowed',
				__( 'post_type must be a valid enabled post type slug string.', 'royal-draft-publisher' ),
				422,
				array( 'allowed_post_types' => $allowed )
			);
		}
		$slug = sanitize_key( $raw );
		if ( '' === $slug || $slug !== $raw || ! in_array( $slug, $allowed, true ) ) {
			return self::error(
				'rdp_post_type_not_allowed',
				sprintf(
					/* translators: %s: post type slug. */
					__( 'Post type "%s" is not enabled in plugin settings.', 'royal-draft-publisher' ),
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
			return __( 'Post', 'royal-draft-publisher' );
		}
		if ( 'page' === $post_type ) {
			return __( 'Page', 'royal-draft-publisher' );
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
			return __( 'Languages', 'royal-draft-publisher' );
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
			'rdp_post_type_unavailable',
			sprintf(
				/* translators: %s: post type slug. */
				__( 'The configured post type "%s" is not currently registered or available on this site.', 'royal-draft-publisher' ),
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
			return __( 'Draft-Only', 'royal-draft-publisher' );
		}
		if ( array( 'future' ) === $statuses ) {
			return __( 'Schedule-Only', 'royal-draft-publisher' );
		}
		if ( array( 'publish' ) === $statuses ) {
			return __( 'Publish-Only', 'royal-draft-publisher' );
		}
		if ( array( 'draft', 'future' ) === $statuses ) {
			return __( 'Draft & Schedule', 'royal-draft-publisher' );
		}
		if ( array( 'draft', 'publish' ) === $statuses ) {
			return __( 'Draft & Publish', 'royal-draft-publisher' );
		}
		if ( array( 'future', 'publish' ) === $statuses ) {
			return __( 'Schedule & Publish', 'royal-draft-publisher' );
		}
		if ( array( 'draft', 'future', 'publish' ) === $statuses ) {
			return __( 'Draft, Schedule & Publish', 'royal-draft-publisher' );
		}
		return __( 'Custom Statuses', 'royal-draft-publisher' );
	}

	private static function settings() {
		$saved = get_option( RDP_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	private static function save_settings( $settings ) {
		update_option( RDP_OPTION, $settings, false );
	}

	public static function settings_link( $links ) {
		$dashboard_url = admin_url( 'options-general.php?page=royal-draft-publisher' );
		$settings_url  = admin_url( 'options-general.php?page=royal-draft-publisher&tab=settings' );
		$about_url     = admin_url( 'options-general.php?page=royal-draft-publisher&tab=about' );
		array_unshift(
			$links,
			'<a href="' . esc_url( $dashboard_url ) . '">' . esc_html__( 'Dashboard', 'royal-draft-publisher' ) . '</a>',
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'royal-draft-publisher' ) . '</a>'
		);
		$links[] = '<a href="' . esc_url( $about_url ) . '">' . esc_html__( 'About', 'royal-draft-publisher' ) . '</a>';
		return $links;
	}

	public static function admin_menu() {
		add_options_page(
			__( 'Royal Draft Publisher', 'royal-draft-publisher' ),
			__( 'Royal Draft Publisher', 'royal-draft-publisher' ),
			'manage_options',
			'royal-draft-publisher',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	private static function notice_text( $code ) {
		$notices = array(
			'saved'        => __( 'Settings saved.', 'royal-draft-publisher' ),
			'revoked'      => __( 'Previous API key deleted. API access is now stopped.', 'royal-draft-publisher' ),
			'cleared'      => __( 'Recent API activity log cleared.', 'royal-draft-publisher' ),
			'limitreset'   => __( 'Hourly API request counter reset to 0.', 'royal-draft-publisher' ),
			'nokey'        => __( 'Generate an API key first before resetting the hourly counter.', 'royal-draft-publisher' ),
			'badposttype'  => __( 'Select at least one valid post type registered on this site.', 'royal-draft-publisher' ),
			'badstatus'    => __( 'Select at least one allowed post status (Draft, Schedule, or Publish).', 'royal-draft-publisher' ),
			'nopermission' => __( 'Enable at least one API action (Create new items or Edit existing items).', 'royal-draft-publisher' ),
			'noauthor'     => __( 'Choose a valid author user with permission to edit all selected post types.', 'royal-draft-publisher' ),
			'nopublishcap' => __( 'The selected author must have permission to publish/schedule all selected post types when Schedule, Publish, or Edit Published is enabled.', 'royal-draft-publisher' ),
			'badschedule'  => __( 'Enter a valid first schedule date (YYYY-MM-DD) and time when schedule date automation is enabled.', 'royal-draft-publisher' ),
		);
		return isset( $notices[ $code ] ) ? $notices[ $code ] : '';
	}

	public static function enqueue_assets( $hook ) {
		if ( 'settings_page_royal-draft-publisher' !== $hook ) {
			return;
		}
		$settings = self::settings();

		wp_enqueue_style(
			'rdp-sweetalert2',
			RDP_URL . 'assets/vendor/sweetalert2/sweetalert2.min.css',
			array(),
			'11.26.25'
		);
		wp_enqueue_script(
			'rdp-sweetalert2',
			RDP_URL . 'assets/vendor/sweetalert2/sweetalert2.min.js',
			array(),
			'11.26.25',
			true
		);

		$css_ver = file_exists( RDP_PATH . 'assets/css/admin.css' ) ? (string) filemtime( RDP_PATH . 'assets/css/admin.css' ) : RDP_VERSION;
		$js_ver  = file_exists( RDP_PATH . 'assets/js/admin.js' ) ? (string) filemtime( RDP_PATH . 'assets/js/admin.js' ) : RDP_VERSION;

		wp_enqueue_style(
			'rdp-admin',
			RDP_URL . 'assets/css/admin.css',
			array( 'rdp-sweetalert2' ),
			$css_ver
		);
		wp_enqueue_script(
			'rdp-admin',
			RDP_URL . 'assets/js/admin.js',
			array( 'rdp-sweetalert2' ),
			$js_ver,
			true
		);

		wp_localize_script(
			'rdp-admin',
			'rdpAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'rdp_admin_nonce' ),
				'hasKey'    => ! empty( $settings['key_hash'] ),
				'postTypes' => self::post_types_ui_map(),
				'i18n'      => array(
					'statusActive'       => __( 'API Active', 'royal-draft-publisher' ),
					'statusInactive'     => __( 'API Inactive', 'royal-draft-publisher' ),
					'generateKeyLabel'   => __( 'Generate API key', 'royal-draft-publisher' ),
					'rotateKeyLabel'     => __( 'Rotate API key', 'royal-draft-publisher' ),
					'activeKeyBadge'     => __( 'Active Key', 'royal-draft-publisher' ),
					'noKeyBadge'         => __( 'No Key', 'royal-draft-publisher' ),
					'noKeyText'          => __( 'No API key generated yet. Click Generate API key below to create one.', 'royal-draft-publisher' ),
					'createdPrefix'      => __( 'Created:', 'royal-draft-publisher' ),
					'hashedNote'         => __( 'SHA-256 hashed', 'royal-draft-publisher' ),
					'saving'             => __( 'Saving...', 'royal-draft-publisher' ),
					'generating'         => __( 'Generating...', 'royal-draft-publisher' ),
					'revoking'           => __( 'Deleting...', 'royal-draft-publisher' ),
					'clearingLog'          => __( 'Clearing...', 'royal-draft-publisher' ),
					'resettingLimit'       => __( 'Resetting...', 'royal-draft-publisher' ),
					'saved'                => __( 'Settings saved.', 'royal-draft-publisher' ),
					'revoked'              => __( 'Previous API key deleted. API access stopped.', 'royal-draft-publisher' ),
					'logCleared'           => __( 'Activity log cleared.', 'royal-draft-publisher' ),
					'limitReset'           => __( 'Hourly API request counter reset to 0.', 'royal-draft-publisher' ),
					'baseCopied'         => __( 'API base URL copied.', 'royal-draft-publisher' ),
					'errorTitle'         => __( 'Could not complete action', 'royal-draft-publisher' ),
					'requestFailed'      => __( 'Something went wrong. Please try again.', 'royal-draft-publisher' ),
					'keyModalTitle'      => __( 'Your API Key is Ready', 'royal-draft-publisher' ),
					'keyModalNotice'     => __( 'Copy this key now and paste it into the secure connect page. It will never be shown again, and only a SHA-256 hash is stored on this site.', 'royal-draft-publisher' ),
					'keyModalConfirm'    => __( "I've copied and saved it", 'royal-draft-publisher' ),
					'copyKey'            => __( 'Copy Key', 'royal-draft-publisher' ),
					'copied'             => __( 'Copied!', 'royal-draft-publisher' ),
					'apiBaseLabel'       => __( 'API Base:', 'royal-draft-publisher' ),
					'rotateConfirmTitle' => __( 'Rotate API Key?', 'royal-draft-publisher' ),
					'rotateConfirmText'  => __( 'Generating a new key immediately deletes and invalidates the previous key. Any connected tool using the old key will stop working.', 'royal-draft-publisher' ),
					'rotateProgressText' => __( 'Invalidating previous key and generating a new secure API key...', 'royal-draft-publisher' ),
					'rotateConfirmBtn'   => __( 'Yes, generate new key', 'royal-draft-publisher' ),
					'generatingKeyTitle' => __( 'Generating API Key...', 'royal-draft-publisher' ),
					'generatingKeyText'  => __( 'Creating a new 192-bit API key and storing its SHA-256 hash...', 'royal-draft-publisher' ),
					'revokeConfirmTitle' => __( 'Delete API Key?', 'royal-draft-publisher' ),
					'revokeConfirmText'  => __( 'This permanently deletes the existing API key and stops all API access immediately.', 'royal-draft-publisher' ),
					'revokeProgressText' => __( 'Deleting API key hash and stopping API access...', 'royal-draft-publisher' ),
					'revokeConfirmBtn'   => __( 'Yes, delete key', 'royal-draft-publisher' ),
					'revokeDoneTitle'    => __( 'API Key Deleted', 'royal-draft-publisher' ),
					'revokeDoneText'     => __( 'The previous API key has been permanently deleted and API access is now stopped.', 'royal-draft-publisher' ),
					'clearLogConfirmTitle' => __( 'Clear Activity Log?', 'royal-draft-publisher' ),
					'clearLogConfirmText'  => __( 'This removes the stored recent API activity history from this page.', 'royal-draft-publisher' ),
					'clearLogProgressText' => __( 'Clearing stored API activity log...', 'royal-draft-publisher' ),
					'clearLogConfirmBtn'   => __( 'Yes, clear log', 'royal-draft-publisher' ),
					'clearLogDoneTitle'    => __( 'Activity Log Cleared', 'royal-draft-publisher' ),
					'clearLogDoneText'     => __( 'Recent API activity history has been cleared.', 'royal-draft-publisher' ),
					'resetLimitConfirmTitle' => __( 'Reset Hourly Counter?', 'royal-draft-publisher' ),
					'resetLimitConfirmText'  => __( 'This resets the active API key request count for the current UTC hour back to 0. Per-IP failed-login locks are not affected.', 'royal-draft-publisher' ),
					'resetLimitProgressText' => __( 'Resetting current-hour API request counter...', 'royal-draft-publisher' ),
					'resetLimitConfirmBtn'   => __( 'Yes, reset counter', 'royal-draft-publisher' ),
					'resetLimitDoneTitle'    => __( 'Hourly Counter Reset', 'royal-draft-publisher' ),
					'resetLimitDoneText'     => __( 'The current UTC hour request counter is now 0.', 'royal-draft-publisher' ),
					'rateLimitChipFormat'    => __( '%d req / hour', 'royal-draft-publisher' ),
					'rateUsageFormat'        => __( 'Used this hour: %1$d / %2$d (resets in %3$d min)', 'royal-draft-publisher' ),
					'rateUsageReachedFormat' => __( 'Used this hour: %1$d / %2$d — Limit reached (resets in %3$d min)', 'royal-draft-publisher' ),
					'ok'                   => __( 'OK', 'royal-draft-publisher' ),
					'cancel'               => __( 'Cancel', 'royal-draft-publisher' ),
					'modeDraft'            => __( 'Draft-Only', 'royal-draft-publisher' ),
					'modeFuture'           => __( 'Schedule-Only', 'royal-draft-publisher' ),
					'modePublish'          => __( 'Publish-Only', 'royal-draft-publisher' ),
					'modeBoth'             => __( 'Draft & Schedule', 'royal-draft-publisher' ),
					'modeDraftPublish'     => __( 'Draft & Publish', 'royal-draft-publisher' ),
					'modeSchedulePublish'  => __( 'Schedule & Publish', 'royal-draft-publisher' ),
					'modeAll'              => __( 'Draft, Schedule & Publish', 'royal-draft-publisher' ),
					'statusDraftLabel'     => __( 'Draft', 'royal-draft-publisher' ),
					'statusFutureLabel'    => __( 'Schedule', 'royal-draft-publisher' ),
					'statusPublishLabel'   => __( 'Publish', 'royal-draft-publisher' ),
					'needOneStatus'        => __( 'Select at least one allowed post status before saving.', 'royal-draft-publisher' ),
					'needOneAction'        => __( 'Enable at least Create new items or Edit existing items before saving.', 'royal-draft-publisher' ),
					'nextSlotPrefix'       => __( 'Next post will get:', 'royal-draft-publisher' ),
					'noScheduleDate'       => __( 'Set a first schedule date to preview the next slot.', 'royal-draft-publisher' ),
					'pastScheduleWarn'     => __( 'The selected date and time is in the past. Scheduled posts require a date at least 2 minutes in the future.', 'royal-draft-publisher' ),
					'noCustomTaxonomies'   => __( 'No additional taxonomies are registered for the selected post type(s) on this site.', 'royal-draft-publisher' ),
					'termSingular'         => __( '%d term', 'royal-draft-publisher' ),
					'termPlural'           => __( '%d terms', 'royal-draft-publisher' ),
					'needOnePostType'      => __( 'Select at least one post type before saving.', 'royal-draft-publisher' ),
					'authorEditWarnFormat' => __( 'This user lacks permission to edit/create items for: %s.', 'royal-draft-publisher' ),
					'authorPubWarnFormat'  => __( 'This user lacks permission to publish/schedule items for: %s.', 'royal-draft-publisher' ),
					'kpiMultiFormat'       => __( '%1$s +%2$d', 'royal-draft-publisher' ),
					'selectedCountFormat'  => __( '%d selected', 'royal-draft-publisher' ),
					'noMatchPostTypes'     => __( 'No post types match your filter.', 'royal-draft-publisher' ),
					'permCreate'           => __( 'Create', 'royal-draft-publisher' ),
					'permEdit'             => __( 'Edit', 'royal-draft-publisher' ),
					'permEditPublished'    => __( 'Edit Live', 'royal-draft-publisher' ),
					'permNone'             => __( 'None', 'royal-draft-publisher' ),
					'defaultTag'           => __( 'default', 'royal-draft-publisher' ),
					'taxDescDefault'       => __( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Categories and tags remain separately managed.', 'royal-draft-publisher' ),
					'taxDescNoCatTags'     => __( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories and tags are not registered for the selected post type(s), so they are optional.', 'royal-draft-publisher' ),
					'taxDescNoCat'         => __( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories are not registered for the selected post type(s), so category_slugs is optional.', 'royal-draft-publisher' ),
					'taxDescNoTags'        => __( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in tags are not registered for the selected post type(s), so tags is optional.', 'royal-draft-publisher' ),
					'taxDescMixed'         => __( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories and tags are required/allowed per post type support.', 'royal-draft-publisher' ),
				),
			)
		);
	}

	private static function seo_label() {
		$seo = self::seo_plugin();
		if ( 'rank-math' === $seo ) {
			return 'Rank Math';
		}
		if ( 'yoast' === $seo ) {
			return 'Yoast SEO';
		}
		return __( 'None detected', 'royal-draft-publisher' );
	}

	private static function log_entries() {
		$log = get_option( RDP_LOG_OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	private static function ui_state_payload( $settings, $extra = array() ) {
		$allowed_post_types   = self::active_allowed_post_types( $settings );
		$default_post_type    = self::default_post_type( $settings );
		$unavailable_types    = self::unavailable_saved_post_types( $settings );
		$allowed_statuses     = self::active_allowed_statuses( $settings );
		$default_status       = self::default_post_status( $settings );
		$post_mode            = self::derive_post_mode( $allowed_statuses );
		$allow_create         = ! empty( $settings['allow_create'] );
		$allow_edit           = ! empty( $settings['allow_edit'] );
		$allow_edit_published = $allow_edit && ! empty( $settings['allow_edit_published'] );
		$rate_limit           = self::rate_limit_status( $settings );
		return array_merge(
			array(
				'enabled'                => ! empty( $settings['enabled'] ),
				'has_key'                => ! empty( $settings['key_hash'] ),
				'key_prefix'             => (string) $settings['key_prefix'],
				'key_created'            => (string) $settings['key_created'],
				'author_id'              => (int) $settings['author_id'],
				'max_image_mb'           => (int) $settings['max_image_mb'],
				'hourly_limit'           => (int) $rate_limit['limit'],
				'rate_limit_used'        => (int) $rate_limit['used'],
				'rate_limit_remaining'   => (int) $rate_limit['remaining'],
				'reset_in_minutes'       => (int) $rate_limit['reset_in_minutes'],
				'post_type'              => $default_post_type,
				'post_type_label'        => self::post_type_label( $default_post_type ),
				'post_types_kpi_label'   => self::post_types_kpi_label( $allowed_post_types, $default_post_type ),
				'allowed_post_types'     => $allowed_post_types,
				'unavailable_post_types' => $unavailable_types,
				'post_type_available'    => ! empty( $allowed_post_types ) && empty( $unavailable_types ),
				'supports_categories'    => self::post_type_supports_taxonomy( $default_post_type, 'category' ),
				'supports_tags'          => self::post_type_supports_taxonomy( $default_post_type, 'post_tag' ),
				'post_mode'              => $post_mode,
				'allowed_statuses'       => $allowed_statuses,
				'default_status'         => $default_status,
				'allow_create'           => $allow_create,
				'allow_edit'             => $allow_edit,
				'allow_edit_published'   => $allow_edit_published,
				'mode_label'             => self::mode_label( $post_mode, $allowed_statuses ),
				'schedule_enabled'       => ! empty( $settings['schedule_enabled'] ),
				'schedule_start_date'    => (string) $settings['schedule_start_date'],
				'schedule_time'          => (string) $settings['schedule_time'],
				'schedule_interval_days' => (int) $settings['schedule_interval_days'],
				'schedule_next_date'     => (string) $settings['schedule_next_date'],
				'allowed_taxonomies'      => self::active_allowed_taxonomies( $settings, $allowed_post_types ),
				'allowed_read_meta_keys'  => self::parse_meta_keys_input( isset( $settings['allowed_read_meta_keys'] ) ? $settings['allowed_read_meta_keys'] : array() ),
				'allowed_write_meta_keys' => self::parse_meta_keys_input( isset( $settings['allowed_write_meta_keys'] ) ? $settings['allowed_write_meta_keys'] : array() ),
				'api_base'                => rest_url( RDP_NAMESPACE ),
				'log'                    => array_slice( self::log_entries(), 0, 50 ),
			),
			$extra
		);
	}

	private static function action_label( $action ) {
		$labels = array(
			'create_draft'     => __( 'Create Draft', 'royal-draft-publisher' ),
			'create_scheduled' => __( 'Create Scheduled', 'royal-draft-publisher' ),
			'create_published' => __( 'Create Published', 'royal-draft-publisher' ),
			'update_draft'     => __( 'Update Draft', 'royal-draft-publisher' ),
			'update_scheduled' => __( 'Update Scheduled', 'royal-draft-publisher' ),
			'update_published' => __( 'Update Published', 'royal-draft-publisher' ),
			'upload_media'     => __( 'Upload Media', 'royal-draft-publisher' ),
			'list_items'       => __( 'List Items', 'royal-draft-publisher' ),
			'generate_key'     => __( 'Generate Key', 'royal-draft-publisher' ),
			'revoke_key'       => __( 'Delete Key', 'royal-draft-publisher' ),
			'reset_rate_limit' => __( 'Reset Quota', 'royal-draft-publisher' ),
			'auth'             => __( 'Auth Failure', 'royal-draft-publisher' ),
		);
		$key = sanitize_key( (string) $action );
		if ( isset( $labels[ $key ] ) ) {
			return $labels[ $key ];
		}
		return self::english_label_from_slug( $key );
	}

	private static function dashboard_stats( $settings, $log, $rate_limit, $allowed_post_types, $allowed_statuses ) {
		$tz = wp_timezone();

		// 1. Content counts across enabled post types.
		$draft_total   = 0;
		$future_total  = 0;
		$publish_total = 0;
		$by_post_type  = array();

		foreach ( $allowed_post_types as $pt_slug ) {
			$counts  = wp_count_posts( $pt_slug );
			$draft   = ( is_object( $counts ) && isset( $counts->draft ) ) ? (int) $counts->draft : 0;
			$future  = ( is_object( $counts ) && isset( $counts->future ) ) ? (int) $counts->future : 0;
			$publish = ( is_object( $counts ) && isset( $counts->publish ) ) ? (int) $counts->publish : 0;
			$sum     = $draft + $future + $publish;

			$draft_total   += $draft;
			$future_total  += $future;
			$publish_total += $publish;

			$by_post_type[] = array(
				'slug'    => $pt_slug,
				'label'   => self::post_type_label( $pt_slug ),
				'draft'   => $draft,
				'future'  => $future,
				'publish' => $publish,
				'total'   => $sum,
			);
		}
		$content_total = $draft_total + $future_total + $publish_total;

		// 2. Last 7 days buckets in site timezone.
		$today = new DateTimeImmutable( 'today', $tz );
		$days  = array();
		for ( $i = 6; $i >= 0; $i-- ) {
			$d    = $today->modify( '-' . $i . ' days' );
			$ymd  = $d->format( 'Y-m-d' );
			$days[ $ymd ] = array(
				'date'    => $ymd,
				'label'   => $d->format( 'D' ),
				'short'   => $d->format( 'M j' ),
				'success' => 0,
				'other'   => 0,
				'total'   => 0,
			);
		}

		// 3. Log stats.
		$log_total     = count( $log );
		$log_success   = 0;
		$log_warnings  = 0;
		$log_errors    = 0;
		$action_counts = array();

		foreach ( $log as $entry ) {
			$result = isset( $entry['result'] ) ? sanitize_key( (string) $entry['result'] ) : '';
			$action = isset( $entry['action'] ) ? sanitize_key( (string) $entry['action'] ) : 'unknown';
			$time   = isset( $entry['time'] ) ? (string) $entry['time'] : '';
			$ymd    = substr( $time, 0, 10 );

			if ( 'success' === $result ) {
				++$log_success;
			} elseif ( 'invalid_key' === $result ) {
				++$log_errors;
			} else {
				++$log_warnings;
			}

			if ( ! isset( $action_counts[ $action ] ) ) {
				$action_counts[ $action ] = 0;
			}
			++$action_counts[ $action ];

			if ( isset( $days[ $ymd ] ) ) {
				if ( 'success' === $result ) {
					++$days[ $ymd ]['success'];
				} else {
					++$days[ $ymd ]['other'];
				}
				++$days[ $ymd ]['total'];
			}
		}

		arsort( $action_counts );
		$success_rate = $log_total > 0 ? (int) round( ( $log_success / $log_total ) * 100 ) : null;
		$quota_limit  = max( 1, (int) $rate_limit['limit'] );
		$quota_used   = (int) $rate_limit['used'];
		$quota_pct    = min( 100, (int) round( ( $quota_used / $quota_limit ) * 100 ) );
		$author_obj   = ! empty( $settings['author_id'] ) ? get_userdata( (int) $settings['author_id'] ) : false;
		$author_name  = $author_obj ? $author_obj->display_name : __( 'Not set', 'royal-draft-publisher' );

		$max_day_total = 0;
		foreach ( $days as $day ) {
			if ( $day['total'] > $max_day_total ) {
				$max_day_total = $day['total'];
			}
		}

		return array(
			'content_total' => $content_total,
			'draft_total'   => $draft_total,
			'future_total'  => $future_total,
			'publish_total' => $publish_total,
			'by_post_type'  => $by_post_type,
			'log_total'     => $log_total,
			'log_success'   => $log_success,
			'log_warnings'  => $log_warnings,
			'log_errors'    => $log_errors,
			'success_rate'  => $success_rate,
			'action_counts' => $action_counts,
			'daily'         => array_values( $days ),
			'max_day_total' => $max_day_total,
			'quota_pct'     => $quota_pct,
			'author_name'   => $author_name,
			'is_ssl'        => is_ssl(),
			'mode_label'    => self::mode_label( self::derive_post_mode( $allowed_statuses ), $allowed_statuses ),
		);
	}

	private static function render_dashboard_tab( $settings, $log, $rate_limit, $allowed_post_types, $default_post_type, $allowed_statuses, $default_status, $allow_create, $allow_edit, $allow_edit_published, $has_key, $is_active, $schedule_enabled, $next_date, $settings_tab_url, $activity_tab_url ) {
		$stats = self::dashboard_stats( $settings, $log, $rate_limit, $allowed_post_types, $allowed_statuses );

		// Donut chart geometry (radius 42, circumference ~263.89).
		$radius = 42;
		$circ   = 2 * M_PI * $radius;
		$total  = (int) $stats['content_total'];
		$seg_draft   = $total > 0 ? ( $stats['draft_total'] / $total ) * $circ : 0;
		$seg_future  = $total > 0 ? ( $stats['future_total'] / $total ) * $circ : 0;
		$seg_publish = $total > 0 ? ( $stats['publish_total'] / $total ) * $circ : 0;

		$pct_draft   = $total > 0 ? (int) round( ( $stats['draft_total'] / $total ) * 100 ) : 0;
		$pct_future  = $total > 0 ? (int) round( ( $stats['future_total'] / $total ) * 100 ) : 0;
		$pct_publish = $total > 0 ? (int) round( ( $stats['publish_total'] / $total ) * 100 ) : 0;

		// 7-day SVG bar chart scale.
		$chart_max = max( 4, (int) $stats['max_day_total'] );
		$mid_tick  = (int) ceil( $chart_max / 2 );
		$plot_top  = 16;
		$plot_bot  = 152;
		$plot_h    = $plot_bot - $plot_top;

		// Top actions (limit 6).
		$top_actions = array_slice( $stats['action_counts'], 0, 6, true );
		$max_action  = ! empty( $top_actions ) ? max( $top_actions ) : 1;

		// Recent 5 log entries preview.
		$recent_log = array_slice( $log, 0, 5 );
		?>
		<div class="rdp-dash-stats">
			<div class="rdp-stat-card">
				<div class="rdp-stat-top">
					<span class="rdp-stat-label"><?php esc_html_e( 'API Status', 'royal-draft-publisher' ); ?></span>
					<span class="rdp-stat-icon <?php echo $is_active ? 'rdp-stat-icon--success' : 'rdp-stat-icon--muted'; ?>" aria-hidden="true">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
							<path d="M9 12l2 2 4-4"/>
						</svg>
					</span>
				</div>
				<div class="rdp-stat-val">
					<?php echo $is_active ? esc_html__( 'Active', 'royal-draft-publisher' ) : esc_html__( 'Inactive', 'royal-draft-publisher' ); ?>
				</div>
				<div class="rdp-stat-meta">
					<?php if ( $has_key ) : ?>
						<code><?php echo esc_html( $settings['key_prefix'] . '…' ); ?></code>
					<?php else : ?>
						<?php esc_html_e( 'No API key generated yet', 'royal-draft-publisher' ); ?>
					<?php endif; ?>
				</div>
			</div>

			<div class="rdp-stat-card">
				<div class="rdp-stat-top">
					<span class="rdp-stat-label"><?php esc_html_e( 'Hourly Quota', 'royal-draft-publisher' ); ?></span>
					<span class="rdp-stat-icon rdp-stat-icon--primary" aria-hidden="true">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
						</svg>
					</span>
				</div>
				<div class="rdp-stat-val">
					<?php echo esc_html( number_format_i18n( (int) $rate_limit['used'] ) ); ?>
					<span class="rdp-stat-val-sub">/ <?php echo esc_html( number_format_i18n( (int) $rate_limit['limit'] ) ); ?></span>
				</div>
				<div class="rdp-progress">
					<div class="rdp-progress-fill <?php echo $stats['quota_pct'] >= 90 ? 'rdp-progress-fill--danger' : ''; ?>" style="width: <?php echo esc_attr( $stats['quota_pct'] ); ?>%;"></div>
				</div>
				<div class="rdp-stat-meta">
					<?php
					printf(
						/* translators: %d: minutes until UTC hour reset. */
						esc_html__( 'Resets in %d min', 'royal-draft-publisher' ),
						(int) $rate_limit['reset_in_minutes']
					);
					?>
				</div>
			</div>

			<div class="rdp-stat-card">
				<div class="rdp-stat-top">
					<span class="rdp-stat-label"><?php esc_html_e( 'Managed Content', 'royal-draft-publisher' ); ?></span>
					<span class="rdp-stat-icon rdp-stat-icon--indigo" aria-hidden="true">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>
						</svg>
					</span>
				</div>
				<div class="rdp-stat-val"><?php echo esc_html( number_format_i18n( $stats['content_total'] ) ); ?></div>
				<div class="rdp-stat-meta">
					<?php
					printf(
						/* translators: 1: draft count, 2: scheduled count, 3: published count. */
						esc_html__( '%1$s draft · %2$s sched · %3$s live', 'royal-draft-publisher' ),
						esc_html( number_format_i18n( $stats['draft_total'] ) ),
						esc_html( number_format_i18n( $stats['future_total'] ) ),
						esc_html( number_format_i18n( $stats['publish_total'] ) )
					);
					?>
				</div>
			</div>

			<div class="rdp-stat-card">
				<div class="rdp-stat-top">
					<span class="rdp-stat-label"><?php esc_html_e( 'Activity Health', 'royal-draft-publisher' ); ?></span>
					<span class="rdp-stat-icon <?php echo ( null !== $stats['success_rate'] && $stats['success_rate'] < 80 ) ? 'rdp-stat-icon--warn' : 'rdp-stat-icon--success'; ?>" aria-hidden="true">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
						</svg>
					</span>
				</div>
				<div class="rdp-stat-val">
					<?php echo null !== $stats['success_rate'] ? esc_html( $stats['success_rate'] . '%' ) : '&mdash;'; ?>
				</div>
				<div class="rdp-stat-meta">
					<?php
					if ( $stats['log_total'] > 0 ) {
						printf(
							/* translators: 1: successful requests, 2: total logged events. */
							esc_html__( '%1$d success of %2$d events', 'royal-draft-publisher' ),
							(int) $stats['log_success'],
							(int) $stats['log_total']
						);
					} else {
						esc_html_e( 'No logged events yet', 'royal-draft-publisher' );
					}
					?>
				</div>
			</div>
		</div>

		<!-- Charts Row -->
		<div class="rdp-dash-charts">
			<section class="rdp-card">
				<div class="rdp-card-head">
					<div class="rdp-card-title-wrap">
						<div class="rdp-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'API Activity (Last 7 Days)', 'royal-draft-publisher' ); ?></h2>
							<p class="rdp-card-sub"><?php esc_html_e( 'Grouped from the stored activity log in site timezone.', 'royal-draft-publisher' ); ?></p>
						</div>
					</div>
					<div class="rdp-chart-legend-inline">
						<span class="rdp-legend-dot rdp-legend-dot--success"></span><span><?php esc_html_e( 'Success', 'royal-draft-publisher' ); ?></span>
						<span class="rdp-legend-dot rdp-legend-dot--warn"></span><span><?php esc_html_e( 'Alert / Error', 'royal-draft-publisher' ); ?></span>
					</div>
				</div>
				<div class="rdp-card-body rdp-chart-body">
					<svg class="rdp-bar-svg" viewBox="0 0 480 188" role="img" aria-label="<?php esc_attr_e( 'API activity bar chart for the last 7 days', 'royal-draft-publisher' ); ?>">
						<!-- Horizontal grid lines -->
						<line x1="36" y1="<?php echo esc_attr( $plot_top ); ?>" x2="466" y2="<?php echo esc_attr( $plot_top ); ?>" stroke="#e2e8f0" stroke-dasharray="3 3" />
						<line x1="36" y1="<?php echo esc_attr( (int) ( ( $plot_top + $plot_bot ) / 2 ) ); ?>" x2="466" y2="<?php echo esc_attr( (int) ( ( $plot_top + $plot_bot ) / 2 ) ); ?>" stroke="#e2e8f0" stroke-dasharray="3 3" />
						<line x1="36" y1="<?php echo esc_attr( $plot_bot ); ?>" x2="466" y2="<?php echo esc_attr( $plot_bot ); ?>" stroke="#cbd5e1" />

						<!-- Y axis labels -->
						<text x="28" y="<?php echo esc_attr( $plot_top + 4 ); ?>" text-anchor="end" font-size="10.5" fill="#64748b"><?php echo esc_html( (string) $chart_max ); ?></text>
						<text x="28" y="<?php echo esc_attr( (int) ( ( $plot_top + $plot_bot ) / 2 ) + 4 ); ?>" text-anchor="end" font-size="10.5" fill="#64748b"><?php echo esc_html( (string) $mid_tick ); ?></text>
						<text x="28" y="<?php echo esc_attr( $plot_bot + 4 ); ?>" text-anchor="end" font-size="10.5" fill="#64748b">0</text>

						<?php
						$slot_w = ( 466 - 44 ) / 7;
						$bar_w  = 28;
						foreach ( $stats['daily'] as $idx => $day ) :
							$cx       = 44 + ( $idx * $slot_w ) + ( $slot_w / 2 );
							$bx       = $cx - ( $bar_w / 2 );
							$h_ok     = $chart_max > 0 ? ( $day['success'] / $chart_max ) * $plot_h : 0;
							$h_other  = $chart_max > 0 ? ( $day['other'] / $chart_max ) * $plot_h : 0;
							$y_ok     = $plot_bot - $h_ok;
							$y_other  = $y_ok - $h_other;
							$tip_text = sprintf(
								/* translators: 1: short date, 2: success count, 3: alert/error count. */
								__( '%1$s: %2$d success, %3$d alert/error', 'royal-draft-publisher' ),
								$day['short'],
								(int) $day['success'],
								(int) $day['other']
							);
							?>
							<g>
								<title><?php echo esc_html( $tip_text ); ?></title>
								<rect x="<?php echo esc_attr( round( $bx, 1 ) ); ?>" y="<?php echo esc_attr( $plot_top ); ?>" width="<?php echo esc_attr( $bar_w ); ?>" height="<?php echo esc_attr( $plot_h ); ?>" rx="6" fill="#f8fafc" />
								<?php if ( $h_ok > 0 ) : ?>
									<rect x="<?php echo esc_attr( round( $bx, 1 ) ); ?>" y="<?php echo esc_attr( round( $y_ok, 1 ) ); ?>" width="<?php echo esc_attr( $bar_w ); ?>" height="<?php echo esc_attr( round( $h_ok, 1 ) ); ?>" rx="<?php echo $h_other > 0 ? '0' : '5'; ?>" fill="#059669" />
								<?php endif; ?>
								<?php if ( $h_other > 0 ) : ?>
									<rect x="<?php echo esc_attr( round( $bx, 1 ) ); ?>" y="<?php echo esc_attr( round( $y_other, 1 ) ); ?>" width="<?php echo esc_attr( $bar_w ); ?>" height="<?php echo esc_attr( round( $h_other, 1 ) ); ?>" rx="5" fill="#f59e0b" />
								<?php endif; ?>
								<?php if ( $day['total'] > 0 ) : ?>
									<text x="<?php echo esc_attr( round( $cx, 1 ) ); ?>" y="<?php echo esc_attr( max( $plot_top - 4, round( $y_other - 5, 1 ) ) ); ?>" text-anchor="middle" font-size="10" font-weight="600" fill="#334155"><?php echo esc_html( (string) $day['total'] ); ?></text>
								<?php endif; ?>
								<text x="<?php echo esc_attr( round( $cx, 1 ) ); ?>" y="170" text-anchor="middle" font-size="11" font-weight="600" fill="#475569"><?php echo esc_html( $day['label'] ); ?></text>
								<text x="<?php echo esc_attr( round( $cx, 1 ) ); ?>" y="183" text-anchor="middle" font-size="9.5" fill="#94a3b8"><?php echo esc_html( $day['short'] ); ?></text>
							</g>
						<?php endforeach; ?>
					</svg>
				</div>
			</section>

			<section class="rdp-card">
				<div class="rdp-card-head">
					<div class="rdp-card-title-wrap">
						<div class="rdp-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Content by Status', 'royal-draft-publisher' ); ?></h2>
							<p class="rdp-card-sub"><?php esc_html_e( 'Across all currently allowed post types.', 'royal-draft-publisher' ); ?></p>
						</div>
					</div>
				</div>
				<div class="rdp-card-body rdp-donut-wrap">
					<div class="rdp-donut-svg-wrap">
						<svg class="rdp-donut-svg" viewBox="0 0 120 120" role="img" aria-label="<?php esc_attr_e( 'Content status breakdown donut chart', 'royal-draft-publisher' ); ?>">
							<circle cx="60" cy="60" r="<?php echo esc_attr( $radius ); ?>" fill="none" stroke="#e2e8f0" stroke-width="14" />
							<?php if ( $total > 0 ) : ?>
								<?php if ( $seg_draft > 0 ) : ?>
									<circle cx="60" cy="60" r="<?php echo esc_attr( $radius ); ?>" fill="none" stroke="#4f46e5" stroke-width="14" stroke-dasharray="<?php echo esc_attr( round( $seg_draft, 2 ) . ' ' . round( $circ, 2 ) ); ?>" stroke-dashoffset="0" transform="rotate(-90 60 60)" />
								<?php endif; ?>
								<?php if ( $seg_future > 0 ) : ?>
									<circle cx="60" cy="60" r="<?php echo esc_attr( $radius ); ?>" fill="none" stroke="#f59e0b" stroke-width="14" stroke-dasharray="<?php echo esc_attr( round( $seg_future, 2 ) . ' ' . round( $circ, 2 ) ); ?>" stroke-dashoffset="<?php echo esc_attr( round( -$seg_draft, 2 ) ); ?>" transform="rotate(-90 60 60)" />
								<?php endif; ?>
								<?php if ( $seg_publish > 0 ) : ?>
									<circle cx="60" cy="60" r="<?php echo esc_attr( $radius ); ?>" fill="none" stroke="#059669" stroke-width="14" stroke-dasharray="<?php echo esc_attr( round( $seg_publish, 2 ) . ' ' . round( $circ, 2 ) ); ?>" stroke-dashoffset="<?php echo esc_attr( round( -( $seg_draft + $seg_future ), 2 ) ); ?>" transform="rotate(-90 60 60)" />
								<?php endif; ?>
							<?php endif; ?>
							<text x="60" y="57" text-anchor="middle" font-size="18" font-weight="700" fill="#0f172a"><?php echo esc_html( number_format_i18n( $total ) ); ?></text>
							<text x="60" y="72" text-anchor="middle" font-size="10" font-weight="600" fill="#64748b"><?php esc_html_e( 'TOTAL', 'royal-draft-publisher' ); ?></text>
						</svg>
					</div>
					<ul class="rdp-donut-legend">
						<li>
							<span class="rdp-legend-left"><span class="rdp-legend-dot rdp-legend-dot--indigo"></span><?php esc_html_e( 'Draft', 'royal-draft-publisher' ); ?></span>
							<span class="rdp-legend-val"><strong><?php echo esc_html( number_format_i18n( $stats['draft_total'] ) ); ?></strong> <small><?php echo esc_html( $pct_draft . '%' ); ?></small></span>
						</li>
						<li>
							<span class="rdp-legend-left"><span class="rdp-legend-dot rdp-legend-dot--warn"></span><?php esc_html_e( 'Scheduled', 'royal-draft-publisher' ); ?></span>
							<span class="rdp-legend-val"><strong><?php echo esc_html( number_format_i18n( $stats['future_total'] ) ); ?></strong> <small><?php echo esc_html( $pct_future . '%' ); ?></small></span>
						</li>
						<li>
							<span class="rdp-legend-left"><span class="rdp-legend-dot rdp-legend-dot--success"></span><?php esc_html_e( 'Published', 'royal-draft-publisher' ); ?></span>
							<span class="rdp-legend-val"><strong><?php echo esc_html( number_format_i18n( $stats['publish_total'] ) ); ?></strong> <small><?php echo esc_html( $pct_publish . '%' ); ?></small></span>
						</li>
					</ul>
				</div>
			</section>
		</div>

		<!-- Breakdown Row -->
		<div class="rdp-dash-grid">
			<section class="rdp-card">
				<div class="rdp-card-head">
					<div class="rdp-card-title-wrap">
						<div class="rdp-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Top API Actions', 'royal-draft-publisher' ); ?></h2>
							<p class="rdp-card-sub"><?php esc_html_e( 'Most frequent actions from recent activity.', 'royal-draft-publisher' ); ?></p>
						</div>
					</div>
				</div>
				<div class="rdp-card-body">
					<?php if ( empty( $top_actions ) ) : ?>
						<p class="rdp-empty-compact"><?php esc_html_e( 'No API activity recorded yet.', 'royal-draft-publisher' ); ?></p>
					<?php else : ?>
						<div class="rdp-action-bars">
							<?php foreach ( $top_actions as $action_key => $cnt ) : ?>
								<?php $pct = max( 4, (int) round( ( $cnt / max( 1, $max_action ) ) * 100 ) ); ?>
								<div class="rdp-action-bar-row">
									<div class="rdp-action-bar-head">
										<span><?php echo esc_html( self::action_label( $action_key ) ); ?></span>
										<strong class="rdp-mono"><?php echo esc_html( number_format_i18n( $cnt ) ); ?></strong>
									</div>
									<div class="rdp-progress">
										<div class="rdp-progress-fill" style="width: <?php echo esc_attr( $pct ); ?>%;"></div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</section>

			<section class="rdp-card">
				<div class="rdp-card-head">
					<div class="rdp-card-title-wrap">
						<div class="rdp-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Content by Post Type', 'royal-draft-publisher' ); ?></h2>
							<p class="rdp-card-sub"><?php esc_html_e( 'Counts for post types enabled in Settings.', 'royal-draft-publisher' ); ?></p>
						</div>
					</div>
				</div>
				<div class="rdp-table-wrap">
					<table class="rdp-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Post Type', 'royal-draft-publisher' ); ?></th>
								<th class="rdp-num"><?php esc_html_e( 'Draft', 'royal-draft-publisher' ); ?></th>
								<th class="rdp-num"><?php esc_html_e( 'Scheduled', 'royal-draft-publisher' ); ?></th>
								<th class="rdp-num"><?php esc_html_e( 'Published', 'royal-draft-publisher' ); ?></th>
								<th class="rdp-num"><?php esc_html_e( 'Total', 'royal-draft-publisher' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $stats['by_post_type'] ) ) : ?>
								<tr>
									<td colspan="5" class="rdp-empty-compact"><?php esc_html_e( 'No allowed post types selected.', 'royal-draft-publisher' ); ?></td>
								</tr>
							<?php else : ?>
								<?php foreach ( $stats['by_post_type'] as $row ) : ?>
									<tr>
										<td>
											<strong><?php echo esc_html( $row['label'] ); ?></strong>
											<code class="rdp-inline-code"><?php echo esc_html( $row['slug'] ); ?></code>
										</td>
										<td class="rdp-num rdp-mono"><?php echo esc_html( number_format_i18n( $row['draft'] ) ); ?></td>
										<td class="rdp-num rdp-mono"><?php echo esc_html( number_format_i18n( $row['future'] ) ); ?></td>
										<td class="rdp-num rdp-mono"><?php echo esc_html( number_format_i18n( $row['publish'] ) ); ?></td>
										<td class="rdp-num rdp-mono"><strong><?php echo esc_html( number_format_i18n( $row['total'] ) ); ?></strong></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</section>
		</div>

		<!-- Bottom Row: Recent Activity Preview + Environment Snapshot -->
		<div class="rdp-dash-grid">
			<section class="rdp-card">
				<div class="rdp-card-head">
					<div class="rdp-card-title-wrap">
						<div class="rdp-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Recent Activity', 'royal-draft-publisher' ); ?></h2>
							<p class="rdp-card-sub"><?php esc_html_e( 'Latest 5 API events.', 'royal-draft-publisher' ); ?></p>
						</div>
					</div>
					<a href="<?php echo esc_url( $activity_tab_url ); ?>" class="rdp-btn rdp-btn-secondary rdp-btn-sm" data-switch-tab="activity">
						<?php esc_html_e( 'View all', 'royal-draft-publisher' ); ?> &rarr;
					</a>
				</div>
				<?php if ( empty( $recent_log ) ) : ?>
					<div class="rdp-empty rdp-empty--compact"><?php esc_html_e( 'No API activity recorded yet.', 'royal-draft-publisher' ); ?></div>
				<?php else : ?>
					<div class="rdp-table-wrap">
						<table class="rdp-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Time', 'royal-draft-publisher' ); ?></th>
									<th><?php esc_html_e( 'Action', 'royal-draft-publisher' ); ?></th>
									<th><?php esc_html_e( 'Result', 'royal-draft-publisher' ); ?></th>
									<th><?php esc_html_e( 'ID', 'royal-draft-publisher' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $recent_log as $entry ) : ?>
									<?php
									$res_val     = isset( $entry['result'] ) ? (string) $entry['result'] : '';
									$badge_class = 'rdp-badge rdp-badge--warn';
									if ( 'success' === $res_val ) {
										$badge_class = 'rdp-badge rdp-badge--success';
									} elseif ( 'invalid_key' === $res_val ) {
										$badge_class = 'rdp-badge rdp-badge--danger';
									}
									$obj_id = isset( $entry['object_id'] ) ? (int) $entry['object_id'] : 0;
									?>
									<tr>
										<td class="rdp-mono"><?php echo esc_html( isset( $entry['time'] ) ? $entry['time'] : '' ); ?></td>
										<td><?php echo esc_html( isset( $entry['action'] ) ? self::action_label( $entry['action'] ) : '' ); ?></td>
										<td><span class="<?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $res_val ); ?></span></td>
										<td class="rdp-mono"><?php echo $obj_id ? esc_html( '#' . $obj_id ) : '&mdash;'; ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</section>

			<section class="rdp-card">
				<div class="rdp-card-head">
					<div class="rdp-card-title-wrap">
						<div class="rdp-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Environment & Scope', 'royal-draft-publisher' ); ?></h2>
							<p class="rdp-card-sub"><?php esc_html_e( 'Active configuration snapshot.', 'royal-draft-publisher' ); ?></p>
						</div>
					</div>
					<a href="<?php echo esc_url( $settings_tab_url ); ?>" class="rdp-btn rdp-btn-secondary rdp-btn-sm" data-switch-tab="settings">
						<?php esc_html_e( 'Configure', 'royal-draft-publisher' ); ?> &rarr;
					</a>
				</div>
				<div class="rdp-card-body rdp-env-body">
					<ul class="rdp-env-list">
						<li>
							<span><?php esc_html_e( 'HTTPS / SSL', 'royal-draft-publisher' ); ?></span>
							<span class="rdp-badge <?php echo $stats['is_ssl'] ? 'rdp-badge--success' : 'rdp-badge--danger'; ?>">
								<?php echo $stats['is_ssl'] ? esc_html__( 'Secure', 'royal-draft-publisher' ) : esc_html__( 'Not HTTPS', 'royal-draft-publisher' ); ?>
							</span>
						</li>
						<li>
							<span><?php esc_html_e( 'Author Account', 'royal-draft-publisher' ); ?></span>
							<strong><?php echo esc_html( $stats['author_name'] ); ?></strong>
						</li>
						<li>
							<span><?php esc_html_e( 'Default Target', 'royal-draft-publisher' ); ?></span>
							<span><code><?php echo esc_html( $default_post_type ); ?></code> &middot; <code><?php echo esc_html( $default_status ); ?></code></span>
						</li>
						<li>
							<span><?php esc_html_e( 'Permissions', 'royal-draft-publisher' ); ?></span>
							<span class="rdp-summary-pills">
								<?php if ( $allow_create ) : ?>
									<span class="rdp-summary-pill rdp-summary-pill--ok"><?php esc_html_e( 'Create', 'royal-draft-publisher' ); ?></span>
								<?php endif; ?>
								<?php if ( $allow_edit ) : ?>
									<span class="rdp-summary-pill rdp-summary-pill--ok"><?php esc_html_e( 'Edit', 'royal-draft-publisher' ); ?></span>
								<?php endif; ?>
								<?php if ( $allow_edit_published ) : ?>
									<span class="rdp-summary-pill rdp-summary-pill--warn"><?php esc_html_e( 'Edit Live', 'royal-draft-publisher' ); ?></span>
								<?php endif; ?>
							</span>
						</li>
						<li>
							<span><?php esc_html_e( 'Auto-Schedule', 'royal-draft-publisher' ); ?></span>
							<?php if ( $schedule_enabled && '' !== $next_date ) : ?>
								<span class="rdp-badge rdp-badge--success"><?php echo esc_html( $next_date . ' ' . $settings['schedule_time'] ); ?></span>
							<?php else : ?>
								<span class="rdp-badge rdp-badge--muted"><?php esc_html_e( 'Off', 'royal-draft-publisher' ); ?></span>
							<?php endif; ?>
						</li>
						<li>
							<span><?php esc_html_e( 'SEO Plugin', 'royal-draft-publisher' ); ?></span>
							<strong><?php echo esc_html( self::seo_label() ); ?></strong>
						</li>
					</ul>
				</div>
			</section>
		</div>
		<?php
	}

	private static function render_activity_tab( $log, $notice, $warn_notices ) {
		$total    = count( $log );
		$success  = 0;
		$warnings = 0;
		$errors   = 0;
		foreach ( $log as $entry ) {
			$res = isset( $entry['result'] ) ? sanitize_key( (string) $entry['result'] ) : '';
			if ( 'success' === $res ) {
				++$success;
			} elseif ( 'invalid_key' === $res ) {
				++$errors;
			} else {
				++$warnings;
			}
		}
		?>
		<?php if ( '' !== $notice && '' !== self::notice_text( $notice ) ) : ?>
			<div class="rdp-inline-notice <?php echo in_array( $notice, $warn_notices, true ) ? 'rdp-inline-notice--warn' : ''; ?>">
				<?php echo esc_html( self::notice_text( $notice ) ); ?>
			</div>
		<?php endif; ?>

		<section class="rdp-card">
			<div class="rdp-card-head rdp-card-head--wrap">
				<div class="rdp-card-title-wrap">
					<div class="rdp-card-icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
						</svg>
					</div>
					<div>
						<h2><?php esc_html_e( 'API Activity Log', 'royal-draft-publisher' ); ?></h2>
						<p class="rdp-card-sub"><?php esc_html_e( 'Latest 50 recorded actions (keys and post content are never logged).', 'royal-draft-publisher' ); ?></p>
					</div>
				</div>
				<button id="rdp-clear-log-btn" type="button" class="rdp-btn rdp-btn-secondary rdp-btn-sm" <?php echo empty( $log ) ? 'hidden' : ''; ?>>
					<?php esc_html_e( 'Clear log', 'royal-draft-publisher' ); ?>
				</button>
			</div>

			<div id="rdp-activity-toolbar" class="rdp-activity-toolbar" <?php echo empty( $log ) ? 'hidden' : ''; ?>>
				<div class="rdp-filter-pills" role="group" aria-label="<?php esc_attr_e( 'Filter activity by result', 'royal-draft-publisher' ); ?>">
					<button type="button" class="rdp-filter-pill rdp-filter-pill--active" data-filter="all">
						<?php esc_html_e( 'All', 'royal-draft-publisher' ); ?>
						<span class="rdp-filter-count" id="rdp-log-count-all"><?php echo esc_html( (string) $total ); ?></span>
					</button>
					<button type="button" class="rdp-filter-pill" data-filter="success">
						<?php esc_html_e( 'Success', 'royal-draft-publisher' ); ?>
						<span class="rdp-filter-count" id="rdp-log-count-success"><?php echo esc_html( (string) $success ); ?></span>
					</button>
					<button type="button" class="rdp-filter-pill" data-filter="warning">
						<?php esc_html_e( 'Warnings', 'royal-draft-publisher' ); ?>
						<span class="rdp-filter-count" id="rdp-log-count-warning"><?php echo esc_html( (string) $warnings ); ?></span>
					</button>
					<button type="button" class="rdp-filter-pill" data-filter="invalid_key">
						<?php esc_html_e( 'Invalid Key', 'royal-draft-publisher' ); ?>
						<span class="rdp-filter-count" id="rdp-log-count-error"><?php echo esc_html( (string) $errors ); ?></span>
					</button>
				</div>
				<input id="rdp-log-search" type="search" class="rdp-mini-search rdp-log-search" placeholder="<?php esc_attr_e( 'Search action, slug, or ID...', 'royal-draft-publisher' ); ?>" aria-label="<?php esc_attr_e( 'Search activity log', 'royal-draft-publisher' ); ?>" />
			</div>

			<div id="rdp-log-empty" class="rdp-empty" <?php echo empty( $log ) ? '' : 'hidden'; ?>>
				<?php esc_html_e( 'No API activity recorded yet.', 'royal-draft-publisher' ); ?>
			</div>

			<div id="rdp-log-filter-empty" class="rdp-empty" hidden>
				<?php esc_html_e( 'No activity entries match your current filter.', 'royal-draft-publisher' ); ?>
			</div>

			<div id="rdp-log-table-wrap" class="rdp-table-wrap" <?php echo empty( $log ) ? 'hidden' : ''; ?>>
				<table class="rdp-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Time', 'royal-draft-publisher' ); ?></th>
							<th><?php esc_html_e( 'Action', 'royal-draft-publisher' ); ?></th>
							<th><?php esc_html_e( 'Result', 'royal-draft-publisher' ); ?></th>
							<th><?php esc_html_e( 'Post / Media ID', 'royal-draft-publisher' ); ?></th>
							<th><?php esc_html_e( 'Slug / File', 'royal-draft-publisher' ); ?></th>
						</tr>
					</thead>
					<tbody id="rdp-log-tbody">
					<?php foreach ( array_slice( $log, 0, 50 ) as $entry ) : ?>
						<?php
						$res_val      = isset( $entry['result'] ) ? (string) $entry['result'] : '';
						$filter_group = 'warning';
						$badge_class  = 'rdp-badge rdp-badge--warn';
						if ( 'success' === $res_val ) {
							$filter_group = 'success';
							$badge_class  = 'rdp-badge rdp-badge--success';
						} elseif ( 'invalid_key' === $res_val ) {
							$filter_group = 'invalid_key';
							$badge_class  = 'rdp-badge rdp-badge--danger';
						}
						$obj_id   = isset( $entry['object_id'] ) ? (int) $entry['object_id'] : 0;
						$slug_val = isset( $entry['slug'] ) ? (string) $entry['slug'] : '';
						$act_raw  = isset( $entry['action'] ) ? (string) $entry['action'] : '';
						$search   = strtolower( $act_raw . ' ' . $res_val . ' ' . $slug_val . ' ' . ( $obj_id ? '#' . $obj_id : '' ) );
						?>
						<tr data-result-group="<?php echo esc_attr( $filter_group ); ?>" data-search="<?php echo esc_attr( $search ); ?>">
							<td class="rdp-mono"><?php echo esc_html( isset( $entry['time'] ) ? $entry['time'] : '' ); ?></td>
							<td><?php echo esc_html( $act_raw ); ?></td>
							<td><span class="<?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $res_val ); ?></span></td>
							<td class="rdp-mono"><?php echo $obj_id ? esc_html( '#' . $obj_id ) : '&mdash;'; ?></td>
							<td class="rdp-mono"><?php echo '' !== $slug_val ? esc_html( $slug_val ) : '&mdash;'; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
		<?php
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::settings();
		$notice   = isset( $_GET['rdp_notice'] ) ? sanitize_key( wp_unslash( $_GET['rdp_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice code.
		$once_key = '';
		$once_id  = 'rdp_once_key_' . get_current_user_id();
		$stored_once = get_transient( $once_id );
		if ( is_string( $stored_once ) && '' !== $stored_once ) {
			$once_key = $stored_once;
			delete_transient( $once_id );
		}

		$post_types          = self::available_post_types();
		$allowed_post_types  = self::active_allowed_post_types( $settings );
		$default_post_type   = self::default_post_type( $settings );
		$unavailable_types   = self::unavailable_saved_post_types( $settings );
		$post_type_kpi_label = self::post_types_kpi_label( $allowed_post_types, $default_post_type );
		$cat_support_count   = 0;
		$tag_support_count   = 0;
		foreach ( $allowed_post_types as $pt_slug ) {
			if ( self::post_type_supports_taxonomy( $pt_slug, 'category' ) ) {
				++$cat_support_count;
			}
			if ( self::post_type_supports_taxonomy( $pt_slug, 'post_tag' ) ) {
				++$tag_support_count;
			}
		}
		$selected_count = count( $allowed_post_types );
		$authors        = array_values(
			array_filter(
				get_users(
					array(
						'orderby' => 'display_name',
						'order'   => 'ASC',
					)
				),
				function ( $user ) use ( $post_types ) {
					if ( ! user_can( $user, 'upload_files' ) ) {
						return false;
					}
					if ( user_can( $user, 'edit_posts' ) ) {
						return true;
					}
					foreach ( array_keys( $post_types ) as $pt_slug ) {
						$caps = self::post_type_caps( $pt_slug );
						if ( user_can( $user, $caps['edit'] ) ) {
							return true;
						}
					}
					return false;
				}
			)
		);
		$log                  = self::log_entries();
		$has_key              = ! empty( $settings['key_hash'] );
		$is_active            = ! empty( $settings['enabled'] ) && $has_key;
		$api_base             = rest_url( RDP_NAMESPACE );
		$allowed_statuses     = self::active_allowed_statuses( $settings );
		$default_status       = self::default_post_status( $settings );
		$post_mode            = self::derive_post_mode( $allowed_statuses );
		$allow_create         = ! empty( $settings['allow_create'] );
		$allow_edit           = ! empty( $settings['allow_edit'] );
		$allow_edit_published = $allow_edit && ! empty( $settings['allow_edit_published'] );
		$rate_limit           = self::rate_limit_status( $settings );
		$schedule_enabled     = ! empty( $settings['schedule_enabled'] );
		$next_date            = '' !== (string) $settings['schedule_next_date'] ? (string) $settings['schedule_next_date'] : (string) $settings['schedule_start_date'];
		$tax_target_types     = ! empty( $allowed_post_types ) ? $allowed_post_types : array( $default_post_type );
		$custom_taxonomies    = self::available_custom_taxonomies( $tax_target_types );
		$active_taxonomies    = self::active_allowed_taxonomies( $settings, $tax_target_types );
		$saved_read_meta      = self::parse_meta_keys_input( isset( $settings['allowed_read_meta_keys'] ) ? $settings['allowed_read_meta_keys'] : array() );
		$saved_write_meta     = self::parse_meta_keys_input( isset( $settings['allowed_write_meta_keys'] ) ? $settings['allowed_write_meta_keys'] : array() );
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only tab selection.
		if ( ! in_array( $active_tab, array( 'dashboard', 'settings', 'activity', 'about' ), true ) ) {
			$active_tab = 'dashboard';
		}
		$dashboard_tab_url = admin_url( 'options-general.php?page=royal-draft-publisher' );
		$settings_tab_url  = admin_url( 'options-general.php?page=royal-draft-publisher&tab=settings' );
		$activity_tab_url  = admin_url( 'options-general.php?page=royal-draft-publisher&tab=activity' );
		$about_tab_url     = admin_url( 'options-general.php?page=royal-draft-publisher&tab=about' );
		$warn_notices      = array( 'badposttype', 'badstatus', 'nopermission', 'noauthor', 'nopublishcap', 'badschedule', 'nokey' );
		?>
		<div class="wrap rdp-wrap">
			<div class="rdp-hero">
				<div class="rdp-hero-left">
					<div class="rdp-hero-logo" aria-hidden="true">
						<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
							<path d="M9 12l2 2 4-4"/>
						</svg>
					</div>
					<div>
						<div class="rdp-hero-title-row">
							<h1><?php esc_html_e( 'Royal Draft Publisher', 'royal-draft-publisher' ); ?></h1>
							<span class="rdp-ver-pill">v<?php echo esc_html( RDP_VERSION ); ?></span>
							<span id="rdp-hero-status-pill" class="rdp-status-pill <?php echo $is_active ? 'rdp-status-pill--active' : 'rdp-status-pill--inactive'; ?>">
								<?php echo $is_active ? esc_html__( 'API Active', 'royal-draft-publisher' ) : esc_html__( 'API Inactive', 'royal-draft-publisher' ); ?>
							</span>
						</div>
						<p class="rdp-hero-sub">
							<?php esc_html_e( 'Private REST API for creating and editing posts (draft, scheduled, or publish when enabled) and uploading images. Never deletes.', 'royal-draft-publisher' ); ?>
						</p>
					</div>
				</div>
				<div class="rdp-hero-stats">
					<div class="rdp-kpi">
						<div class="rdp-kpi-label"><?php esc_html_e( 'Post Types', 'royal-draft-publisher' ); ?></div>
						<div id="rdp-kpi-post-type" class="rdp-kpi-val"><?php echo esc_html( $post_type_kpi_label ); ?></div>
					</div>
					<div class="rdp-kpi">
						<div class="rdp-kpi-label"><?php esc_html_e( 'Security Mode', 'royal-draft-publisher' ); ?></div>
						<div id="rdp-kpi-mode" class="rdp-kpi-val"><?php echo esc_html( self::mode_label( $post_mode, $allowed_statuses ) ); ?></div>
					</div>
					<div class="rdp-kpi">
						<div class="rdp-kpi-label"><?php esc_html_e( 'SEO Plugin', 'royal-draft-publisher' ); ?></div>
						<div class="rdp-kpi-val"><?php echo esc_html( self::seo_label() ); ?></div>
					</div>
					<div class="rdp-kpi">
						<div class="rdp-kpi-label"><?php esc_html_e( 'Max Image', 'royal-draft-publisher' ); ?></div>
						<div id="rdp-kpi-max-mb" class="rdp-kpi-val"><?php echo esc_html( (int) $settings['max_image_mb'] . ' MB' ); ?></div>
					</div>
				</div>
			</div>

			<nav class="rdp-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Royal Draft Publisher sections', 'royal-draft-publisher' ); ?>">
				<a href="<?php echo esc_url( $dashboard_tab_url ); ?>" class="rdp-tab <?php echo 'dashboard' === $active_tab ? 'rdp-tab--active' : ''; ?>" role="tab" data-tab="dashboard" aria-controls="rdp-panel-dashboard" aria-selected="<?php echo 'dashboard' === $active_tab ? 'true' : 'false'; ?>" <?php echo 'dashboard' === $active_tab ? 'aria-current="page"' : ''; ?>>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>
					</svg>
					<span><?php esc_html_e( 'Dashboard', 'royal-draft-publisher' ); ?></span>
				</a>
				<a href="<?php echo esc_url( $settings_tab_url ); ?>" class="rdp-tab <?php echo 'settings' === $active_tab ? 'rdp-tab--active' : ''; ?>" role="tab" data-tab="settings" aria-controls="rdp-panel-settings" aria-selected="<?php echo 'settings' === $active_tab ? 'true' : 'false'; ?>" <?php echo 'settings' === $active_tab ? 'aria-current="page"' : ''; ?>>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
					</svg>
					<span><?php esc_html_e( 'Settings', 'royal-draft-publisher' ); ?></span>
				</a>
				<a href="<?php echo esc_url( $activity_tab_url ); ?>" class="rdp-tab <?php echo 'activity' === $active_tab ? 'rdp-tab--active' : ''; ?>" role="tab" data-tab="activity" aria-controls="rdp-panel-activity" aria-selected="<?php echo 'activity' === $active_tab ? 'true' : 'false'; ?>" <?php echo 'activity' === $active_tab ? 'aria-current="page"' : ''; ?>>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
					</svg>
					<span><?php esc_html_e( 'Activity', 'royal-draft-publisher' ); ?></span>
					<?php if ( ! empty( $log ) ) : ?>
						<span id="rdp-tab-activity-count" class="rdp-tab-badge"><?php echo esc_html( (string) count( $log ) ); ?></span>
					<?php endif; ?>
				</a>
				<a href="<?php echo esc_url( $about_tab_url ); ?>" class="rdp-tab <?php echo 'about' === $active_tab ? 'rdp-tab--active' : ''; ?>" role="tab" data-tab="about" aria-controls="rdp-panel-about" aria-selected="<?php echo 'about' === $active_tab ? 'true' : 'false'; ?>" <?php echo 'about' === $active_tab ? 'aria-current="page"' : ''; ?>>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
					</svg>
					<span><?php esc_html_e( 'About', 'royal-draft-publisher' ); ?></span>
				</a>
			</nav>

			<div id="rdp-panel-dashboard" class="rdp-tab-panel" role="tabpanel" data-tab-panel="dashboard" <?php echo 'dashboard' === $active_tab ? '' : 'hidden'; ?>>
				<?php
				self::render_dashboard_tab(
					$settings,
					$log,
					$rate_limit,
					$allowed_post_types,
					$default_post_type,
					$allowed_statuses,
					$default_status,
					$allow_create,
					$allow_edit,
					$allow_edit_published,
					$has_key,
					$is_active,
					$schedule_enabled,
					$next_date,
					$settings_tab_url,
					$activity_tab_url
				);
				?>
			</div>

			<div id="rdp-panel-activity" class="rdp-tab-panel" role="tabpanel" data-tab-panel="activity" <?php echo 'activity' === $active_tab ? '' : 'hidden'; ?>>
				<?php self::render_activity_tab( $log, 'cleared' === $notice ? $notice : '', $warn_notices ); ?>
			</div>

			<div id="rdp-panel-about" class="rdp-tab-panel" role="tabpanel" data-tab-panel="about" <?php echo 'about' === $active_tab ? '' : 'hidden'; ?>>
				<div class="rdp-about-wrap">
					<?php
					$hub_client_file = RDP_PATH . 'includes/royal-hub/class-royal-hub-client.php';
					$hub_about_file  = RDP_PATH . 'includes/royal-hub/class-royal-hub-about.php';
					if ( file_exists( $hub_client_file ) && file_exists( $hub_about_file ) ) {
						require_once $hub_client_file;
						require_once $hub_about_file;
						if ( class_exists( 'Royal_Hub_About' ) ) {
							Royal_Hub_About::render(
								array(
									'slug'       => 'royal-draft-publisher',
									'name'       => __( 'Royal Draft Publisher', 'royal-draft-publisher' ),
									'version'    => RDP_VERSION,
									'logo_url'   => RDP_URL . 'includes/royal-hub/royal-logo.png',
									'plugin_url' => 'https://www.royaltechbd.com/plugins/',
									'license'    => 'free',
								)
							);
						}
					} else {
						?>
						<div class="rdp-inline-notice rdp-inline-notice--warn">
							<?php esc_html_e( 'About content files are missing.', 'royal-draft-publisher' ); ?>
						</div>
						<?php
					}
					?>
				</div>
			</div>

			<div id="rdp-panel-settings" class="rdp-tab-panel" role="tabpanel" data-tab-panel="settings" <?php echo 'settings' === $active_tab ? '' : 'hidden'; ?>>
			<?php if ( '' !== $notice && 'cleared' !== $notice && '' !== self::notice_text( $notice ) ) : ?>
				<div class="rdp-inline-notice <?php echo in_array( $notice, $warn_notices, true ) ? 'rdp-inline-notice--warn' : ''; ?>">
					<?php echo esc_html( self::notice_text( $notice ) ); ?>
				</div>
			<?php endif; ?>

			<?php if ( '' !== $once_key ) : ?>
				<div class="rdp-inline-notice">
					<strong><?php esc_html_e( 'Your API Key (shown once):', 'royal-draft-publisher' ); ?></strong>
					<div class="rdp-copy-row" style="margin-top:8px;">
						<input type="text" readonly class="rdp-copy-input" value="<?php echo esc_attr( $once_key ); ?>" onclick="this.select();" />
					</div>
				</div>
			<?php endif; ?>

			<div class="rdp-grid">
				<!-- Settings Card -->
				<section class="rdp-card">
					<div class="rdp-card-head">
						<div class="rdp-card-title-wrap">
							<div class="rdp-card-icon" aria-hidden="true">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
								</svg>
							</div>
							<div>
								<h2><?php esc_html_e( 'API Configuration', 'royal-draft-publisher' ); ?></h2>
								<p class="rdp-card-sub"><?php esc_html_e( 'Control API status, draft author, and upload limits.', 'royal-draft-publisher' ); ?></p>
							</div>
						</div>
					</div>
					<div class="rdp-card-body">
						<form id="rdp-settings-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="rdp_save_settings" />
							<?php wp_nonce_field( 'rdp_save_settings' ); ?>

							<div class="rdp-field">
								<div class="rdp-toggle-row">
									<div class="rdp-toggle-text">
										<strong><?php esc_html_e( 'Enable API access', 'royal-draft-publisher' ); ?></strong>
										<span><?php esc_html_e( 'Turn off anytime to pause external draft requests without deleting your key.', 'royal-draft-publisher' ); ?></span>
									</div>
									<label class="rdp-switch" for="rdp-enabled">
										<input id="rdp-enabled" type="checkbox" name="enabled" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> />
										<span class="rdp-switch-slider"></span>
									</label>
								</div>
							</div>

							<div class="rdp-field">
								<label class="rdp-field-label" for="rdp-author"><?php esc_html_e( 'Post author', 'royal-draft-publisher' ); ?></label>
								<select id="rdp-author" class="rdp-select" name="author_id">
									<?php foreach ( $authors as $author ) : ?>
										<?php
										$is_admin_user = user_can( $author, 'manage_options' );
										$edit_types    = array();
										$publish_types = array();
										foreach ( array_keys( $post_types ) as $pt_slug ) {
											$caps = self::post_type_caps( $pt_slug );
											if ( user_can( $author, $caps['edit'] ) ) {
												$edit_types[] = $pt_slug;
											}
											if ( user_can( $author, $caps['publish'] ) ) {
												$publish_types[] = $pt_slug;
											}
										}
										$can_publish = in_array( $default_post_type, $publish_types, true );
										?>
										<option value="<?php echo esc_attr( $author->ID ); ?>" data-is-admin="<?php echo $is_admin_user ? '1' : '0'; ?>" data-can-publish="<?php echo $can_publish ? '1' : '0'; ?>" data-edit-types="<?php echo esc_attr( implode( ',', $edit_types ) ); ?>" data-publish-types="<?php echo esc_attr( implode( ',', $publish_types ) ); ?>" <?php selected( (int) $settings['author_id'], $author->ID ); ?>>
											<?php echo esc_html( $author->display_name . ' (' . $author->user_login . ')' ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="rdp-field-desc"><?php esc_html_e( 'Use a dedicated Editor user (e.g. royal-draft), not your main Administrator account.', 'royal-draft-publisher' ); ?></p>
								<div id="rdp-author-admin-warn" class="rdp-admin-warn" hidden>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'This account has Administrator privileges. Creating and selecting a dedicated Editor user is recommended.', 'royal-draft-publisher' ); ?></span>
								</div>
								<div id="rdp-author-edit-warn" class="rdp-admin-warn" hidden>
									<span>&#9888;</span>
									<span id="rdp-author-edit-warn-text"><?php esc_html_e( 'This user lacks permission to edit/create items for one or more selected post types.', 'royal-draft-publisher' ); ?></span>
								</div>
								<div id="rdp-author-publish-warn" class="rdp-admin-warn" hidden>
									<span>&#9888;</span>
									<span id="rdp-author-publish-warn-text"><?php esc_html_e( 'This user lacks permission to publish/schedule items for one or more selected post types.', 'royal-draft-publisher' ); ?></span>
								</div>
							</div>

							<div class="rdp-field">
								<div class="rdp-field-head">
									<div class="rdp-field-head-left">
										<label class="rdp-field-label rdp-field-label--flush"><?php esc_html_e( 'Allowed post types', 'royal-draft-publisher' ); ?></label>
										<span id="rdp-pt-count" class="rdp-count-pill">
											<?php
											printf(
												/* translators: %d: number of selected post types. */
												esc_html__( '%d selected', 'royal-draft-publisher' ),
												(int) $selected_count
											);
											?>
										</span>
									</div>
									<div class="rdp-field-head-actions">
										<?php if ( count( $post_types ) > 3 ) : ?>
											<input id="rdp-pt-search" type="search" class="rdp-mini-search" placeholder="<?php esc_attr_e( 'Filter post types...', 'royal-draft-publisher' ); ?>" aria-label="<?php esc_attr_e( 'Filter post types', 'royal-draft-publisher' ); ?>" />
										<?php endif; ?>
										<button id="rdp-pt-select-all" type="button" class="rdp-link-btn"><?php esc_html_e( 'Select all', 'royal-draft-publisher' ); ?></button>
										<button id="rdp-pt-only-post" type="button" class="rdp-link-btn"><?php esc_html_e( 'Only post', 'royal-draft-publisher' ); ?></button>
									</div>
								</div>
								<div id="rdp-post-type-box" class="rdp-taxonomy-box rdp-taxonomy-box--scroll">
									<div class="rdp-taxonomy-list rdp-taxonomy-list--grid">
										<?php foreach ( $post_types as $pt_slug => $pt_obj ) : ?>
											<?php
											$pt_label    = self::post_type_label( $pt_slug );
											$is_custom   = self::is_custom_post_type( $pt_obj );
											$pt_cats     = self::post_type_supports_taxonomy( $pt_slug, 'category' );
											$pt_tags     = self::post_type_supports_taxonomy( $pt_slug, 'post_tag' );
											$pt_checked  = in_array( $pt_slug, $allowed_post_types, true );
											$pt_input_id = 'rdp-pt-' . sanitize_html_class( $pt_slug );
											$search_key  = strtolower( $pt_label . ' ' . $pt_slug );
											?>
											<label class="rdp-taxonomy-item" for="<?php echo esc_attr( $pt_input_id ); ?>" data-search="<?php echo esc_attr( $search_key ); ?>">
												<input id="<?php echo esc_attr( $pt_input_id ); ?>" type="checkbox" name="allowed_post_types[]" value="<?php echo esc_attr( $pt_slug ); ?>" <?php checked( $pt_checked ); ?> />
												<span class="rdp-taxonomy-meta">
													<span class="rdp-taxonomy-name">
														<?php echo esc_html( $pt_label ); ?>
														<?php if ( $is_custom ) : ?>
															<span class="rdp-type-badge"><?php esc_html_e( 'Custom', 'royal-draft-publisher' ); ?></span>
														<?php endif; ?>
													</span>
													<span class="rdp-taxonomy-sub">
														<code><?php echo esc_html( $pt_slug ); ?></code>
														<?php if ( $pt_cats ) : ?>
															&middot; <?php esc_html_e( 'Categories', 'royal-draft-publisher' ); ?>
														<?php endif; ?>
														<?php if ( $pt_tags ) : ?>
															&middot; <?php esc_html_e( 'Tags', 'royal-draft-publisher' ); ?>
														<?php endif; ?>
													</span>
												</span>
											</label>
										<?php endforeach; ?>
									</div>
									<p id="rdp-pt-filter-empty" class="rdp-taxonomy-empty" hidden><?php esc_html_e( 'No post types match your filter.', 'royal-draft-publisher' ); ?></p>
								</div>
								<p class="rdp-field-desc"><?php esc_html_e( 'Check one or more post types (including Custom Post Types) that the API key may create, check, read, and update.', 'royal-draft-publisher' ); ?></p>
								<div id="rdp-post-type-missing-warn" class="rdp-admin-warn" <?php echo empty( $unavailable_types ) ? 'hidden' : ''; ?>>
									<span>&#9888;</span>
									<span>
										<?php
										printf(
											/* translators: %s: comma-separated post type slugs. */
											esc_html__( 'Previously selected post type(s) no longer registered: %s. Review your selection and save settings.', 'royal-draft-publisher' ),
											esc_html( implode( ', ', $unavailable_types ) )
										);
										?>
									</span>
								</div>
							</div>

							<div class="rdp-field">
								<label class="rdp-field-label"><?php esc_html_e( 'Allowed post statuses', 'royal-draft-publisher' ); ?></label>
								<div id="rdp-status-box" class="rdp-taxonomy-box">
									<div class="rdp-taxonomy-list rdp-taxonomy-list--statuses">
										<label class="rdp-taxonomy-item" for="rdp-status-draft">
											<input id="rdp-status-draft" type="checkbox" name="allowed_statuses[]" value="draft" <?php checked( in_array( 'draft', $allowed_statuses, true ) ); ?> />
											<span class="rdp-taxonomy-meta">
												<span class="rdp-taxonomy-name"><?php esc_html_e( 'Draft', 'royal-draft-publisher' ); ?></span>
												<span class="rdp-taxonomy-sub"><code>draft</code> &middot; <?php esc_html_e( 'Manual review', 'royal-draft-publisher' ); ?></span>
											</span>
										</label>
										<label class="rdp-taxonomy-item" for="rdp-status-future">
											<input id="rdp-status-future" type="checkbox" name="allowed_statuses[]" value="future" <?php checked( in_array( 'future', $allowed_statuses, true ) ); ?> />
											<span class="rdp-taxonomy-meta">
												<span class="rdp-taxonomy-name"><?php esc_html_e( 'Schedule', 'royal-draft-publisher' ); ?></span>
												<span class="rdp-taxonomy-sub"><code>future</code> &middot; <?php esc_html_e( 'Future date', 'royal-draft-publisher' ); ?></span>
											</span>
										</label>
										<label class="rdp-taxonomy-item" for="rdp-status-publish">
											<input id="rdp-status-publish" type="checkbox" name="allowed_statuses[]" value="publish" <?php checked( in_array( 'publish', $allowed_statuses, true ) ); ?> />
											<span class="rdp-taxonomy-meta">
												<span class="rdp-taxonomy-name">
													<?php esc_html_e( 'Publish', 'royal-draft-publisher' ); ?>
													<span class="rdp-type-badge rdp-type-badge--warn"><?php esc_html_e( 'Live', 'royal-draft-publisher' ); ?></span>
												</span>
												<span class="rdp-taxonomy-sub"><code>publish</code> &middot; <?php esc_html_e( 'Opt-in live', 'royal-draft-publisher' ); ?></span>
											</span>
										</label>
									</div>
								</div>
								<p class="rdp-field-desc"><?php esc_html_e( 'Check one or more statuses the API is allowed to create or set. Private, pending, and trash/delete statuses are always blocked.', 'royal-draft-publisher' ); ?></p>
								<div id="rdp-publish-warn" class="rdp-admin-warn" <?php echo in_array( 'publish', $allowed_statuses, true ) ? '' : 'hidden'; ?>>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'Immediate publishing is enabled. Authorized API requests can publish live content without manual review. Keep your API key strictly protected.', 'royal-draft-publisher' ); ?></span>
								</div>
							</div>

							<div class="rdp-field rdp-field-row">
								<div>
									<label class="rdp-field-label" for="rdp-post-type"><?php esc_html_e( 'Default post type', 'royal-draft-publisher' ); ?></label>
									<select id="rdp-post-type" class="rdp-select" name="post_type">
										<?php foreach ( $allowed_post_types as $pt_slug ) : ?>
											<option value="<?php echo esc_attr( $pt_slug ); ?>" <?php selected( $default_post_type, $pt_slug ); ?>>
												<?php echo esc_html( self::post_type_label( $pt_slug ) . ' (' . $pt_slug . ')' ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<p class="rdp-field-desc"><?php esc_html_e( 'Used when "post_type" is omitted in API requests.', 'royal-draft-publisher' ); ?></p>
								</div>
								<div>
									<label class="rdp-field-label" for="rdp-default-status"><?php esc_html_e( 'Default post status', 'royal-draft-publisher' ); ?></label>
									<select id="rdp-default-status" class="rdp-select" name="default_status">
										<?php foreach ( $allowed_statuses as $st_slug ) : ?>
											<option value="<?php echo esc_attr( $st_slug ); ?>" <?php selected( $default_status, $st_slug ); ?>>
												<?php echo esc_html( self::status_label( $st_slug ) . ' (' . $st_slug . ')' ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<p class="rdp-field-desc"><?php esc_html_e( 'Used when "status" is omitted in POST /posts.', 'royal-draft-publisher' ); ?></p>
								</div>
							</div>

							<div class="rdp-field">
								<label class="rdp-field-label"><?php esc_html_e( 'API permissions (Create & Edit)', 'royal-draft-publisher' ); ?></label>
								<div id="rdp-permissions-box" class="rdp-taxonomy-box">
									<div class="rdp-taxonomy-list">
										<label class="rdp-taxonomy-item" for="rdp-allow-create">
											<input id="rdp-allow-create" type="checkbox" name="allow_create" value="1" <?php checked( $allow_create ); ?> />
											<span class="rdp-taxonomy-meta">
												<span class="rdp-taxonomy-name"><?php esc_html_e( 'Allow creating new items', 'royal-draft-publisher' ); ?></span>
												<span class="rdp-taxonomy-sub"><code>POST /posts</code> &middot; <?php esc_html_e( 'Create new items in any allowed status', 'royal-draft-publisher' ); ?></span>
											</span>
										</label>
										<label class="rdp-taxonomy-item" for="rdp-allow-edit">
											<input id="rdp-allow-edit" type="checkbox" name="allow_edit" value="1" <?php checked( $allow_edit ); ?> />
											<span class="rdp-taxonomy-meta">
												<span class="rdp-taxonomy-name"><?php esc_html_e( 'Allow editing existing items', 'royal-draft-publisher' ); ?></span>
												<span class="rdp-taxonomy-sub"><code>POST /posts/{id}</code> &middot; <?php esc_html_e( 'Update existing items matching allowed statuses', 'royal-draft-publisher' ); ?></span>
											</span>
										</label>
										<label id="rdp-allow-edit-pub-label" class="rdp-taxonomy-item rdp-taxonomy-item--nested <?php echo $allow_edit ? '' : 'rdp-is-disabled'; ?>" for="rdp-allow-edit-published">
											<input id="rdp-allow-edit-published" type="checkbox" name="allow_edit_published" value="1" <?php checked( $allow_edit_published ); ?> <?php disabled( ! $allow_edit ); ?> />
											<span class="rdp-taxonomy-meta">
												<span class="rdp-taxonomy-name">
													<?php esc_html_e( 'Allow editing already-published items', 'royal-draft-publisher' ); ?>
													<span class="rdp-type-badge rdp-type-badge--warn"><?php esc_html_e( 'Live', 'royal-draft-publisher' ); ?></span>
												</span>
												<span class="rdp-taxonomy-sub"><?php esc_html_e( 'When enabled, POST /posts/{id} can update live published items of enabled post types (delete/trash remains blocked)', 'royal-draft-publisher' ); ?></span>
											</span>
										</label>
									</div>
								</div>
								<div id="rdp-edit-published-warn" class="rdp-admin-warn" <?php echo $allow_edit_published ? '' : 'hidden'; ?>>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'Editing already-published items is enabled. Authorized API requests can modify live content on this site.', 'royal-draft-publisher' ); ?></span>
								</div>
							</div>

							<div class="rdp-field">
								<div class="rdp-schedule-box">
									<div class="rdp-toggle-row rdp-toggle-row--flush">
										<div class="rdp-toggle-text">
											<strong><?php esc_html_e( 'Schedule date in drafts / posts', 'royal-draft-publisher' ); ?></strong>
											<span><?php esc_html_e( 'Automatically assign a schedule date and time to each new post. A date sent with the API request always wins.', 'royal-draft-publisher' ); ?></span>
										</div>
										<label class="rdp-switch" for="rdp-schedule-enabled">
											<input id="rdp-schedule-enabled" type="checkbox" name="schedule_enabled" value="1" <?php checked( $schedule_enabled ); ?> />
											<span class="rdp-switch-slider"></span>
										</label>
									</div>

									<div id="rdp-schedule-fields" class="rdp-schedule-fields" <?php echo $schedule_enabled ? '' : 'hidden'; ?>>
										<div class="rdp-field">
											<label class="rdp-field-label" for="rdp-schedule-start"><?php esc_html_e( 'First schedule date & time', 'royal-draft-publisher' ); ?></label>
											<div class="rdp-datetime-row">
												<input id="rdp-schedule-start" class="rdp-input" type="date" name="schedule_start_date" value="<?php echo esc_attr( $settings['schedule_start_date'] ); ?>" />
												<input id="rdp-schedule-time" class="rdp-input" type="time" name="schedule_time" value="<?php echo esc_attr( $settings['schedule_time'] ); ?>" />
											</div>
											<p class="rdp-field-desc">
												<?php
												printf(
													/* translators: %s: site timezone string. */
													esc_html__( 'Date and time in site timezone (%s) for the first post. Later posts move forward by the interval below.', 'royal-draft-publisher' ),
													esc_html( wp_timezone_string() )
												);
												?>
											</p>
										</div>

										<div class="rdp-field">
											<label class="rdp-field-label" for="rdp-schedule-interval"><?php esc_html_e( 'Days between posts', 'royal-draft-publisher' ); ?></label>
											<div class="rdp-input-group">
												<input id="rdp-schedule-interval" type="number" name="schedule_interval_days" min="1" max="30" step="1" value="<?php echo esc_attr( (int) $settings['schedule_interval_days'] ); ?>" />
												<span class="rdp-input-suffix"><?php esc_html_e( 'days', 'royal-draft-publisher' ); ?></span>
											</div>
											<div id="rdp-schedule-next-preview" class="rdp-next-slot">
												<?php if ( '' !== $next_date ) : ?>
													<span><?php echo esc_html( sprintf( __( 'Next post will get: %s', 'royal-draft-publisher' ), $next_date . ' ' . $settings['schedule_time'] ) ); ?></span>
												<?php else : ?>
													<span><?php esc_html_e( 'Set a first schedule date to preview the next slot.', 'royal-draft-publisher' ); ?></span>
												<?php endif; ?>
											</div>
											<div id="rdp-schedule-past-warn" class="rdp-admin-warn" hidden>
												<span>&#9888;</span>
												<span><?php esc_html_e( 'The selected date and time is in the past. Scheduled posts require a date at least 2 minutes in the future.', 'royal-draft-publisher' ); ?></span>
											</div>
											<label id="rdp-schedule-reset-wrap" class="rdp-checkbox-inline" <?php echo ( '' !== $next_date && '' !== (string) $settings['schedule_start_date'] && $next_date !== (string) $settings['schedule_start_date'] ) ? '' : 'hidden'; ?>>
												<input id="rdp-schedule-reset" type="checkbox" name="schedule_reset_next" value="1" />
												<span><?php esc_html_e( 'Reset next post date back to First schedule date on save', 'royal-draft-publisher' ); ?></span>
											</label>
										</div>
									</div>
								</div>
							</div>

							<div class="rdp-field">
								<label class="rdp-field-label"><?php esc_html_e( 'Allowed custom taxonomies', 'royal-draft-publisher' ); ?></label>
								<div id="rdp-taxonomy-box" class="rdp-taxonomy-box rdp-taxonomy-box--scroll">
									<?php if ( empty( $custom_taxonomies ) ) : ?>
										<p class="rdp-taxonomy-empty"><?php esc_html_e( 'No additional taxonomies are registered for the selected post type(s) on this site.', 'royal-draft-publisher' ); ?></p>
									<?php else : ?>
										<div class="rdp-taxonomy-list rdp-taxonomy-list--grid">
											<?php foreach ( $custom_taxonomies as $tax_slug => $tax_obj ) : ?>
												<?php
												$tax_label  = self::taxonomy_label( $tax_slug, $tax_obj );
												$term_count = wp_count_terms( array( 'taxonomy' => $tax_slug, 'hide_empty' => false ) );
												$term_count = is_wp_error( $term_count ) ? 0 : (int) $term_count;
												$is_checked = in_array( $tax_slug, $active_taxonomies, true );
												$input_id   = 'rdp-tax-' . sanitize_html_class( $tax_slug );
												$tax_types  = array();
												foreach ( $tax_target_types as $pt_slug ) {
													if ( self::post_type_supports_taxonomy( $pt_slug, $tax_slug ) ) {
														$tax_types[] = $pt_slug;
													}
												}
												?>
												<label class="rdp-taxonomy-item" for="<?php echo esc_attr( $input_id ); ?>">
													<input id="<?php echo esc_attr( $input_id ); ?>" type="checkbox" name="allowed_taxonomies[]" value="<?php echo esc_attr( $tax_slug ); ?>" <?php checked( $is_checked ); ?> />
													<span class="rdp-taxonomy-meta">
														<span class="rdp-taxonomy-name"><?php echo esc_html( $tax_label ); ?></span>
														<span class="rdp-taxonomy-sub">
															<code><?php echo esc_html( $tax_slug ); ?></code>
															&middot;
															<code><?php echo esc_html( $tax_slug . '_slugs' ); ?></code>
															&middot;
															<?php
															printf(
																/* translators: %d: number of terms in this taxonomy. */
																esc_html( _n( '%d term', '%d terms', $term_count, 'royal-draft-publisher' ) ),
																(int) $term_count
															);
															?>
															<?php if ( $selected_count > 1 && ! empty( $tax_types ) ) : ?>
																&middot;
																<?php echo esc_html( implode( ', ', $tax_types ) ); ?>
															<?php endif; ?>
														</span>
													</span>
												</label>
											<?php endforeach; ?>
										</div>
									<?php endif; ?>
								</div>
								<p id="rdp-taxonomy-desc" class="rdp-field-desc">
									<?php
									if ( 0 === $cat_support_count && 0 === $tag_support_count ) {
										esc_html_e( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories and tags are not registered for the selected post type(s), so they are optional.', 'royal-draft-publisher' );
									} elseif ( 0 === $cat_support_count && $tag_support_count === $selected_count ) {
										esc_html_e( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories are not registered for the selected post type(s), so category_slugs is optional.', 'royal-draft-publisher' );
									} elseif ( 0 === $tag_support_count && $cat_support_count === $selected_count ) {
										esc_html_e( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in tags are not registered for the selected post type(s), so tags is optional.', 'royal-draft-publisher' );
									} elseif ( $cat_support_count === $selected_count && $tag_support_count === $selected_count ) {
										esc_html_e( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Categories and tags remain separately managed.', 'royal-draft-publisher' );
									} else {
										esc_html_e( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories and tags are required/allowed per post type support.', 'royal-draft-publisher' );
									}
									?>
								</p>
							</div>

							<div class="rdp-field">
								<label class="rdp-field-label"><?php esc_html_e( 'Allowed custom meta keys (Optional)', 'royal-draft-publisher' ); ?></label>
								<div class="rdp-field-row">
									<div>
										<label class="rdp-sub-label" for="rdp-read-meta-keys"><?php esc_html_e( 'Readable meta keys', 'royal-draft-publisher' ); ?></label>
										<textarea id="rdp-read-meta-keys" class="rdp-textarea" name="allowed_read_meta_keys" rows="4" placeholder="<?php esc_attr_e( "One meta key per line\ne.g. custom_image_url\nexternal_id", 'royal-draft-publisher' ); ?>"><?php echo esc_textarea( implode( "\n", $saved_read_meta ) ); ?></textarea>
										<p class="rdp-field-desc"><?php esc_html_e( 'Returned under "meta" on GET /items, GET /posts/{id}, and write responses.', 'royal-draft-publisher' ); ?></p>
									</div>
									<div>
										<label class="rdp-sub-label" for="rdp-write-meta-keys"><?php esc_html_e( 'Writable meta keys', 'royal-draft-publisher' ); ?></label>
										<textarea id="rdp-write-meta-keys" class="rdp-textarea" name="allowed_write_meta_keys" rows="4" placeholder="<?php esc_attr_e( "One meta key per line\ne.g. needs_review\ncustom_note", 'royal-draft-publisher' ); ?>"><?php echo esc_textarea( implode( "\n", $saved_write_meta ) ); ?></textarea>
										<p class="rdp-field-desc"><?php esc_html_e( 'Accepted in "meta_fields" on POST /posts/{id}. Writable keys are also readable.', 'royal-draft-publisher' ); ?></p>
									</div>
								</div>
								<p class="rdp-field-desc">
									<?php esc_html_e( 'Leave blank to block all custom meta access (default). One key per line or comma-separated. Core WordPress, plugin internal, and SEO keys are always blocked. Never whitelist credentials, license data, or raw HTML/shortcode fields. Developers may also use the rdp_allowed_read_meta_keys, rdp_allowed_write_meta_keys, and rdp_blocked_meta_keys filters.', 'royal-draft-publisher' ); ?>
								</p>
								<div id="rdp-write-meta-warn" class="rdp-admin-warn" <?php echo empty( $saved_write_meta ) ? 'hidden' : ''; ?>>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'Custom meta writing is enabled. Non-whitelisted keys are always rejected with HTTP 422 before saving.', 'royal-draft-publisher' ); ?></span>
								</div>
							</div>

							<div class="rdp-field">
								<div class="rdp-field-row">
									<div>
										<label class="rdp-field-label" for="rdp-max-image"><?php esc_html_e( 'Maximum image size', 'royal-draft-publisher' ); ?></label>
										<div class="rdp-input-group">
											<input id="rdp-max-image" type="number" name="max_image_mb" min="1" max="20" step="1" value="<?php echo esc_attr( (int) $settings['max_image_mb'] ); ?>" />
											<span class="rdp-input-suffix">MB</span>
										</div>
										<p class="rdp-field-desc"><?php esc_html_e( 'JPG, PNG and WebP only (1–20 MB).', 'royal-draft-publisher' ); ?></p>
									</div>
									<div>
										<label class="rdp-field-label" for="rdp-hourly-limit"><?php esc_html_e( 'Hourly request limit', 'royal-draft-publisher' ); ?></label>
										<div class="rdp-input-group">
											<input id="rdp-hourly-limit" type="number" name="hourly_limit" min="10" max="5000" step="1" value="<?php echo esc_attr( (int) $rate_limit['limit'] ); ?>" />
											<span class="rdp-input-suffix"><?php esc_html_e( 'req / hour', 'royal-draft-publisher' ); ?></span>
										</div>
										<p class="rdp-field-desc"><?php esc_html_e( 'Per UTC hour for active key (10–5000).', 'royal-draft-publisher' ); ?></p>
									</div>
								</div>
								<div id="rdp-hourly-limit-warn" class="rdp-admin-warn" <?php echo ( (int) $rate_limit['limit'] > 600 ) ? '' : 'hidden'; ?>>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'High hourly limits can increase server CPU and RAM load during bulk image uploads. Keep at 300–600 on shared hosting.', 'royal-draft-publisher' ); ?></span>
								</div>
								<div id="rdp-rate-usage-row" class="rdp-usage-bar <?php echo ( $rate_limit['used'] >= $rate_limit['limit'] ) ? 'rdp-usage-bar--reached' : ''; ?>" <?php echo $has_key ? '' : 'hidden'; ?>>
									<span id="rdp-rate-usage-text">
										<?php
										if ( $rate_limit['used'] >= $rate_limit['limit'] ) {
											printf(
												/* translators: 1: used requests this hour, 2: hourly limit, 3: minutes until UTC hour reset. */
												esc_html__( 'Used this hour: %1$d / %2$d — Limit reached (resets in %3$d min)', 'royal-draft-publisher' ),
												(int) $rate_limit['used'],
												(int) $rate_limit['limit'],
												(int) $rate_limit['reset_in_minutes']
											);
										} else {
											printf(
												/* translators: 1: used requests this hour, 2: hourly limit, 3: minutes until UTC hour reset. */
												esc_html__( 'Used this hour: %1$d / %2$d (resets in %3$d min)', 'royal-draft-publisher' ),
												(int) $rate_limit['used'],
												(int) $rate_limit['limit'],
												(int) $rate_limit['reset_in_minutes']
											);
										}
										?>
									</span>
									<button id="rdp-reset-limit-btn" type="submit" form="rdp-reset-limit-form" class="rdp-btn rdp-btn-secondary rdp-btn-sm">
										<?php esc_html_e( 'Reset counter', 'royal-draft-publisher' ); ?>
									</button>
								</div>
							</div>

							<div class="rdp-actions">
								<button id="rdp-save-btn" type="submit" class="rdp-btn rdp-btn-primary">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
										<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>
									</svg>
									<span><?php esc_html_e( 'Save settings', 'royal-draft-publisher' ); ?></span>
								</button>
							</div>
						</form>
						<form id="rdp-reset-limit-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="rdp_reset_rate_limit" />
							<?php wp_nonce_field( 'rdp_reset_rate_limit' ); ?>
						</form>
					</div>
				</section>

				<!-- Right Sticky Sidebar -->
				<div class="rdp-sidebar">
					<!-- API Key & Connection Card -->
					<section class="rdp-card">
					<div class="rdp-card-head">
						<div class="rdp-card-title-wrap">
							<div class="rdp-card-icon" aria-hidden="true">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>
								</svg>
							</div>
							<div>
								<h2><?php esc_html_e( 'API Key & Endpoint', 'royal-draft-publisher' ); ?></h2>
								<p class="rdp-card-sub"><?php esc_html_e( 'Generate, rotate, or permanently delete the site API key.', 'royal-draft-publisher' ); ?></p>
							</div>
						</div>
					</div>
					<div class="rdp-card-body">
						<div id="rdp-key-panel" class="rdp-key-panel <?php echo $has_key ? 'rdp-key-panel--active' : ''; ?>">
							<?php if ( $has_key ) : ?>
								<div class="rdp-key-panel-top">
									<span class="rdp-badge rdp-badge--success"><?php esc_html_e( 'Active Key', 'royal-draft-publisher' ); ?></span>
									<code class="rdp-key-prefix"><?php echo esc_html( $settings['key_prefix'] . '…' ); ?></code>
								</div>
								<p class="rdp-key-meta">
									<?php
									printf(
										/* translators: %s: creation timestamp. */
										esc_html__( 'Created: %s · SHA-256 hashed', 'royal-draft-publisher' ),
										esc_html( $settings['key_created'] )
									);
									?>
								</p>
							<?php else : ?>
								<div class="rdp-key-panel-top">
									<span class="rdp-badge rdp-badge--muted"><?php esc_html_e( 'No Key', 'royal-draft-publisher' ); ?></span>
								</div>
								<p class="rdp-key-meta"><?php esc_html_e( 'No API key generated yet. Click Generate API key below to create one.', 'royal-draft-publisher' ); ?></p>
							<?php endif; ?>
						</div>

						<p class="rdp-field-desc">
							<?php esc_html_e( 'The full key is displayed once in a popup on this page. Generating a new key invalidates the previous one, and Delete removes it permanently.', 'royal-draft-publisher' ); ?>
						</p>

						<div class="rdp-actions">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-flex;">
								<input type="hidden" name="action" value="rdp_generate_key" />
								<?php wp_nonce_field( 'rdp_generate_key' ); ?>
								<button id="rdp-generate-btn" type="button" class="rdp-btn rdp-btn-primary">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
										<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>
									</svg>
									<span class="rdp-btn-label"><?php echo $has_key ? esc_html__( 'Rotate API key', 'royal-draft-publisher' ) : esc_html__( 'Generate API key', 'royal-draft-publisher' ); ?></span>
								</button>
							</form>

							<button id="rdp-revoke-btn" type="button" class="rdp-btn rdp-btn-danger-outline" <?php echo $has_key ? '' : 'hidden'; ?>>
								<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
									<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
								</svg>
								<span><?php esc_html_e( 'Delete API key', 'royal-draft-publisher' ); ?></span>
							</button>
						</div>

						<div class="rdp-endpoint-box">
							<label class="rdp-field-label" for="rdp-api-base-input"><?php esc_html_e( 'REST API Base URL', 'royal-draft-publisher' ); ?></label>
							<div class="rdp-copy-row">
								<input id="rdp-api-base-input" type="text" readonly class="rdp-copy-input" value="<?php echo esc_attr( $api_base ); ?>" onclick="this.select();" />
								<button id="rdp-copy-base-btn" type="button" class="rdp-btn rdp-btn-secondary rdp-btn-sm"><?php esc_html_e( 'Copy', 'royal-draft-publisher' ); ?></button>
							</div>
							<div class="rdp-chip-row">
								<span class="rdp-chip"><?php esc_html_e( 'HTTPS Required', 'royal-draft-publisher' ); ?></span>
								<span id="rdp-chip-rate-limit" class="rdp-chip">
									<?php
									printf(
										/* translators: %d: hourly API request limit. */
										esc_html__( '%d req / hour', 'royal-draft-publisher' ),
										(int) $rate_limit['limit']
									);
									?>
								</span>
								<span class="rdp-chip"><?php esc_html_e( 'SHA-256 Key Hash', 'royal-draft-publisher' ); ?></span>
								<span class="rdp-chip"><?php esc_html_e( 'No Delete Endpoint', 'royal-draft-publisher' ); ?></span>
								<span class="rdp-chip"><?php esc_html_e( 'GitHub Auto-Updates', 'royal-draft-publisher' ); ?></span>
							</div>
						</div>
					</div>
					</section>

					<!-- Active Scope & Endpoint Reference Card -->
					<section class="rdp-card">
						<div class="rdp-card-head">
							<div class="rdp-card-title-wrap">
								<div class="rdp-card-icon" aria-hidden="true">
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
										<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
									</svg>
								</div>
								<div>
									<h2><?php esc_html_e( 'Active Scope & Routes', 'royal-draft-publisher' ); ?></h2>
									<p class="rdp-card-sub"><?php esc_html_e( 'Live summary of what this API key can access.', 'royal-draft-publisher' ); ?></p>
								</div>
							</div>
						</div>
						<div class="rdp-card-body rdp-summary-body">
							<div class="rdp-summary-group">
								<div class="rdp-summary-label"><?php esc_html_e( 'Post Types', 'royal-draft-publisher' ); ?></div>
								<div id="rdp-summary-post-types" class="rdp-summary-pills">
									<?php foreach ( $allowed_post_types as $pt_slug ) : ?>
										<span class="rdp-summary-pill <?php echo ( $pt_slug === $default_post_type ) ? 'rdp-summary-pill--default' : ''; ?>">
											<?php echo esc_html( self::post_type_label( $pt_slug ) ); ?>
											<?php if ( $pt_slug === $default_post_type ) : ?>
												<small>(<?php esc_html_e( 'default', 'royal-draft-publisher' ); ?>)</small>
											<?php endif; ?>
										</span>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="rdp-summary-group">
								<div class="rdp-summary-label"><?php esc_html_e( 'Statuses', 'royal-draft-publisher' ); ?></div>
								<div id="rdp-summary-statuses" class="rdp-summary-pills">
									<?php foreach ( $allowed_statuses as $st_slug ) : ?>
										<?php
										$st_cls = 'rdp-summary-pill';
										if ( 'publish' === $st_slug ) {
											$st_cls .= ' rdp-summary-pill--warn';
										} elseif ( $st_slug === $default_status ) {
											$st_cls .= ' rdp-summary-pill--default';
										}
										?>
										<span class="<?php echo esc_attr( $st_cls ); ?>">
											<?php echo esc_html( self::status_label( $st_slug ) ); ?>
											<?php if ( $st_slug === $default_status ) : ?>
												<small>(<?php esc_html_e( 'default', 'royal-draft-publisher' ); ?>)</small>
											<?php endif; ?>
										</span>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="rdp-summary-group">
								<div class="rdp-summary-label"><?php esc_html_e( 'Permissions', 'royal-draft-publisher' ); ?></div>
								<div id="rdp-summary-perms" class="rdp-summary-pills">
									<?php if ( $allow_create ) : ?>
										<span class="rdp-summary-pill rdp-summary-pill--ok"><?php esc_html_e( 'Create', 'royal-draft-publisher' ); ?></span>
									<?php endif; ?>
									<?php if ( $allow_edit ) : ?>
										<span class="rdp-summary-pill rdp-summary-pill--ok"><?php esc_html_e( 'Edit', 'royal-draft-publisher' ); ?></span>
									<?php endif; ?>
									<?php if ( $allow_edit_published ) : ?>
										<span class="rdp-summary-pill rdp-summary-pill--warn"><?php esc_html_e( 'Edit Live', 'royal-draft-publisher' ); ?></span>
									<?php endif; ?>
									<?php if ( ! $allow_create && ! $allow_edit ) : ?>
										<span class="rdp-summary-pill"><?php esc_html_e( 'None', 'royal-draft-publisher' ); ?></span>
									<?php endif; ?>
								</div>
							</div>

							<div class="rdp-summary-group rdp-summary-group--routes">
								<div class="rdp-summary-label"><?php esc_html_e( 'Available Routes', 'royal-draft-publisher' ); ?></div>
								<ul class="rdp-route-list">
									<li><span class="rdp-method rdp-method--get">GET</span><code>/ping</code><span class="rdp-route-note"><?php esc_html_e( 'Status & quota', 'royal-draft-publisher' ); ?></span></li>
									<li><span class="rdp-method rdp-method--get">GET</span><code>/categories</code><span class="rdp-route-note"><?php esc_html_e( 'List terms', 'royal-draft-publisher' ); ?></span></li>
									<li><span class="rdp-method rdp-method--get">GET</span><code>/items</code><span class="rdp-route-note"><?php esc_html_e( 'List items', 'royal-draft-publisher' ); ?></span></li>
									<li><span class="rdp-method rdp-method--get">GET</span><code>/check-slug</code><span class="rdp-route-note"><?php esc_html_e( 'Slug check', 'royal-draft-publisher' ); ?></span></li>
									<li><span class="rdp-method rdp-method--post">POST</span><code>/media</code><span class="rdp-route-note"><?php esc_html_e( 'Image upload', 'royal-draft-publisher' ); ?></span></li>
									<li><span class="rdp-method rdp-method--post">POST</span><code>/posts</code><span class="rdp-route-note"><?php esc_html_e( 'Create item', 'royal-draft-publisher' ); ?></span></li>
									<li><span class="rdp-method rdp-method--get">GET</span><code>/posts/{id}</code><span class="rdp-route-note"><?php esc_html_e( 'Read item', 'royal-draft-publisher' ); ?></span></li>
									<li><span class="rdp-method rdp-method--post">POST</span><code>/posts/{id}</code><span class="rdp-route-note"><?php esc_html_e( 'Update item', 'royal-draft-publisher' ); ?></span></li>
								</ul>
							</div>
						</div>
					</section>
				</div>
			</div>
			</div>
		</div>
		<script>
		// Keep progressive enhancement working if admin-post fallback button is clicked before JS binds.
		document.addEventListener('DOMContentLoaded', function () {
			var genBtn = document.getElementById('rdp-generate-btn');
			if (genBtn && typeof rdpAdmin === 'undefined') {
				genBtn.type = 'submit';
			}
		});
		</script>
		<?php
	}

	private static function require_admin_action( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'royal-draft-publisher' ) );
		}
		check_admin_referer( $nonce_action );
	}

	private static function require_ajax_admin() {
		if ( ! check_ajax_referer( 'rdp_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'royal-draft-publisher' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'royal-draft-publisher' ) ), 403 );
		}
	}

	private static function redirect_notice( $code, $tab = 'settings' ) {
		$tab = in_array( $tab, array( 'dashboard', 'settings', 'activity', 'about' ), true ) ? $tab : 'settings';
		wp_safe_redirect( admin_url( 'options-general.php?page=royal-draft-publisher&tab=' . $tab . '&rdp_notice=' . $code ) );
		exit;
	}

	private static function budget_transient_key( $key_hash ) {
		$key_hash = (string) $key_hash;
		if ( '' === $key_hash ) {
			return '';
		}
		return 'rdp_budget_' . substr( $key_hash, 0, 16 ) . '_' . gmdate( 'YmdH' );
	}

	private static function seconds_until_next_utc_hour() {
		$remaining = HOUR_IN_SECONDS - ( time() % HOUR_IN_SECONDS );
		return $remaining > 0 ? $remaining : HOUR_IN_SECONDS;
	}

	private static function rate_limit_status( $settings ) {
		$limit       = self::sanitize_hourly_limit( isset( $settings['hourly_limit'] ) ? $settings['hourly_limit'] : 120 );
		$key_hash    = isset( $settings['key_hash'] ) ? (string) $settings['key_hash'] : '';
		$budget_key  = self::budget_transient_key( $key_hash );
		$used        = '' !== $budget_key ? (int) get_transient( $budget_key ) : 0;
		$remaining   = max( 0, $limit - $used );
		$retry_after = self::seconds_until_next_utc_hour();

		return array(
			'limit'               => $limit,
			'used'                => $used,
			'remaining'           => $remaining,
			'retry_after_seconds' => $retry_after,
			'reset_in_minutes'    => (int) ceil( $retry_after / MINUTE_IN_SECONDS ),
		);
	}

	private static function clear_key_budget_transient( $key_hash ) {
		$budget_key = self::budget_transient_key( $key_hash );
		if ( '' !== $budget_key ) {
			delete_transient( $budget_key );
		}
	}

	private static function perform_save_settings( $enabled, $author_id, $max_mb, $extra = array() ) {
		$settings               = self::settings();
		$prev_start             = (string) $settings['schedule_start_date'];
		$prev_next              = (string) $settings['schedule_next_date'];
		$available_post_types   = array_keys( self::available_post_types() );
		if ( array_key_exists( 'allowed_post_types', $extra ) ) {
			$allowed_post_types = array_values( array_intersect( self::saved_allowed_post_types( $extra['allowed_post_types'] ), $available_post_types ) );
		} elseif ( array_key_exists( 'post_type', $extra ) ) {
			$single_pt          = self::sanitize_post_type( $extra['post_type'] );
			$allowed_post_types = in_array( $single_pt, $available_post_types, true ) ? array( $single_pt ) : array();
		} else {
			$allowed_post_types = self::active_allowed_post_types( $settings );
		}
		if ( empty( $allowed_post_types ) ) {
			return new WP_Error( 'rdp_badposttype', __( 'Select at least one valid post type registered on this site.', 'royal-draft-publisher' ) );
		}
		$post_type              = array_key_exists( 'post_type', $extra ) ? self::sanitize_post_type( $extra['post_type'] ) : self::default_post_type( $settings );
		if ( ! in_array( $post_type, $allowed_post_types, true ) ) {
			$post_type = $allowed_post_types[0];
		}
		if ( array_key_exists( 'allowed_statuses', $extra ) ) {
			$allowed_statuses = self::sanitize_allowed_statuses( $extra['allowed_statuses'] );
		} elseif ( array_key_exists( 'post_mode', $extra ) ) {
			$allowed_statuses = self::allowed_post_statuses( $extra['post_mode'] );
		} else {
			$allowed_statuses = self::active_allowed_statuses( $settings );
		}
		if ( empty( $allowed_statuses ) ) {
			return new WP_Error( 'rdp_badstatus', __( 'Select at least one allowed post status (Draft, Schedule, or Publish).', 'royal-draft-publisher' ) );
		}
		$default_status = array_key_exists( 'default_status', $extra )
			? sanitize_key( (string) $extra['default_status'] )
			: self::default_post_status( $settings );
		if ( ! in_array( $default_status, $allowed_statuses, true ) ) {
			$default_status = in_array( 'draft', $allowed_statuses, true ) ? 'draft' : $allowed_statuses[0];
		}
		$post_mode            = self::derive_post_mode( $allowed_statuses );
		$allow_create         = array_key_exists( 'allow_create', $extra ) ? (bool) $extra['allow_create'] : ! empty( $settings['allow_create'] );
		$allow_edit           = array_key_exists( 'allow_edit', $extra ) ? (bool) $extra['allow_edit'] : ! empty( $settings['allow_edit'] );
		$allow_edit_published = $allow_edit && ( array_key_exists( 'allow_edit_published', $extra ) ? (bool) $extra['allow_edit_published'] : ! empty( $settings['allow_edit_published'] ) );
		if ( ! $allow_create && ! $allow_edit ) {
			return new WP_Error( 'rdp_nopermission', __( 'Enable at least one API action (Create new items or Edit existing items).', 'royal-draft-publisher' ) );
		}
		$hourly_limit           = isset( $extra['hourly_limit'] ) ? self::sanitize_hourly_limit( $extra['hourly_limit'] ) : self::sanitize_hourly_limit( $settings['hourly_limit'] );
		$schedule_enabled       = isset( $extra['schedule_enabled'] ) ? (bool) $extra['schedule_enabled'] : false;
		$schedule_start_date    = isset( $extra['schedule_start_date'] ) ? trim( (string) $extra['schedule_start_date'] ) : '';
		$schedule_time          = isset( $extra['schedule_time'] ) ? trim( (string) $extra['schedule_time'] ) : '09:00';
		$schedule_interval_days = isset( $extra['schedule_interval_days'] ) ? max( 1, min( 30, absint( $extra['schedule_interval_days'] ) ) ) : 1;
		$schedule_reset_next    = ! empty( $extra['schedule_reset_next'] );

		$author_id       = absint( $author_id );
		$require_publish = self::requires_publish_capability( $allowed_statuses, $allow_edit_published );
		$missing_caps    = self::missing_author_caps_for_types( $author_id, $allowed_post_types, $require_publish );
		if ( ! empty( $missing_caps['edit'] ) ) {
			return new WP_Error(
				'rdp_noauthor',
				sprintf(
					/* translators: %s: comma-separated post type slugs. */
					__( 'Choose a valid author user with permission to edit all selected post types (missing: %s).', 'royal-draft-publisher' ),
					implode( ', ', $missing_caps['edit'] )
				)
			);
		}
		if ( $require_publish && ! empty( $missing_caps['publish'] ) ) {
			return new WP_Error(
				'rdp_nopublishcap',
				sprintf(
					/* translators: %s: comma-separated post type slugs. */
					__( 'The selected author must have permission to publish/schedule all selected post types when Schedule, Publish, or Edit Published is enabled (missing: %s).', 'royal-draft-publisher' ),
					implode( ', ', $missing_caps['publish'] )
				)
			);
		}

		if ( '' !== $schedule_start_date ) {
			$dt = DateTimeImmutable::createFromFormat( 'Y-m-d', $schedule_start_date, wp_timezone() );
			if ( ! $dt || $dt->format( 'Y-m-d' ) !== $schedule_start_date ) {
				return new WP_Error( 'rdp_badschedule', __( 'Enter a valid first schedule date (YYYY-MM-DD).', 'royal-draft-publisher' ) );
			}
		} elseif ( $schedule_enabled ) {
			return new WP_Error( 'rdp_badschedule', __( 'Enter a first schedule date when schedule date automation is enabled.', 'royal-draft-publisher' ) );
		}

		if ( '' === $schedule_time ) {
			$schedule_time = '09:00';
		} else {
			$tt = DateTimeImmutable::createFromFormat( 'H:i', $schedule_time, wp_timezone() );
			if ( ! $tt || $tt->format( 'H:i' ) !== $schedule_time ) {
				return new WP_Error( 'rdp_badschedule', __( 'Enter a valid schedule time (HH:MM).', 'royal-draft-publisher' ) );
			}
		}

		if ( '' === $schedule_start_date ) {
			$schedule_next_date = '';
		} elseif ( $schedule_reset_next || $schedule_start_date !== $prev_start || '' === $prev_next || $prev_next < $schedule_start_date ) {
			$schedule_next_date = $schedule_start_date;
		} else {
			$schedule_next_date = $prev_next;
		}

		$settings['enabled']                = (bool) $enabled;
		$settings['author_id']              = $author_id;
		$settings['max_image_mb']           = max( 1, min( 20, absint( $max_mb ) ) );
		$settings['hourly_limit']           = $hourly_limit;
		$settings['post_type']              = $post_type;
		$settings['allowed_post_types']     = $allowed_post_types;
		$settings['post_mode']              = $post_mode;
		$settings['allowed_statuses']       = $allowed_statuses;
		$settings['default_status']         = $default_status;
		$settings['allow_create']           = $allow_create;
		$settings['allow_edit']             = $allow_edit;
		$settings['allow_edit_published']   = $allow_edit_published;
		$settings['schedule_enabled']       = $schedule_enabled;
		$settings['schedule_start_date']    = $schedule_start_date;
		$settings['schedule_time']          = $schedule_time;
		$settings['schedule_interval_days'] = $schedule_interval_days;
		$settings['schedule_next_date']     = $schedule_next_date;
		if ( array_key_exists( 'allowed_taxonomies', $extra ) ) {
			$settings['allowed_taxonomies'] = self::sanitize_allowed_taxonomies_for_save( $extra['allowed_taxonomies'], $allowed_post_types );
		} else {
			$settings['allowed_taxonomies'] = self::active_allowed_taxonomies( $settings, $allowed_post_types );
		}
		if ( array_key_exists( 'allowed_read_meta_keys', $extra ) ) {
			$settings['allowed_read_meta_keys'] = self::parse_meta_keys_input( $extra['allowed_read_meta_keys'] );
		} else {
			$settings['allowed_read_meta_keys'] = self::parse_meta_keys_input( isset( $settings['allowed_read_meta_keys'] ) ? $settings['allowed_read_meta_keys'] : array() );
		}
		if ( array_key_exists( 'allowed_write_meta_keys', $extra ) ) {
			$settings['allowed_write_meta_keys'] = self::parse_meta_keys_input( $extra['allowed_write_meta_keys'] );
		} else {
			$settings['allowed_write_meta_keys'] = self::parse_meta_keys_input( isset( $settings['allowed_write_meta_keys'] ) ? $settings['allowed_write_meta_keys'] : array() );
		}

		self::save_settings( $settings );
		return $settings;
	}

	private static function perform_generate_key( $author_id = 0, $allowed_post_types = null, $default_post_type = '' ) {
		$settings = self::settings();
		if ( $author_id > 0 ) {
			$settings['author_id'] = absint( $author_id );
		}
		if ( is_array( $allowed_post_types ) ) {
			$available                      = array_keys( self::available_post_types() );
			$settings['allowed_post_types'] = array_values( array_intersect( self::saved_allowed_post_types( $allowed_post_types ), $available ) );
		}
		if ( '' !== $default_post_type ) {
			$settings['post_type'] = self::sanitize_post_type( $default_post_type );
		}
		$active_post_types = self::active_allowed_post_types( $settings );
		if ( empty( $active_post_types ) ) {
			return new WP_Error( 'rdp_badposttype', __( 'Select at least one valid post type registered on this site before generating an API key.', 'royal-draft-publisher' ) );
		}
		if ( ! in_array( self::configured_post_type( $settings ), $active_post_types, true ) ) {
			$settings['post_type'] = $active_post_types[0];
		}
		$require_publish = self::requires_publish_capability( $settings );
		$missing_caps    = self::missing_author_caps_for_types( (int) $settings['author_id'], $active_post_types, $require_publish );
		if ( ! empty( $missing_caps['edit'] ) ) {
			return new WP_Error(
				'rdp_noauthor',
				sprintf(
					/* translators: %s: comma-separated post type slugs. */
					__( 'Choose a valid author user with permission to edit all selected post types (missing: %s).', 'royal-draft-publisher' ),
					implode( ', ', $missing_caps['edit'] )
				)
			);
		}
		if ( $require_publish && ! empty( $missing_caps['publish'] ) ) {
			return new WP_Error(
				'rdp_nopublishcap',
				sprintf(
					/* translators: %s: comma-separated post type slugs. */
					__( 'The selected author must have permission to publish/schedule all selected post types when Schedule, Publish, or Edit Published is enabled (missing: %s).', 'royal-draft-publisher' ),
					implode( ', ', $missing_caps['publish'] )
				)
			);
		}
		self::clear_key_budget_transient( (string) $settings['key_hash'] );
		$key                     = 'rdp_live_' . bin2hex( random_bytes( 24 ) );
		$settings['key_hash']    = hash( 'sha256', $key );
		$settings['key_prefix']  = substr( $key, 0, 17 );
		$settings['key_created'] = current_time( 'mysql' );
		$settings['enabled']     = true;
		self::save_settings( $settings );
		self::log( 'generate_key', 'success', 0, '' );
		return array( 'key' => $key, 'settings' => $settings );
	}

	private static function perform_revoke_key() {
		$settings = self::settings();
		self::clear_key_budget_transient( (string) $settings['key_hash'] );
		$settings['key_hash']    = '';
		$settings['key_prefix']  = '';
		$settings['key_created'] = '';
		$settings['enabled']     = false;
		self::save_settings( $settings );
		self::log( 'revoke_key', 'success', 0, '' );
		return $settings;
	}

	private static function perform_reset_rate_limit() {
		$settings = self::settings();
		if ( empty( $settings['key_hash'] ) ) {
			return new WP_Error( 'rdp_nokey', __( 'Generate an API key first before resetting the hourly counter.', 'royal-draft-publisher' ) );
		}
		self::clear_key_budget_transient( (string) $settings['key_hash'] );
		self::log( 'reset_rate_limit', 'success', 0, '' );
		return $settings;
	}

	public static function handle_save_settings() {
		self::require_admin_action( 'rdp_save_settings' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$enabled = ! empty( $_POST['enabled'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$author_id = isset( $_POST['author_id'] ) ? absint( $_POST['author_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$max_mb = isset( $_POST['max_image_mb'] ) ? absint( $_POST['max_image_mb'] ) : 5;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$hourly_limit = isset( $_POST['hourly_limit'] ) ? absint( $_POST['hourly_limit'] ) : 120;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$post_mode_submitted = isset( $_POST['post_mode'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$post_mode = $post_mode_submitted ? sanitize_key( wp_unslash( $_POST['post_mode'] ) ) : 'draft';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by sanitize_allowed_statuses().
		$allowed_statuses = isset( $_POST['allowed_statuses'] ) ? self::sanitize_allowed_statuses( wp_unslash( $_POST['allowed_statuses'] ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$default_status_submitted = isset( $_POST['default_status'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$default_status = $default_status_submitted ? sanitize_key( wp_unslash( $_POST['default_status'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$allow_create = ! empty( $_POST['allow_create'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$allow_edit = ! empty( $_POST['allow_edit'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$allow_edit_published = ! empty( $_POST['allow_edit_published'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$post_type_submitted = isset( $_POST['post_type'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$post_type = $post_type_submitted ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by saved_allowed_post_types().
		$allowed_post_types = isset( $_POST['allowed_post_types'] ) ? self::saved_allowed_post_types( wp_unslash( $_POST['allowed_post_types'] ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$schedule_enabled = ! empty( $_POST['schedule_enabled'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$schedule_start_date = isset( $_POST['schedule_start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_start_date'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$schedule_time = isset( $_POST['schedule_time'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_time'] ) ) : '09:00';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$schedule_interval = isset( $_POST['schedule_interval_days'] ) ? absint( $_POST['schedule_interval_days'] ) : 1;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$schedule_reset_next = ! empty( $_POST['schedule_reset_next'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by saved_allowed_taxonomies().
		$allowed_taxonomies = isset( $_POST['allowed_taxonomies'] ) ? self::saved_allowed_taxonomies( wp_unslash( $_POST['allowed_taxonomies'] ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by parse_meta_keys_input().
		$allowed_read_meta_keys = isset( $_POST['allowed_read_meta_keys'] ) ? self::parse_meta_keys_input( wp_unslash( $_POST['allowed_read_meta_keys'] ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by parse_meta_keys_input().
		$allowed_write_meta_keys = isset( $_POST['allowed_write_meta_keys'] ) ? self::parse_meta_keys_input( wp_unslash( $_POST['allowed_write_meta_keys'] ) ) : array();

		$extra = array(
			'hourly_limit'            => $hourly_limit,
			'allowed_statuses'        => $allowed_statuses,
			'allow_create'            => $allow_create,
			'allow_edit'              => $allow_edit,
			'allow_edit_published'    => $allow_edit_published,
			'allowed_post_types'      => $allowed_post_types,
			'schedule_enabled'        => $schedule_enabled,
			'schedule_start_date'     => $schedule_start_date,
			'schedule_time'           => $schedule_time,
			'schedule_interval_days'  => $schedule_interval,
			'schedule_reset_next'     => $schedule_reset_next,
			'allowed_taxonomies'      => $allowed_taxonomies,
			'allowed_read_meta_keys'  => $allowed_read_meta_keys,
			'allowed_write_meta_keys' => $allowed_write_meta_keys,
		);
		if ( $default_status_submitted ) {
			$extra['default_status'] = $default_status;
		}
		if ( $post_mode_submitted && empty( $allowed_statuses ) ) {
			unset( $extra['allowed_statuses'] );
			$extra['post_mode'] = $post_mode;
		}
		if ( $post_type_submitted ) {
			$extra['post_type'] = $post_type;
		}
		$result = self::perform_save_settings( $enabled, $author_id, $max_mb, $extra );
		if ( is_wp_error( $result ) ) {
			$code = str_replace( 'rdp_', '', $result->get_error_code() );
			self::redirect_notice( '' !== self::notice_text( $code ) ? $code : 'noauthor' );
		}
		self::redirect_notice( 'saved' );
	}

	public static function handle_generate_key() {
		self::require_admin_action( 'rdp_generate_key' );
		$result = self::perform_generate_key();
		if ( is_wp_error( $result ) ) {
			$code = str_replace( 'rdp_', '', $result->get_error_code() );
			self::redirect_notice( '' !== self::notice_text( $code ) ? $code : 'noauthor' );
		}
		set_transient( 'rdp_once_key_' . get_current_user_id(), $result['key'], 30 );
		self::redirect_notice( 'saved' );
	}

	public static function handle_revoke_key() {
		self::require_admin_action( 'rdp_revoke_key' );
		self::perform_revoke_key();
		self::redirect_notice( 'revoked' );
	}

	public static function handle_clear_log() {
		self::require_admin_action( 'rdp_clear_log' );
		update_option( RDP_LOG_OPTION, array(), false );
		self::redirect_notice( 'cleared', 'activity' );
	}

	public static function handle_reset_rate_limit() {
		self::require_admin_action( 'rdp_reset_rate_limit' );
		$result = self::perform_reset_rate_limit();
		if ( is_wp_error( $result ) ) {
			$code = str_replace( 'rdp_', '', $result->get_error_code() );
			self::redirect_notice( '' !== self::notice_text( $code ) ? $code : 'nokey' );
		}
		self::redirect_notice( 'limitreset' );
	}

	public static function ajax_save_settings() {
		self::require_ajax_admin();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$enabled = ! empty( $_POST['enabled'] ) && '0' !== (string) $_POST['enabled'];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$author_id = isset( $_POST['author_id'] ) ? absint( $_POST['author_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$max_mb = isset( $_POST['max_image_mb'] ) ? absint( $_POST['max_image_mb'] ) : 5;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$hourly_limit = isset( $_POST['hourly_limit'] ) ? absint( $_POST['hourly_limit'] ) : 120;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$post_mode_submitted = isset( $_POST['post_mode'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$post_mode = $post_mode_submitted ? sanitize_key( wp_unslash( $_POST['post_mode'] ) ) : 'draft';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by sanitize_allowed_statuses().
		$allowed_statuses = isset( $_POST['allowed_statuses'] ) ? self::sanitize_allowed_statuses( wp_unslash( $_POST['allowed_statuses'] ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$default_status_submitted = isset( $_POST['default_status'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$default_status = $default_status_submitted ? sanitize_key( wp_unslash( $_POST['default_status'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$allow_create = ! empty( $_POST['allow_create'] ) && '0' !== (string) $_POST['allow_create'];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$allow_edit = ! empty( $_POST['allow_edit'] ) && '0' !== (string) $_POST['allow_edit'];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$allow_edit_published = ! empty( $_POST['allow_edit_published'] ) && '0' !== (string) $_POST['allow_edit_published'];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$post_type_submitted = isset( $_POST['post_type'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$post_type = $post_type_submitted ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by saved_allowed_post_types().
		$allowed_post_types = isset( $_POST['allowed_post_types'] ) ? self::saved_allowed_post_types( wp_unslash( $_POST['allowed_post_types'] ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$schedule_enabled = ! empty( $_POST['schedule_enabled'] ) && '0' !== (string) $_POST['schedule_enabled'];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$schedule_start_date = isset( $_POST['schedule_start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_start_date'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$schedule_time = isset( $_POST['schedule_time'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_time'] ) ) : '09:00';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$schedule_interval = isset( $_POST['schedule_interval_days'] ) ? absint( $_POST['schedule_interval_days'] ) : 1;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$schedule_reset_next = ! empty( $_POST['schedule_reset_next'] ) && '0' !== (string) $_POST['schedule_reset_next'];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by saved_allowed_taxonomies().
		$allowed_taxonomies = isset( $_POST['allowed_taxonomies'] ) ? self::saved_allowed_taxonomies( wp_unslash( $_POST['allowed_taxonomies'] ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by parse_meta_keys_input().
		$allowed_read_meta_keys = isset( $_POST['allowed_read_meta_keys'] ) ? self::parse_meta_keys_input( wp_unslash( $_POST['allowed_read_meta_keys'] ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by parse_meta_keys_input().
		$allowed_write_meta_keys = isset( $_POST['allowed_write_meta_keys'] ) ? self::parse_meta_keys_input( wp_unslash( $_POST['allowed_write_meta_keys'] ) ) : array();

		$extra = array(
			'hourly_limit'            => $hourly_limit,
			'allowed_statuses'        => $allowed_statuses,
			'allow_create'            => $allow_create,
			'allow_edit'              => $allow_edit,
			'allow_edit_published'    => $allow_edit_published,
			'allowed_post_types'      => $allowed_post_types,
			'schedule_enabled'        => $schedule_enabled,
			'schedule_start_date'     => $schedule_start_date,
			'schedule_time'           => $schedule_time,
			'schedule_interval_days'  => $schedule_interval,
			'schedule_reset_next'     => $schedule_reset_next,
			'allowed_taxonomies'      => $allowed_taxonomies,
			'allowed_read_meta_keys'  => $allowed_read_meta_keys,
			'allowed_write_meta_keys' => $allowed_write_meta_keys,
		);
		if ( $default_status_submitted ) {
			$extra['default_status'] = $default_status;
		}
		if ( $post_mode_submitted && empty( $allowed_statuses ) ) {
			unset( $extra['allowed_statuses'] );
			$extra['post_mode'] = $post_mode;
		}
		if ( $post_type_submitted ) {
			$extra['post_type'] = $post_type;
		}
		$result = self::perform_save_settings( $enabled, $author_id, $max_mb, $extra );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 422 );
		}
		wp_send_json_success(
			self::ui_state_payload(
				$result,
				array( 'message' => __( 'Settings saved.', 'royal-draft-publisher' ) )
			)
		);
	}

	public static function ajax_generate_key() {
		self::require_ajax_admin();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$author_id = isset( $_POST['author_id'] ) ? absint( $_POST['author_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by saved_allowed_post_types().
		$allowed_post_types = isset( $_POST['allowed_post_types'] ) ? self::saved_allowed_post_types( wp_unslash( $_POST['allowed_post_types'] ) ) : null;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
		$result    = self::perform_generate_key( $author_id, $allowed_post_types, $post_type );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 422 );
		}
		wp_send_json_success(
			self::ui_state_payload(
				$result['settings'],
				array( 'key' => $result['key'] )
			)
		);
	}

	public static function ajax_revoke_key() {
		self::require_ajax_admin();
		$settings = self::perform_revoke_key();
		wp_send_json_success(
			self::ui_state_payload(
				$settings,
				array( 'message' => __( 'Previous API key deleted. API access stopped.', 'royal-draft-publisher' ) )
			)
		);
	}

	public static function ajax_clear_log() {
		self::require_ajax_admin();
		update_option( RDP_LOG_OPTION, array(), false );
		wp_send_json_success(
			array(
				'message' => __( 'Activity log cleared.', 'royal-draft-publisher' ),
				'log'     => array(),
			)
		);
	}

	public static function ajax_reset_rate_limit() {
		self::require_ajax_admin();
		$result = self::perform_reset_rate_limit();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 422 );
		}
		wp_send_json_success(
			self::ui_state_payload(
				$result,
				array( 'message' => __( 'Hourly API request counter reset to 0.', 'royal-draft-publisher' ) )
			)
		);
	}

	private static function valid_author( $user_id, $require_publish = false, $post_type = null ) {
		$user = get_user_by( 'id', (int) $user_id );
		if ( ! $user || ! user_can( $user, 'upload_files' ) ) {
			return false;
		}
		if ( null === $post_type ) {
			$post_type = self::configured_post_type( self::settings() );
		}
		$caps = self::post_type_caps( $post_type );
		if ( ! user_can( $user, $caps['edit'] ) ) {
			return false;
		}
		if ( $require_publish && ! user_can( $user, $caps['publish'] ) ) {
			return false;
		}
		return true;
	}

	/* ---------------------------------------------------------------------
	 * Authentication and rate limiting
	 * ------------------------------------------------------------------- */

	private static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
	}

	private static function fail_key() {
		return 'rdp_fail_' . md5( self::client_ip() );
	}

	private static function str_param( $request, $key ) {
		$value = $request->get_param( $key );
		return is_scalar( $value ) ? (string) $value : '';
	}

	private static function int_param( $request, $key ) {
		$value = $request->get_param( $key );
		return is_scalar( $value ) ? absint( $value ) : 0;
	}

	private static function presented_key( $request ) {
		$header = $request->get_header( 'x-rdp-api-key' );
		if ( is_string( $header ) && '' !== trim( $header ) ) {
			return trim( $header );
		}
		$auth = $request->get_header( 'authorization' );
		if ( ( ! is_string( $auth ) || '' === $auth ) && isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$auth = sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) );
		}
		if ( ( ! is_string( $auth ) || '' === $auth ) && isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$auth = sanitize_text_field( wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) );
		}
		if ( is_string( $auth ) && 0 === stripos( $auth, 'Bearer ' ) ) {
			return trim( substr( $auth, 7 ) );
		}
		return '';
	}

	public static function authenticate( $request ) {
		$settings = self::settings();
		$key      = self::presented_key( $request );
		$req_id   = is_object( $request ) ? spl_object_id( $request ) : 0;
		$sig      = ( ! empty( $settings['enabled'] ) ? '1' : '0' )
			. '|' . (string) $settings['key_hash']
			. '|' . (int) $settings['author_id']
			. '|' . implode( ',', self::active_allowed_post_types( $settings ) ) . ':' . self::default_post_type( $settings )
			. '|' . implode( ',', self::active_allowed_statuses( $settings ) ) . ':' . self::default_post_status( $settings )
			. '|' . ( ! empty( $settings['allow_create'] ) ? '1' : '0' )
			. ( ! empty( $settings['allow_edit'] ) ? '1' : '0' )
			. ( ! empty( $settings['allow_edit_published'] ) ? '1' : '0' )
			. '|' . self::sanitize_hourly_limit( $settings['hourly_limit'] )
			. '|' . hash( 'sha256', $key );

		if ( $req_id && isset( self::$auth_cache[ $req_id ] ) ) {
			$cached = self::$auth_cache[ $req_id ];
			if ( $cached['request'] === $request && $cached['sig'] === $sig ) {
				if ( true === $cached['result'] ) {
					wp_set_current_user( (int) $settings['author_id'] );
				}
				return $cached['result'];
			}
		}

		$result = self::evaluate_auth( $settings, $key );
		if ( $req_id ) {
			if ( count( self::$auth_cache ) >= 20 ) {
				self::$auth_cache = array_slice( self::$auth_cache, -19, null, true );
			}
			self::$auth_cache[ $req_id ] = array(
				'request' => $request,
				'sig'     => $sig,
				'result'  => $result,
			);
		}
		return $result;
	}

	private static function evaluate_auth( $settings, $key ) {
		if ( ! is_ssl() ) {
			return new WP_Error( 'rdp_https_required', __( 'HTTPS is required for API access.', 'royal-draft-publisher' ), array( 'status' => 403 ) );
		}
		if ( empty( $settings['enabled'] ) || empty( $settings['key_hash'] ) ) {
			return new WP_Error( 'rdp_disabled', __( 'API access is disabled or no key exists.', 'royal-draft-publisher' ), array( 'status' => 403 ) );
		}

		$failures = (int) get_transient( self::fail_key() );
		if ( $failures >= 20 ) {
			return new WP_Error( 'rdp_rate_limited', __( 'Too many failed attempts. Try again later.', 'royal-draft-publisher' ), array( 'status' => 429 ) );
		}

		if ( '' === $key || ! hash_equals( (string) $settings['key_hash'], hash( 'sha256', $key ) ) ) {
			set_transient( self::fail_key(), $failures + 1, 15 * MINUTE_IN_SECONDS );
			// Log at most one auth failure per IP every five minutes to avoid log flooding.
			$log_key = 'rdp_fail_logged_' . md5( self::client_ip() );
			if ( false === get_transient( $log_key ) ) {
				set_transient( $log_key, 1, 5 * MINUTE_IN_SECONDS );
				self::log( 'auth', 'invalid_key', 0, '' );
			}
			return new WP_Error( 'rdp_invalid_key', __( 'Invalid API key.', 'royal-draft-publisher' ), array( 'status' => 401 ) );
		}

		$post_type       = self::default_post_type( $settings );
		$require_publish = self::requires_publish_capability( $settings );
		if ( ! self::valid_author( (int) $settings['author_id'], $require_publish, $post_type ) ) {
			return new WP_Error( 'rdp_invalid_author', __( 'The configured post author does not have the required capabilities for the active post type and permissions.', 'royal-draft-publisher' ), array( 'status' => 403 ) );
		}

		// Overall request budget for this key per UTC hour bucket.
		$hourly_limit = self::sanitize_hourly_limit( isset( $settings['hourly_limit'] ) ? $settings['hourly_limit'] : 120 );
		$budget_key   = self::budget_transient_key( (string) $settings['key_hash'] );
		$used         = (int) get_transient( $budget_key );
		if ( $used >= $hourly_limit ) {
			return new WP_Error(
				'rdp_rate_limited',
				__( 'Hourly API request limit reached.', 'royal-draft-publisher' ),
				array(
					'status'              => 429,
					'rate_limit_per_hour' => $hourly_limit,
					'rate_limit_used'     => $used,
					'retry_after'         => self::seconds_until_next_utc_hour(),
				)
			);
		}
		set_transient( $budget_key, $used + 1, HOUR_IN_SECONDS + 60 );

		delete_transient( self::fail_key() );
		wp_set_current_user( (int) $settings['author_id'] );
		return true;
	}

	/* ---------------------------------------------------------------------
	 * Routes
	 * ------------------------------------------------------------------- */

	public static function register_routes() {
		$auth = array( __CLASS__, 'authenticate' );

		register_rest_route( RDP_NAMESPACE, '/ping', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'route_ping' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RDP_NAMESPACE, '/categories', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'route_categories' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RDP_NAMESPACE, '/items', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'route_items' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RDP_NAMESPACE, '/check-slug', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'route_check_slug' ),
			'permission_callback' => $auth,
			'args'                => array(
				'slug' => array( 'required' => true, 'type' => 'string' ),
			),
		) );
		register_rest_route( RDP_NAMESPACE, '/media', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'route_create_media' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RDP_NAMESPACE, '/posts', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'route_create_post' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( RDP_NAMESPACE, '/posts/(?P<id>\d+)', array(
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
			'plugin'               => 'royal-draft-publisher',
			'version'              => RDP_VERSION,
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
			return self::error( 'rdp_invalid_slug', __( 'A valid slug is required.', 'royal-draft-publisher' ), 422 );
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
			'meta_key'       => '_rdp_client_request_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small lookup by unique request ID.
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
				return self::error( 'rdp_invalid_request_id', __( 'client_request_id must be 8-128 letters, numbers, dashes or underscores.', 'royal-draft-publisher' ), 422 );
			}
			$existing = self::find_by_request_id( $request_id, 'attachment' );
			if ( $existing ) {
				return self::ok( array( 'media' => self::media_summary( $existing->ID ), 'idempotent' => true ) );
			}
		}

		$files = $request->get_file_params();
		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return self::error( 'rdp_no_file', __( 'No image file was uploaded. Send it as multipart field "file".', 'royal-draft-publisher' ), 422 );
		}
		$file = $files['file'];
		if ( ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return self::error( 'rdp_upload_error', __( 'The upload failed on the server.', 'royal-draft-publisher' ), 422 );
		}

		$filename = isset( $file['name'] ) && is_string( $file['name'] ) ? $file['name'] : '';
		if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9_-]*\.(jpg|jpeg|png|webp)$/', $filename ) ) {
			return self::error( 'rdp_invalid_filename', __( 'Filename must be lowercase letters, numbers, dashes or underscores, ending in .jpg, .jpeg, .png or .webp.', 'royal-draft-publisher' ), 422 );
		}

		$max_bytes = (int) $settings['max_image_mb'] * MB_IN_BYTES;
		if ( empty( $file['size'] ) || (int) $file['size'] > $max_bytes ) {
			return self::error(
				'rdp_file_too_large',
				sprintf(
					/* translators: %d: maximum size in MB. */
					__( 'Image exceeds the %d MB limit.', 'royal-draft-publisher' ),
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
			return self::error( 'rdp_invalid_image', __( 'The uploaded file is not a valid JPG, PNG or WebP image.', 'royal-draft-publisher' ), 422 );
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
					'rdp_filename_conflict',
					__( 'An image with this exact filename already exists.', 'royal-draft-publisher' ),
					409,
					array( 'media' => self::media_summary( $existing_id ) )
				);
			}
		}

		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return self::error( 'rdp_upload_dir_error', __( 'The uploads directory is not available.', 'royal-draft-publisher' ), 500 );
		}
		if ( file_exists( trailingslashit( $uploads['path'] ) . $filename ) ) {
			return self::error( 'rdp_filename_conflict', __( 'A file with this exact filename already exists in the uploads folder.', 'royal-draft-publisher' ), 409 );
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
			return self::error( 'rdp_upload_error', __( 'The image could not be saved.', 'royal-draft-publisher' ), 500 );
		}
		if ( basename( $moved['file'] ) !== $filename ) {
			// Another plugin or filter renamed the file; do not accept a different name.
			@unlink( $moved['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup of a rejected upload.
			remove_filter( 'big_image_size_threshold', '__return_false' );
			return self::error( 'rdp_filename_changed', __( 'The server changed the filename, so the upload was rejected.', 'royal-draft-publisher' ), 500 );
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
			return self::error( 'rdp_attachment_error', __( 'The image could not be added to the media library.', 'royal-draft-publisher' ), 500 );
		}

		$metadata = wp_generate_attachment_metadata( $attachment_id, $moved['file'] );
		if ( is_array( $metadata ) && ! empty( $metadata ) ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}
		remove_filter( 'big_image_size_threshold', '__return_false' );

		if ( '' !== $alt_text ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $alt_text ) );
		}
		update_post_meta( $attachment_id, '_rdp_purpose', $purpose );
		if ( '' !== $request_id ) {
			update_post_meta( $attachment_id, '_rdp_client_request_id', $request_id );
		}

		self::log( 'upload_media', 'success', $attachment_id, $filename );
		return self::ok( array( 'media' => self::media_summary( $attachment_id ), 'idempotent' => false ), 201 );
	}

	/* ---------------------------------------------------------------------
	 * Posts
	 * ------------------------------------------------------------------- */

	private static function sanitize_content( $content ) {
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

	private static function resolve_categories( $slugs ) {
		if ( ! is_array( $slugs ) || empty( $slugs ) ) {
			return self::error( 'rdp_no_category', __( 'At least one existing category slug is required.', 'royal-draft-publisher' ), 422 );
		}
		$ids     = array();
		$missing = array();
		foreach ( array_slice( $slugs, 0, 10 ) as $slug ) {
			$slug = is_scalar( $slug ) ? sanitize_title( (string) $slug ) : '';
			$term = '' !== $slug ? get_term_by( 'slug', $slug, 'category' ) : false;
			if ( $term ) {
				$ids[] = (int) $term->term_id;
			} else {
				$missing[] = $slug;
			}
		}
		if ( $missing ) {
			return self::error(
				'rdp_category_not_found',
				__( 'These categories do not exist on the site. Create them in WordPress first.', 'royal-draft-publisher' ),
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

	private static function resolve_taxonomy_terms( $taxonomy, $slugs, $post_type = null ) {
		if ( null === $post_type ) {
			$post_type = self::configured_post_type( self::settings() );
		}
		if ( ! taxonomy_exists( $taxonomy ) || ! is_object_in_taxonomy( $post_type, $taxonomy ) ) {
			return self::error(
				'rdp_taxonomy_not_found',
				sprintf(
					/* translators: 1: taxonomy slug, 2: post type slug. */
					__( 'The "%1$s" taxonomy is not currently registered for the "%2$s" post type on this site.', 'royal-draft-publisher' ),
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
				'rdp_invalid_taxonomy_slugs',
				sprintf(
					/* translators: %s: taxonomy slug. */
					__( 'Slugs for taxonomy "%s" must be provided as an array.', 'royal-draft-publisher' ),
					$taxonomy
				),
				422,
				array( 'taxonomy' => $taxonomy )
			);
		}
		if ( empty( $slugs ) ) {
			return array();
		}
		$ids     = array();
		$missing = array();
		foreach ( array_slice( $slugs, 0, 20 ) as $raw_slug ) {
			$slug = is_scalar( $raw_slug ) ? sanitize_title( (string) $raw_slug ) : '';
			$term = '' !== $slug ? get_term_by( 'slug', $slug, $taxonomy ) : false;
			if ( $term && ! is_wp_error( $term ) && isset( $term->term_id ) ) {
				$ids[] = (int) $term->term_id;
			} else {
				$missing[] = $slug;
			}
		}
		if ( $missing ) {
			return self::error(
				'rdp_term_not_found',
				sprintf(
					/* translators: %s: taxonomy slug. */
					__( 'Some terms do not exist in the "%s" taxonomy. Create them in WordPress first.', 'royal-draft-publisher' ),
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
				'rdp_taxonomy_not_found',
				sprintf(
					/* translators: %s: taxonomy slug. */
					__( 'The "%s" taxonomy is not currently registered for posts on this site.', 'royal-draft-publisher' ),
					$taxonomy
				),
				422,
				array( 'taxonomy' => $taxonomy )
			);
		}
		return self::error(
			'rdp_taxonomy_not_allowed',
			sprintf(
				/* translators: %s: taxonomy slug. */
				__( 'Taxonomy "%s" is not enabled in plugin settings.', 'royal-draft-publisher' ),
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
					'rdp_invalid_taxonomies',
					__( 'taxonomies must be an object mapping taxonomy slugs to arrays of term slugs.', 'royal-draft-publisher' ),
					422
				);
			}
			foreach ( $raw_map as $raw_tax => $raw_slugs ) {
				if ( ! is_string( $raw_tax ) ) {
					return self::error(
						'rdp_invalid_taxonomies',
						__( 'taxonomies keys must be taxonomy slug strings.', 'royal-draft-publisher' ),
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
					'rdp_duplicate_taxonomy_param',
					sprintf(
						/* translators: %s: taxonomy slug. */
						__( 'Provide "%1$s" either inside "taxonomies" or via "%1$s_slugs", not both.', 'royal-draft-publisher' ),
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
			$term_ids = self::resolve_taxonomy_terms( $tax_slug, $raw_slugs, $post_type );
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
					'rdp_taxonomy_assign_failed',
					sprintf(
						/* translators: %s: taxonomy slug. */
						__( 'Could not assign terms for the "%s" taxonomy.', 'royal-draft-publisher' ),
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

	private static function validate_featured_image( $media_id, $slug ) {
		$media_id = absint( $media_id );
		if ( ! $media_id ) {
			return true;
		}
		$attachment = get_post( $media_id );
		if ( ! $attachment || 'attachment' !== $attachment->post_type || 0 !== strpos( (string) $attachment->post_mime_type, 'image/' ) ) {
			return self::error( 'rdp_invalid_featured_image', __( 'Featured media ID is not an image in the media library.', 'royal-draft-publisher' ), 422 );
		}
		$file = get_attached_file( $media_id );
		$base = $file ? pathinfo( basename( $file ), PATHINFO_FILENAME ) : '';
		if ( $base !== $slug ) {
			return self::error(
				'rdp_featured_filename_mismatch',
				__( 'Featured image filename must be exactly the same as the post slug.', 'royal-draft-publisher' ),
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
				'warning' => __( 'No supported SEO plugin was detected, so SEO fields were not saved.', 'royal-draft-publisher' ),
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
			'_rdp_client_request_id',
			'_rdp_source',
			'_rdp_purpose',
			'rank_math_title',
			'rank_math_description',
			'rank_math_focus_keyword',
			'_yoast_wpseo_title',
			'_yoast_wpseo_metadesc',
			'_yoast_wpseo_focuskw',
		);
		$filtered = apply_filters( 'rdp_blocked_meta_keys', $blocked );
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

	private static function parse_meta_keys_input( $raw ) {
		if ( is_string( $raw ) ) {
			$parts = preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );
			$raw   = is_array( $parts ) ? $parts : array();
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$blocked = self::blocked_meta_keys();
		$out     = array();
		foreach ( $raw as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			$key = trim( $item );
			if ( '' === $key || ! self::is_valid_meta_key( $key ) || in_array( $key, $blocked, true ) ) {
				continue;
			}
			if ( ! in_array( $key, $out, true ) ) {
				$out[] = $key;
			}
			if ( count( $out ) >= 100 ) {
				break;
			}
		}
		return $out;
	}

	private static function active_writable_meta_keys( $settings ) {
		$saved    = self::parse_meta_keys_input( isset( $settings['allowed_write_meta_keys'] ) ? $settings['allowed_write_meta_keys'] : array() );
		$filtered = apply_filters( 'rdp_allowed_write_meta_keys', $saved, $settings );
		return self::parse_meta_keys_input( is_array( $filtered ) ? $filtered : $saved );
	}

	private static function active_readable_meta_keys( $settings ) {
		$read_saved = self::parse_meta_keys_input( isset( $settings['allowed_read_meta_keys'] ) ? $settings['allowed_read_meta_keys'] : array() );
		$writable   = self::active_writable_meta_keys( $settings );
		$merged     = array_values( array_unique( array_merge( $read_saved, $writable ) ) );
		$filtered   = apply_filters( 'rdp_allowed_read_meta_keys', $merged, $settings );
		return self::parse_meta_keys_input( is_array( $filtered ) ? $filtered : $merged );
	}

	private static function sanitize_meta_value( $value, $depth = 0 ) {
		if ( $depth > 3 ) {
			return self::error( 'rdp_invalid_meta_value', __( 'Meta value nesting exceeds the maximum allowed depth of 3.', 'royal-draft-publisher' ), 422 );
		}
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			if ( is_float( $value ) && ( is_nan( $value ) || is_infinite( $value ) ) ) {
				return self::error( 'rdp_invalid_meta_value', __( 'Meta numeric value must be finite.', 'royal-draft-publisher' ), 422 );
			}
			return $value;
		}
		if ( is_string( $value ) ) {
			if ( mb_strlen( $value ) > 10000 ) {
				return self::error( 'rdp_invalid_meta_value', __( 'Meta string value must be 10,000 characters or fewer.', 'royal-draft-publisher' ), 422 );
			}
			$trimmed = trim( $value );
			if ( 1 === preg_match( '#^https?://#i', $trimmed ) && false === strpos( $trimmed, "\n" ) && false === strpos( $trimmed, "\r" ) ) {
				return esc_url_raw( $trimmed, array( 'http', 'https' ) );
			}
			return sanitize_textarea_field( $value );
		}
		if ( is_array( $value ) ) {
			if ( count( $value ) > 100 ) {
				return self::error( 'rdp_invalid_meta_value', __( 'Meta array value must contain 100 items or fewer.', 'royal-draft-publisher' ), 422 );
			}
			$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
			$out     = array();
			foreach ( $value as $k => $v ) {
				$clean_v = self::sanitize_meta_value( $v, $depth + 1 );
				if ( is_wp_error( $clean_v ) ) {
					return $clean_v;
				}
				if ( $is_list ) {
					$out[] = $clean_v;
				} else {
					if ( ! is_string( $k ) || ! self::is_valid_meta_key( $k ) ) {
						return self::error( 'rdp_invalid_meta_value', __( 'Meta object contains an invalid nested key.', 'royal-draft-publisher' ), 422 );
					}
					$out[ $k ] = $clean_v;
				}
			}
			return $out;
		}
		return self::error( 'rdp_invalid_meta_value', __( 'Meta values must be strings, numbers, booleans, arrays, or null.', 'royal-draft-publisher' ), 422 );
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
			$out[ $key ] = apply_filters( 'rdp_format_meta_value', $val, $key, (int) $post_id );
		}
		return $out;
	}

	private static function parse_meta_fields_param( $request, $settings, $post_id ) {
		$raw = $request->get_param( 'meta_fields' );
		if ( null === $raw ) {
			return null;
		}
		if ( ! is_array( $raw ) ) {
			return self::error( 'rdp_invalid_meta_fields', __( 'meta_fields must be a JSON object mapping allowed meta keys to values.', 'royal-draft-publisher' ), 422 );
		}
		if ( empty( $raw ) ) {
			return array();
		}
		// Reject sequential JSON lists such as ["foo", "bar"].
		if ( array_keys( $raw ) === range( 0, count( $raw ) - 1 ) ) {
			return self::error( 'rdp_invalid_meta_fields', __( 'meta_fields must be a JSON object mapping allowed meta keys to values.', 'royal-draft-publisher' ), 422 );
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
				'rdp_meta_key_not_allowed',
				__( 'One or more meta_fields keys are not allowed for writing in plugin settings.', 'royal-draft-publisher' ),
				422,
				array( 'rejected_keys' => array_values( $rejected ) )
			);
		}
		$sanitized = array();
		foreach ( $raw as $key => $value ) {
			$clean = self::sanitize_meta_value( $value );
			if ( is_wp_error( $clean ) ) {
				return self::error(
					$clean->get_error_code(),
					$clean->get_error_message(),
					422,
					array( 'meta_key' => $key )
				);
			}
			$sanitized[ $key ] = apply_filters( 'rdp_sanitize_meta_value', $clean, $key, $value, (int) $post_id );
		}
		return $sanitized;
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
			return self::error( 'rdp_invalid_post_date', __( 'post_date must use the Y-m-d H:i:s format in site time.', 'royal-draft-publisher' ), 422 );
		}
		$raw = trim( (string) $raw_param );
		if ( '' === $raw ) {
			if ( $allow_empty ) {
				return null;
			}
			return self::error( 'rdp_invalid_post_date', __( 'post_date must use the Y-m-d H:i:s format in site time.', 'royal-draft-publisher' ), 422 );
		}
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $raw, wp_timezone() );
		if ( ! $dt || $dt->format( 'Y-m-d H:i:s' ) !== $raw ) {
			return self::error( 'rdp_invalid_post_date', __( 'post_date must use the Y-m-d H:i:s format in site time.', 'royal-draft-publisher' ), 422 );
		}
		return $raw;
	}

	private static function validate_future_post_date( $post_date ) {
		if ( null === $post_date || '' === $post_date ) {
			return self::error( 'rdp_schedule_date_required', __( 'A future post_date is required to schedule a post, or enable schedule date automation in settings.', 'royal-draft-publisher' ), 422 );
		}
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $post_date, wp_timezone() );
		if ( ! $dt || $dt->format( 'Y-m-d H:i:s' ) !== $post_date ) {
			return self::error( 'rdp_invalid_post_date', __( 'post_date must use the Y-m-d H:i:s format in site time.', 'royal-draft-publisher' ), 422 );
		}
		// Require at least 120 seconds in the future so WordPress never auto-transitions 'future' to 'publish'.
		if ( $dt->getTimestamp() <= ( time() + 120 ) ) {
			return self::error( 'rdp_past_schedule_date', __( 'Scheduled post_date must be at least 2 minutes in the future so it cannot publish immediately.', 'royal-draft-publisher' ), 422 );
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
			return self::error( 'rdp_invalid_slug', __( 'Slug must be lowercase letters, numbers and single dashes only.', 'royal-draft-publisher' ), 422 );
		}
		return true;
	}

	public static function route_create_post( $request ) {
		$settings  = self::settings();
		$post_type = self::resolve_request_post_type( $request, $settings );
		if ( is_wp_error( $post_type ) ) {
			return $post_type;
		}
		$request_id = self::str_param( $request, 'client_request_id' );
		if ( ! self::valid_request_id( $request_id ) ) {
			return self::error( 'rdp_invalid_request_id', __( 'A client_request_id of 8-128 letters, numbers, dashes or underscores is required.', 'royal-draft-publisher' ), 422 );
		}
		$allowed_post_types = self::active_allowed_post_types( $settings );
		$existing           = self::find_by_request_id( $request_id, $allowed_post_types );
		if ( $existing ) {
			return self::ok( array( 'post' => self::post_summary( $existing ), 'idempotent' => true ) );
		}

		if ( empty( $settings['allow_create'] ) ) {
			return self::error(
				'rdp_create_disabled',
				__( 'Creating new items via the API is disabled in plugin settings.', 'royal-draft-publisher' ),
				403
			);
		}

		$allowed_statuses = self::active_allowed_statuses( $settings );
		$raw_status       = $request->get_param( 'status' );
		if ( null !== $raw_status ) {
			if ( ! is_string( $raw_status ) || ! in_array( $raw_status, $allowed_statuses, true ) ) {
				return self::error(
					'rdp_status_not_allowed',
					__( 'The requested post status is not permitted by the current plugin settings.', 'royal-draft-publisher' ),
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
				'rdp_invalid_author',
				sprintf(
					/* translators: %s: post type slug. */
					__( 'The configured post author does not have the required capabilities for the "%s" post type.', 'royal-draft-publisher' ),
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
			return self::error( 'rdp_invalid_title', __( 'A title of up to 300 characters is required.', 'royal-draft-publisher' ), 422 );
		}
		if ( '' === trim( $content ) || mb_strlen( $content ) > 500000 ) {
			return self::error( 'rdp_invalid_content', __( 'Content is required and must be under 500,000 characters.', 'royal-draft-publisher' ), 422 );
		}
		$slug_check = self::validate_slug( $slug );
		if ( is_wp_error( $slug_check ) ) {
			return $slug_check;
		}

		$conflicts = self::find_posts_by_slug( $slug, 0, $post_type );
		if ( $conflicts ) {
			self::log( 'create_draft', 'slug_conflict', $conflicts[0]->ID, $slug );
			return self::error(
				'rdp_slug_conflict',
				__( 'A post with this slug already exists.', 'royal-draft-publisher' ),
				409,
				array( 'existing_post' => self::post_summary( $conflicts[0] ) )
			);
		}

		$supports_categories = self::post_type_supports_taxonomy( $post_type, 'category' );
		$raw_categories      = $request->get_param( 'category_slugs' );
		$category_ids        = array();
		if ( $supports_categories ) {
			$category_ids = self::resolve_categories( $raw_categories );
			if ( is_wp_error( $category_ids ) ) {
				return $category_ids;
			}
		} elseif ( ( is_array( $raw_categories ) && ! empty( $raw_categories ) ) || ( null !== $raw_categories && ! is_array( $raw_categories ) ) ) {
			return self::error(
				'rdp_category_not_supported',
				sprintf(
					/* translators: %s: post type slug. */
					__( 'The "%s" post type does not support built-in categories.', 'royal-draft-publisher' ),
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
				'rdp_tags_not_supported',
				sprintf(
					/* translators: %s: post type slug. */
					__( 'The "%s" post type does not support built-in tags.', 'royal-draft-publisher' ),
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
		$featured_check = self::validate_featured_image( $featured_id, $slug );
		if ( is_wp_error( $featured_check ) ) {
			return $featured_check;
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
					'rdp_future_date_for_publish',
					__( 'Use status "future" when setting a future post_date more than 2 minutes ahead.', 'royal-draft-publisher' ),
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
			'post_content' => self::sanitize_content( $content ),
			'post_excerpt' => $excerpt,
		);
		if ( 'post' === $post_type && $supports_categories ) {
			$insert['post_category'] = $category_ids;
		}
		if ( null !== $post_date ) {
			$dt                      = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $post_date, wp_timezone() );
			$insert['post_date']     = $post_date;
			$insert['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $dt->getTimestamp() );
			$insert['edit_date']     = true;
		}

		$post_id = wp_insert_post( wp_slash( $insert ), true );

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return self::error( 'rdp_create_failed', __( 'The post could not be created.', 'royal-draft-publisher' ), 500 );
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
		update_post_meta( $post_id, '_rdp_client_request_id', $request_id );
		update_post_meta( $post_id, '_rdp_source', 'royal-draft-publisher' );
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

		self::log( $create_log_action, 'success', $post_id, $slug );
		return self::ok( array(
			'post'       => self::post_summary( get_post( $post_id ) ),
			'seo'        => $seo,
			'idempotent' => false,
		), 201 );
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
				'rdp_invalid_status',
				__( 'status must be one of: publish, draft, future, pending.', 'royal-draft-publisher' ),
				422,
				array( 'allowed_statuses' => $allowed_read_statuses )
			);
		}
		$raw_page = $request->get_param( 'page' );
		if ( null !== $raw_page && '' !== $raw_page && ( ! is_scalar( $raw_page ) || ! is_numeric( $raw_page ) ) ) {
			return self::error( 'rdp_invalid_pagination', __( 'page must be a positive integer.', 'royal-draft-publisher' ), 422 );
		}
		$page = ( null === $raw_page || '' === $raw_page ) ? 1 : max( 1, absint( $raw_page ) );

		$raw_per_page = $request->get_param( 'per_page' );
		if ( null !== $raw_per_page && '' !== $raw_per_page && ( ! is_scalar( $raw_per_page ) || ! is_numeric( $raw_per_page ) ) ) {
			return self::error( 'rdp_invalid_pagination', __( 'per_page must be an integer between 1 and 200.', 'royal-draft-publisher' ), 422 );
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
			return self::error( 'rdp_post_not_found', __( 'Post not found.', 'royal-draft-publisher' ), 404 );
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
				'rdp_edit_disabled',
				__( 'Editing existing items via the API is disabled in plugin settings.', 'royal-draft-publisher' ),
				403
			);
		}
		$allowed_statuses     = self::active_allowed_statuses( $settings );
		$allow_edit_published = ! empty( $settings['allow_edit_published'] );

		$post = get_post( absint( $request['id'] ) );
		if ( ! $post || ! in_array( $post->post_type, $allowed_post_types, true ) ) {
			return self::error( 'rdp_post_not_found', __( 'Post not found.', 'royal-draft-publisher' ), 404 );
		}
		$post_type     = $post->post_type;
		$req_post_type = $request->get_param( 'post_type' );
		if ( null !== $req_post_type ) {
			$req_slug = is_string( $req_post_type ) ? sanitize_key( $req_post_type ) : '';
			if ( '' === $req_slug || $req_slug !== $req_post_type || $req_slug !== $post_type ) {
				return self::error(
					'rdp_post_type_mismatch',
					__( 'Changing an existing item\'s post_type is not allowed.', 'royal-draft-publisher' ),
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
					'rdp_published_edit_disabled',
					__( 'Editing already-published items is disabled in plugin settings.', 'royal-draft-publisher' ),
					409,
					array(
						'current_status'   => $post->post_status,
						'allowed_statuses' => $allowed_statuses,
					)
				);
			}
		} elseif ( ! in_array( $post->post_status, $allowed_statuses, true ) ) {
			return self::error(
				'rdp_not_draft',
				__( 'This post status cannot be updated under the current plugin settings.', 'royal-draft-publisher' ),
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
					'rdp_status_not_allowed',
					__( 'The requested post status is not permitted by the current plugin settings.', 'royal-draft-publisher' ),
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
				'rdp_invalid_author',
				sprintf(
					/* translators: %s: post type slug. */
					__( 'The configured post author does not have the required capabilities for the "%s" post type.', 'royal-draft-publisher' ),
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
				return self::error( 'rdp_invalid_title', __( 'Title must be 1-300 characters.', 'royal-draft-publisher' ), 422 );
			}
			$update['post_title'] = $title;
			$has_work             = true;
			$has_non_meta         = true;
		}
		if ( null !== $request->get_param( 'content' ) ) {
			$content = self::str_param( $request, 'content' );
			if ( '' === trim( $content ) || mb_strlen( $content ) > 500000 ) {
				return self::error( 'rdp_invalid_content', __( 'Content must be non-empty and under 500,000 characters.', 'royal-draft-publisher' ), 422 );
			}
			$update['post_content'] = self::sanitize_content( $content );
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
					'rdp_slug_conflict',
					__( 'A post with this slug already exists.', 'royal-draft-publisher' ),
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
				$category_ids = self::resolve_categories( $raw_categories );
				if ( is_wp_error( $category_ids ) ) {
					return $category_ids;
				}
				$has_work     = true;
				$has_non_meta = true;
			} elseif ( ( is_array( $raw_categories ) && ! empty( $raw_categories ) ) || ! is_array( $raw_categories ) ) {
				return self::error(
					'rdp_category_not_supported',
					sprintf(
						/* translators: %s: post type slug. */
						__( 'The "%s" post type does not support built-in categories.', 'royal-draft-publisher' ),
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
			$featured_check = self::validate_featured_image( $final_featured, $final_slug );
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
					'rdp_future_date_for_publish',
					__( 'Use status "future" when setting a future post_date more than 2 minutes ahead.', 'royal-draft-publisher' ),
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
					'rdp_tags_not_supported',
					sprintf(
						/* translators: %s: post type slug. */
						__( 'The "%s" post type does not support built-in tags.', 'royal-draft-publisher' ),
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
		$meta_updates = self::parse_meta_fields_param( $request, $settings, $post->ID );
		if ( is_wp_error( $meta_updates ) ) {
			return $meta_updates;
		}
		if ( is_array( $meta_updates ) && ! empty( $meta_updates ) ) {
			$has_work = true;
		}
		if ( ! $has_work ) {
			return self::error( 'rdp_nothing_to_update', __( 'No updatable fields were provided.', 'royal-draft-publisher' ), 422 );
		}

		if ( $has_non_meta ) {
			$result = wp_update_post( wp_slash( $update ), true );
			if ( is_wp_error( $result ) || ! $result ) {
				return self::error( 'rdp_update_failed', __( 'The post could not be updated.', 'royal-draft-publisher' ), 500 );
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

		$meta_updated_keys = array();
		if ( is_array( $meta_updates ) && ! empty( $meta_updates ) ) {
			foreach ( $meta_updates as $meta_key => $meta_val ) {
				update_post_meta( $post->ID, $meta_key, wp_slash( $meta_val ) );
				$meta_updated_keys[] = $meta_key;
			}
		}

		self::log( $update_log_action, 'success', $post->ID, $final_slug );
		$response = array(
			'post' => self::post_summary( get_post( $post->ID ) ),
			'seo'  => $seo,
		);
		if ( is_array( $meta_updates ) ) {
			$response['meta_updated']  = $meta_updated_keys;
			$response['rejected_keys'] = array();
		}
		return self::ok( $response );
	}

	/* ---------------------------------------------------------------------
	 * Logging (never stores the key or post content)
	 * ------------------------------------------------------------------- */

	private static function log( $action, $result, $object_id, $slug ) {
		$log = get_option( RDP_LOG_OPTION, array() );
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
		update_option( RDP_LOG_OPTION, array_slice( $log, 0, 50 ), false );
	}
}

register_activation_hook( __FILE__, array( 'Royal_Draft_Publisher', 'activate' ) );
Royal_Draft_Publisher::init();
