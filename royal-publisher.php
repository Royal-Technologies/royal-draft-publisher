<?php
/**
 * Plugin Name:       Royal Publisher
 * Plugin URI:        https://github.com/Royal-Technologies/royal-publisher
 * Update URI:        https://github.com/Royal-Technologies/royal-publisher
 * Description:       Private REST API for creating and editing WordPress posts (draft, scheduled, or published when enabled) and uploading featured images with a scoped API key. No delete endpoint.
 * Version:           26.12.27.7
 * Author:            Royal Technologies
 * Author URI:        https://www.royaltechbd.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       royal-publisher
 * Requires at least: 6.0
 * Requires PHP:      7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RPUB_VERSION', '26.12.27.7' );
define( 'RPUB_FILE', __FILE__ );
define( 'RPUB_OPTION', 'rpub_settings' );
define( 'RPUB_LOG_OPTION', 'rpub_log' );
define( 'RPUB_NAMESPACE', 'royal-publisher/v1' );
define( 'RPUB_PATH', __DIR__ . '/' );
define( 'RPUB_URL', function_exists( 'plugin_dir_url' ) ? plugin_dir_url( __FILE__ ) : '' );
define( 'RPUB_UPDATE_JSON_URL', 'https://raw.githubusercontent.com/Royal-Technologies/royal-publisher/main/royal-publisher.json' );

if ( file_exists( RPUB_PATH . 'includes/updater.php' ) ) {
	require_once RPUB_PATH . 'includes/updater.php';
}

require_once RPUB_PATH . 'includes/trait-settings.php';
require_once RPUB_PATH . 'includes/trait-admin-page.php';
require_once RPUB_PATH . 'includes/trait-admin-actions.php';
require_once RPUB_PATH . 'includes/trait-auth.php';
require_once RPUB_PATH . 'includes/trait-routes.php';
require_once RPUB_PATH . 'includes/trait-content.php';
require_once RPUB_PATH . 'includes/trait-posts.php';
require_once RPUB_PATH . 'includes/trait-site-tools.php';

final class Royal_Publisher {

	use Royal_Publisher_Settings;
	use Royal_Publisher_Admin_Page;
	use Royal_Publisher_Admin_Actions;
	use Royal_Publisher_Auth;
	use Royal_Publisher_Routes;
	use Royal_Publisher_Content;
	use Royal_Publisher_Posts;
	use Royal_Publisher_Site_Tools;

	/**
	 * Per-request authentication memoization so rest_send_allow_header()
	 * does not count a single REST request multiple times against limits.
	 *
	 * @var array<int, array{request: object, sig: string, result: bool|WP_Error}>
	 */
	private static $auth_cache = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'init_updater' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_public_api_docs' ), 0 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_rpub_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_rpub_generate_key', array( __CLASS__, 'handle_generate_key' ) );
		add_action( 'admin_post_rpub_revoke_key', array( __CLASS__, 'handle_revoke_key' ) );
		add_action( 'admin_post_rpub_clear_log', array( __CLASS__, 'handle_clear_log' ) );
		add_action( 'admin_post_rpub_reset_rate_limit', array( __CLASS__, 'handle_reset_rate_limit' ) );
		add_action( 'wp_ajax_rpub_save_settings', array( __CLASS__, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_rpub_generate_key', array( __CLASS__, 'ajax_generate_key' ) );
		add_action( 'wp_ajax_rpub_revoke_key', array( __CLASS__, 'ajax_revoke_key' ) );
		add_action( 'wp_ajax_rpub_clear_log', array( __CLASS__, 'ajax_clear_log' ) );
		add_action( 'wp_ajax_rpub_reset_rate_limit', array( __CLASS__, 'ajax_reset_rate_limit' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'settings_link' ) );
	}

	public static function init_updater() {
		if ( class_exists( 'Royal_Publisher_Updater' ) ) {
			new Royal_Publisher_Updater( RPUB_FILE, RPUB_UPDATE_JSON_URL );
		}
	}

	public static function activate() {
		$settings = self::settings();
		if ( empty( $settings['author_id'] ) ) {
			$settings['author_id'] = get_current_user_id();
			self::save_settings( $settings );
		}
		if ( false === get_option( RPUB_LOG_OPTION, false ) ) {
			add_option( RPUB_LOG_OPTION, array(), '', false );
		}
	}
}

register_activation_hook( __FILE__, array( 'Royal_Publisher', 'activate' ) );
Royal_Publisher::init();
