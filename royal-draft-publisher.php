<?php
/**
 * Plugin Name:       Royal Draft Publisher
 * Plugin URI:        https://github.com/Royal-Technologies/royal-draft-publisher
 * Update URI:        https://github.com/Royal-Technologies/royal-draft-publisher
 * Description:       Private REST API for creating and editing WordPress posts (draft, scheduled, or published when enabled) and uploading featured images with a scoped API key. No delete endpoint.
 * Version:           26.12.27.2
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

define( 'RDP_VERSION', '26.12.27.2' );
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

require_once RDP_PATH . 'includes/trait-settings.php';
require_once RDP_PATH . 'includes/trait-admin-page.php';
require_once RDP_PATH . 'includes/trait-admin-actions.php';
require_once RDP_PATH . 'includes/trait-auth.php';
require_once RDP_PATH . 'includes/trait-routes.php';
require_once RDP_PATH . 'includes/trait-content.php';
require_once RDP_PATH . 'includes/trait-posts.php';

final class Royal_Draft_Publisher {

	use Royal_Draft_Publisher_Settings;
	use Royal_Draft_Publisher_Admin_Page;
	use Royal_Draft_Publisher_Admin_Actions;
	use Royal_Draft_Publisher_Auth;
	use Royal_Draft_Publisher_Routes;
	use Royal_Draft_Publisher_Content;
	use Royal_Draft_Publisher_Posts;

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
}

register_activation_hook( __FILE__, array( 'Royal_Draft_Publisher', 'activate' ) );
Royal_Draft_Publisher::init();
