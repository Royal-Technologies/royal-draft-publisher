<?php
/**
 * Admin menu, assets, dashboard/activity/settings tab renderers.
 *
 * @package RoyalDraftPublisher
 */

defined( 'ABSPATH' ) || exit;

trait Royal_Draft_Publisher_Admin_Page {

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
			'norawcap'     => __( 'Raw HTML/style/script mode requires an author user with the unfiltered_html capability (an Administrator on single sites).', 'royal-draft-publisher' ),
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
					'taxDescMixed'             => __( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories and tags are required/allowed per post type support.', 'royal-draft-publisher' ),
					'rejectedMetaPrefix'       => __( 'Skipped meta keys (not saved):', 'royal-draft-publisher' ),
					'rejectedReasonBlocked'    => __( 'protected/blocked', 'royal-draft-publisher' ),
					'rejectedReasonInvalid'    => __( 'invalid format', 'royal-draft-publisher' ),
					'rejectedPageTemplateHint' => __( 'To set templates such as elementor_canvas securely, enable "Allow setting page template" below and send the "page_template" field instead of "_wp_page_template".', 'royal-draft-publisher' ),
					'savedWithRejectedMeta'    => __( 'Settings saved, but some meta keys were skipped.', 'royal-draft-publisher' ),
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
				'meta_max_length'         => self::sanitize_meta_max_length( $settings['meta_max_length'] ),
				'auto_create_terms'       => ! empty( $settings['auto_create_terms'] ),
				'allow_raw_html'          => ! empty( $settings['allow_raw_html'] ),
				'relax_featured_filename' => ! empty( $settings['relax_featured_filename'] ),
				'allow_page_template'     => ! empty( $settings['allow_page_template'] ),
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
			'create_term'      => __( 'Create Term', 'royal-draft-publisher' ),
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
		$meta_max_length      = self::sanitize_meta_max_length( $settings['meta_max_length'] );
		$auto_create_terms    = ! empty( $settings['auto_create_terms'] );
		$allow_raw_html       = ! empty( $settings['allow_raw_html'] );
		$relax_featured       = ! empty( $settings['relax_featured_filename'] );
		$allow_page_template  = ! empty( $settings['allow_page_template'] );
		$rejected_meta_key_id = 'rdp_rejected_meta_' . get_current_user_id();
		$stored_rejected_meta = get_transient( $rejected_meta_key_id );
		$rejected_meta_notice = is_array( $stored_rejected_meta ) ? $stored_rejected_meta : array();
		if ( ! empty( $rejected_meta_notice ) ) {
			delete_transient( $rejected_meta_key_id );
		}
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only tab selection.
		if ( ! in_array( $active_tab, array( 'dashboard', 'settings', 'activity', 'about' ), true ) ) {
			$active_tab = 'dashboard';
		}
		$dashboard_tab_url = admin_url( 'options-general.php?page=royal-draft-publisher' );
		$settings_tab_url  = admin_url( 'options-general.php?page=royal-draft-publisher&tab=settings' );
		$activity_tab_url  = admin_url( 'options-general.php?page=royal-draft-publisher&tab=activity' );
		$about_tab_url     = admin_url( 'options-general.php?page=royal-draft-publisher&tab=about' );
		$warn_notices      = array( 'badposttype', 'badstatus', 'nopermission', 'noauthor', 'nopublishcap', 'badschedule', 'nokey', 'norawcap' );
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
								<?php
								$rejected_text_parts = array();
								$rejected_has_tpl    = false;
								foreach ( $rejected_meta_notice as $rej_item ) {
									if ( ! is_array( $rej_item ) || empty( $rej_item['key'] ) ) {
										continue;
									}
									$rej_key    = (string) $rej_item['key'];
									$rej_reason = ( isset( $rej_item['reason'] ) && 'blocked' === $rej_item['reason'] )
										? __( 'protected/blocked', 'royal-draft-publisher' )
										: __( 'invalid format', 'royal-draft-publisher' );
									$rejected_text_parts[] = $rej_key . ' (' . $rej_reason . ')';
									if ( '_wp_page_template' === $rej_key ) {
										$rejected_has_tpl = true;
									}
								}
								$rejected_message = '';
								if ( ! empty( $rejected_text_parts ) ) {
									$rejected_message = __( 'Skipped meta keys (not saved):', 'royal-draft-publisher' ) . ' ' . implode( ', ', $rejected_text_parts ) . '.';
									if ( $rejected_has_tpl ) {
										$rejected_message .= ' ' . __( 'To set templates such as elementor_canvas securely, enable "Allow setting page template" below and send the "page_template" field instead of "_wp_page_template".', 'royal-draft-publisher' );
									}
								}
								?>
								<div id="rdp-rejected-meta-warn" class="rdp-admin-warn" <?php echo '' === $rejected_message ? 'hidden' : ''; ?>>
									<span>&#9888;</span>
									<span id="rdp-rejected-meta-text"><?php echo esc_html( $rejected_message ); ?></span>
								</div>
							</div>

							<div class="rdp-field">
								<label class="rdp-field-label"><?php esc_html_e( 'Advanced & trusted API options', 'royal-draft-publisher' ); ?></label>
								<div class="rdp-field-row" style="margin-bottom: 12px;">
									<div>
										<label class="rdp-sub-label" for="rdp-meta-max-length"><?php esc_html_e( 'Max meta string length', 'royal-draft-publisher' ); ?></label>
										<div class="rdp-input-group">
											<input id="rdp-meta-max-length" type="number" name="meta_max_length" min="1000" max="200000" step="1000" value="<?php echo esc_attr( (int) $meta_max_length ); ?>" />
											<span class="rdp-input-suffix"><?php esc_html_e( 'chars', 'royal-draft-publisher' ); ?></span>
										</div>
										<p class="rdp-field-desc"><?php esc_html_e( '1,000–200,000 characters per meta value (default 10,000). Increase to 200,000 for large JSON such as _elementor_data.', 'royal-draft-publisher' ); ?></p>
									</div>
								</div>
								<div class="rdp-taxonomy-box">
									<div class="rdp-taxonomy-list">
										<label class="rdp-taxonomy-item" for="rdp-auto-create-terms">
											<input id="rdp-auto-create-terms" type="checkbox" name="auto_create_terms" value="1" <?php checked( $auto_create_terms ); ?> />
											<span class="rdp-taxonomy-meta">
												<span class="rdp-taxonomy-name"><?php esc_html_e( 'Allow creating new categories & taxonomy terms', 'royal-draft-publisher' ); ?></span>
												<span class="rdp-taxonomy-sub"><code>POST /terms</code> &middot; <?php esc_html_e( 'Enables creating terms via API and auto-creating missing category/allowed taxonomy slugs on post create/update', 'royal-draft-publisher' ); ?></span>
											</span>
										</label>
										<label class="rdp-taxonomy-item" for="rdp-relax-featured-filename">
											<input id="rdp-relax-featured-filename" type="checkbox" name="relax_featured_filename" value="1" <?php checked( $relax_featured ); ?> />
											<span class="rdp-taxonomy-meta">
												<span class="rdp-taxonomy-name"><?php esc_html_e( 'Relax featured image filename check', 'royal-draft-publisher' ); ?></span>
												<span class="rdp-taxonomy-sub"><?php esc_html_e( 'When enabled, featured images no longer need to match the post slug exactly. MIME validation and duplicate filename conflicts remain enforced.', 'royal-draft-publisher' ); ?></span>
											</span>
										</label>
										<label class="rdp-taxonomy-item" for="rdp-allow-page-template">
											<input id="rdp-allow-page-template" type="checkbox" name="allow_page_template" value="1" <?php checked( $allow_page_template ); ?> />
											<span class="rdp-taxonomy-meta">
												<span class="rdp-taxonomy-name"><?php esc_html_e( 'Allow setting page template', 'royal-draft-publisher' ); ?></span>
												<span class="rdp-taxonomy-sub"><code>page_template</code> &middot; <?php esc_html_e( 'Lets API requests read and set registered page templates (such as elementor_canvas or elementor_header_footer) using WordPress core validation. _wp_page_template remains blocked in raw meta_fields.', 'royal-draft-publisher' ); ?></span>
											</span>
										</label>
										<label class="rdp-taxonomy-item" for="rdp-allow-raw-html">
											<input id="rdp-allow-raw-html" type="checkbox" name="allow_raw_html" value="1" <?php checked( $allow_raw_html ); ?> />
											<span class="rdp-taxonomy-meta">
												<span class="rdp-taxonomy-name">
													<?php esc_html_e( 'Allow raw HTML, <style> & <script> in content/meta', 'royal-draft-publisher' ); ?>
													<span class="rdp-type-badge rdp-type-badge--warn"><?php esc_html_e( 'Trusted', 'royal-draft-publisher' ); ?></span>
												</span>
												<span class="rdp-taxonomy-sub"><?php esc_html_e( 'Bypasses wp_kses_post() and preserves raw HTML/CSS/JS inside content and whitelisted meta strings. Requires an author with unfiltered_html.', 'royal-draft-publisher' ); ?></span>
											</span>
										</label>
									</div>
								</div>
								<div id="rdp-raw-html-warn" class="rdp-admin-warn" <?php echo $allow_raw_html ? '' : 'hidden'; ?>>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'Raw HTML/style/script mode is enabled. Only use this with a strictly trusted API key and an Administrator author (unfiltered_html).', 'royal-draft-publisher' ); ?></span>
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
}
