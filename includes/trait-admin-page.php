<?php
/**
 * Admin menu, assets, dashboard/activity/settings tab renderers.
 *
 * @package RoyalPublisher
 */

defined( 'ABSPATH' ) || exit;

trait Royal_Publisher_Admin_Page {

	public static function settings_link( $links ) {
		$dashboard_url = admin_url( 'options-general.php?page=royal-publisher' );
		$settings_url  = admin_url( 'options-general.php?page=royal-publisher&tab=settings' );
		$about_url     = admin_url( 'options-general.php?page=royal-publisher&tab=about' );
		array_unshift(
			$links,
			'<a href="' . esc_url( $dashboard_url ) . '">' . esc_html__( 'Dashboard', 'royal-publisher' ) . '</a>',
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'royal-publisher' ) . '</a>'
		);
		$links[] = '<a href="' . esc_url( $about_url ) . '">' . esc_html__( 'About', 'royal-publisher' ) . '</a>';
		return $links;
	}

	public static function admin_menu() {
		add_options_page(
			__( 'Royal Publisher', 'royal-publisher' ),
			__( 'Royal Publisher', 'royal-publisher' ),
			'manage_options',
			'royal-publisher',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	private static function notice_text( $code ) {
		$notices = array(
			'saved'        => __( 'Settings saved.', 'royal-publisher' ),
			'revoked'      => __( 'Previous API key deleted. API access is now stopped.', 'royal-publisher' ),
			'cleared'      => __( 'Recent API activity log cleared.', 'royal-publisher' ),
			'limitreset'   => __( 'Hourly API request counter reset to 0.', 'royal-publisher' ),
			'nokey'        => __( 'Generate an API key first before resetting the hourly counter.', 'royal-publisher' ),
			'badposttype'  => __( 'Select at least one valid post type registered on this site.', 'royal-publisher' ),
			'badstatus'    => __( 'Select at least one allowed post status (Draft, Schedule, or Publish).', 'royal-publisher' ),
			'nopermission' => __( 'Enable at least one API action (Create new items or Edit existing items).', 'royal-publisher' ),
			'noauthor'     => __( 'Choose a valid author user with permission to edit all selected post types.', 'royal-publisher' ),
			'nopublishcap' => __( 'The selected author must have permission to publish/schedule all selected post types when Schedule, Publish, or Edit Published is enabled.', 'royal-publisher' ),
			'badschedule'  => __( 'Enter a valid first schedule date (YYYY-MM-DD) and time when schedule date automation is enabled.', 'royal-publisher' ),
			'norawcap'     => __( 'Raw HTML/style/script mode requires an author user with the unfiltered_html capability (an Administrator on single sites).', 'royal-publisher' ),
		);
		return isset( $notices[ $code ] ) ? $notices[ $code ] : '';
	}

	public static function enqueue_assets( $hook ) {
		if ( 'settings_page_royal-publisher' !== $hook ) {
			return;
		}
		$settings = self::settings();

		wp_enqueue_style(
			'rpub-sweetalert2',
			RPUB_URL . 'assets/vendor/sweetalert2/sweetalert2.min.css',
			array(),
			'11.26.25'
		);
		wp_enqueue_script(
			'rpub-sweetalert2',
			RPUB_URL . 'assets/vendor/sweetalert2/sweetalert2.min.js',
			array(),
			'11.26.25',
			true
		);

		$css_ver = file_exists( RPUB_PATH . 'assets/css/admin.css' ) ? (string) filemtime( RPUB_PATH . 'assets/css/admin.css' ) : RPUB_VERSION;
		$js_ver  = file_exists( RPUB_PATH . 'assets/js/admin.js' ) ? (string) filemtime( RPUB_PATH . 'assets/js/admin.js' ) : RPUB_VERSION;

		wp_enqueue_style(
			'rpub-admin',
			RPUB_URL . 'assets/css/admin.css',
			array( 'rpub-sweetalert2' ),
			$css_ver
		);
		wp_enqueue_script(
			'rpub-admin',
			RPUB_URL . 'assets/js/admin.js',
			array( 'rpub-sweetalert2' ),
			$js_ver,
			true
		);

		wp_localize_script(
			'rpub-admin',
			'rpubAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'rpub_admin_nonce' ),
				'hasKey'    => ! empty( $settings['key_hash'] ),
				'postTypes' => self::post_types_ui_map(),
				'i18n'      => array(
					'statusActive'       => __( 'API Active', 'royal-publisher' ),
					'statusInactive'     => __( 'API Inactive', 'royal-publisher' ),
					'generateKeyLabel'   => __( 'Generate API key', 'royal-publisher' ),
					'rotateKeyLabel'     => __( 'Rotate API key', 'royal-publisher' ),
					'activeKeyBadge'     => __( 'Active Key', 'royal-publisher' ),
					'noKeyBadge'         => __( 'No Key', 'royal-publisher' ),
					'noKeyText'          => __( 'No API key generated yet. Click Generate API key below to create one.', 'royal-publisher' ),
					'createdPrefix'      => __( 'Created:', 'royal-publisher' ),
					'hashedNote'         => __( 'SHA-256 hashed', 'royal-publisher' ),
					'saving'             => __( 'Saving...', 'royal-publisher' ),
					'generating'         => __( 'Generating...', 'royal-publisher' ),
					'revoking'           => __( 'Deleting...', 'royal-publisher' ),
					'clearingLog'          => __( 'Clearing...', 'royal-publisher' ),
					'resettingLimit'       => __( 'Resetting...', 'royal-publisher' ),
					'saved'                => __( 'Settings saved.', 'royal-publisher' ),
					'revoked'              => __( 'Previous API key deleted. API access stopped.', 'royal-publisher' ),
					'logCleared'           => __( 'Activity log cleared.', 'royal-publisher' ),
					'limitReset'           => __( 'Hourly API request counter reset to 0.', 'royal-publisher' ),
					'baseCopied'         => __( 'API base URL copied.', 'royal-publisher' ),
					'errorTitle'         => __( 'Could not complete action', 'royal-publisher' ),
					'requestFailed'      => __( 'Something went wrong. Please try again.', 'royal-publisher' ),
					'keyModalTitle'      => __( 'Your API Key is Ready', 'royal-publisher' ),
					'keyModalNotice'     => __( 'Copy this key now and paste it into the secure connect page. It will never be shown again, and only a SHA-256 hash is stored on this site.', 'royal-publisher' ),
					'keyModalConfirm'    => __( "I've copied and saved it", 'royal-publisher' ),
					'copyKey'            => __( 'Copy Key', 'royal-publisher' ),
					'copied'             => __( 'Copied!', 'royal-publisher' ),
					'apiBaseLabel'       => __( 'API Base:', 'royal-publisher' ),
					'rotateConfirmTitle' => __( 'Rotate API Key?', 'royal-publisher' ),
					'rotateConfirmText'  => __( 'Generating a new key immediately deletes and invalidates the previous key. Any connected tool using the old key will stop working.', 'royal-publisher' ),
					'rotateProgressText' => __( 'Invalidating previous key and generating a new secure API key...', 'royal-publisher' ),
					'rotateConfirmBtn'   => __( 'Yes, generate new key', 'royal-publisher' ),
					'generatingKeyTitle' => __( 'Generating API Key...', 'royal-publisher' ),
					'generatingKeyText'  => __( 'Creating a new 192-bit API key and storing its SHA-256 hash...', 'royal-publisher' ),
					'revokeConfirmTitle' => __( 'Delete API Key?', 'royal-publisher' ),
					'revokeConfirmText'  => __( 'This permanently deletes the existing API key and stops all API access immediately.', 'royal-publisher' ),
					'revokeProgressText' => __( 'Deleting API key hash and stopping API access...', 'royal-publisher' ),
					'revokeConfirmBtn'   => __( 'Yes, delete key', 'royal-publisher' ),
					'revokeDoneTitle'    => __( 'API Key Deleted', 'royal-publisher' ),
					'revokeDoneText'     => __( 'The previous API key has been permanently deleted and API access is now stopped.', 'royal-publisher' ),
					'clearLogConfirmTitle' => __( 'Clear Activity Log?', 'royal-publisher' ),
					'clearLogConfirmText'  => __( 'This removes the stored recent API activity history from this page.', 'royal-publisher' ),
					'clearLogProgressText' => __( 'Clearing stored API activity log...', 'royal-publisher' ),
					'clearLogConfirmBtn'   => __( 'Yes, clear log', 'royal-publisher' ),
					'clearLogDoneTitle'    => __( 'Activity Log Cleared', 'royal-publisher' ),
					'clearLogDoneText'     => __( 'Recent API activity history has been cleared.', 'royal-publisher' ),
					'resetLimitConfirmTitle' => __( 'Reset Hourly Counter?', 'royal-publisher' ),
					'resetLimitConfirmText'  => __( 'This resets the active API key request count for the current UTC hour back to 0. Per-IP failed-login locks are not affected.', 'royal-publisher' ),
					'resetLimitProgressText' => __( 'Resetting current-hour API request counter...', 'royal-publisher' ),
					'resetLimitConfirmBtn'   => __( 'Yes, reset counter', 'royal-publisher' ),
					'resetLimitDoneTitle'    => __( 'Hourly Counter Reset', 'royal-publisher' ),
					'resetLimitDoneText'     => __( 'The current UTC hour request counter is now 0.', 'royal-publisher' ),
					'rateLimitChipFormat'    => __( '%d req / hour', 'royal-publisher' ),
					'rateUsageFormat'        => __( 'Used this hour: %1$d / %2$d (resets in %3$d min)', 'royal-publisher' ),
					'rateUsageReachedFormat' => __( 'Used this hour: %1$d / %2$d — Limit reached (resets in %3$d min)', 'royal-publisher' ),
					'ok'                   => __( 'OK', 'royal-publisher' ),
					'cancel'               => __( 'Cancel', 'royal-publisher' ),
					'modeDraft'            => __( 'Draft-Only', 'royal-publisher' ),
					'modeFuture'           => __( 'Schedule-Only', 'royal-publisher' ),
					'modePublish'          => __( 'Publish-Only', 'royal-publisher' ),
					'modeBoth'             => __( 'Draft & Schedule', 'royal-publisher' ),
					'modeDraftPublish'     => __( 'Draft & Publish', 'royal-publisher' ),
					'modeSchedulePublish'  => __( 'Schedule & Publish', 'royal-publisher' ),
					'modeAll'              => __( 'Draft, Schedule & Publish', 'royal-publisher' ),
					'statusDraftLabel'     => __( 'Draft', 'royal-publisher' ),
					'statusFutureLabel'    => __( 'Schedule', 'royal-publisher' ),
					'statusPublishLabel'   => __( 'Publish', 'royal-publisher' ),
					'needOneStatus'        => __( 'Select at least one allowed post status before saving.', 'royal-publisher' ),
					'needOneAction'        => __( 'Enable at least Create new items or Edit existing items before saving.', 'royal-publisher' ),
					'nextSlotPrefix'       => __( 'Next post will get:', 'royal-publisher' ),
					'noScheduleDate'       => __( 'Set a first schedule date to preview the next slot.', 'royal-publisher' ),
					'pastScheduleWarn'     => __( 'The selected date and time is in the past. Scheduled posts require a date at least 2 minutes in the future.', 'royal-publisher' ),
					'noCustomTaxonomies'   => __( 'No additional taxonomies are registered for the selected post type(s) on this site.', 'royal-publisher' ),
					'termSingular'         => __( '%d term', 'royal-publisher' ),
					'termPlural'           => __( '%d terms', 'royal-publisher' ),
					'needOnePostType'      => __( 'Select at least one post type before saving.', 'royal-publisher' ),
					'authorEditWarnFormat' => __( 'This user lacks permission to edit/create items for: %s.', 'royal-publisher' ),
					'authorPubWarnFormat'  => __( 'This user lacks permission to publish/schedule items for: %s.', 'royal-publisher' ),
					'kpiMultiFormat'       => __( '%1$s +%2$d', 'royal-publisher' ),
					'selectedCountFormat'  => __( '%d selected', 'royal-publisher' ),
					'noMatchPostTypes'     => __( 'No post types match your filter.', 'royal-publisher' ),
					'permCreate'           => __( 'Create', 'royal-publisher' ),
					'permEdit'             => __( 'Edit', 'royal-publisher' ),
					'permEditPublished'    => __( 'Edit Live', 'royal-publisher' ),
					'permNone'             => __( 'None', 'royal-publisher' ),
					'defaultTag'           => __( 'default', 'royal-publisher' ),
					'taxDescDefault'       => __( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Categories and tags remain separately managed.', 'royal-publisher' ),
					'taxDescNoCatTags'     => __( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories and tags are not registered for the selected post type(s), so they are optional.', 'royal-publisher' ),
					'taxDescNoCat'         => __( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories are not registered for the selected post type(s), so category_slugs is optional.', 'royal-publisher' ),
					'taxDescNoTags'        => __( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in tags are not registered for the selected post type(s), so tags is optional.', 'royal-publisher' ),
					'taxDescMixed'             => __( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories and tags are required/allowed per post type support.', 'royal-publisher' ),
					'rejectedMetaPrefix'       => __( 'Skipped meta keys (not saved):', 'royal-publisher' ),
					'rejectedReasonBlocked'    => __( 'protected/blocked', 'royal-publisher' ),
					'rejectedReasonInvalid'    => __( 'invalid format', 'royal-publisher' ),
					'rejectedPageTemplateHint' => __( 'To set templates such as elementor_canvas securely, enable "Allow setting page template" below and send the "page_template" field instead of "_wp_page_template".', 'royal-publisher' ),
					'savedWithRejectedMeta'    => __( 'Settings saved, but some meta keys were skipped.', 'royal-publisher' ),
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
		return __( 'None detected', 'royal-publisher' );
	}

	private static function log_entries() {
		$log = get_option( RPUB_LOG_OPTION, array() );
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
				'relax_featured_filename'    => ! empty( $settings['relax_featured_filename'] ),
				'allow_page_template'        => ! empty( $settings['allow_page_template'] ),
				'allow_menu_management'      => ! empty( $settings['allow_menu_management'] ),
				'allow_taxonomy_management'  => ! empty( $settings['allow_taxonomy_management'] ),
				'allowed_managed_taxonomies' => self::active_allowed_managed_taxonomies( $settings ),
				'allow_elementor_discovery'  => ! empty( $settings['allow_elementor_discovery'] ),
				'api_base'                   => rest_url( RPUB_NAMESPACE ),
				'log'                    => array_slice( self::log_entries(), 0, 50 ),
			),
			$extra
		);
	}

	private static function action_label( $action ) {
		$labels = array(
			'create_draft'     => __( 'Create Draft', 'royal-publisher' ),
			'create_scheduled' => __( 'Create Scheduled', 'royal-publisher' ),
			'create_published' => __( 'Create Published', 'royal-publisher' ),
			'update_draft'     => __( 'Update Draft', 'royal-publisher' ),
			'update_scheduled' => __( 'Update Scheduled', 'royal-publisher' ),
			'update_published' => __( 'Update Published', 'royal-publisher' ),
			'upload_media'     => __( 'Upload Media', 'royal-publisher' ),
			'create_term'      => __( 'Create Term', 'royal-publisher' ),
			'create_menu_item' => __( 'Create Menu Item', 'royal-publisher' ),
			'update_menu_item' => __( 'Update Menu Item', 'royal-publisher' ),
			'delete_menu_item' => __( 'Delete Menu Item', 'royal-publisher' ),
			'list_items'       => __( 'List Items', 'royal-publisher' ),
			'generate_key'     => __( 'Generate Key', 'royal-publisher' ),
			'revoke_key'       => __( 'Delete Key', 'royal-publisher' ),
			'reset_rate_limit' => __( 'Reset Quota', 'royal-publisher' ),
			'auth'             => __( 'Auth Failure', 'royal-publisher' ),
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
		$author_name  = $author_obj ? $author_obj->display_name : __( 'Not set', 'royal-publisher' );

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
		<div class="rpub-dash-stats">
			<div class="rpub-stat-card">
				<div class="rpub-stat-top">
					<span class="rpub-stat-label"><?php esc_html_e( 'API Status', 'royal-publisher' ); ?></span>
					<span class="rpub-stat-icon <?php echo $is_active ? 'rpub-stat-icon--success' : 'rpub-stat-icon--muted'; ?>" aria-hidden="true">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
							<path d="M9 12l2 2 4-4"/>
						</svg>
					</span>
				</div>
				<div class="rpub-stat-val">
					<?php echo $is_active ? esc_html__( 'Active', 'royal-publisher' ) : esc_html__( 'Inactive', 'royal-publisher' ); ?>
				</div>
				<div class="rpub-stat-meta">
					<?php if ( $has_key ) : ?>
						<code><?php echo esc_html( $settings['key_prefix'] . '…' ); ?></code>
					<?php else : ?>
						<?php esc_html_e( 'No API key generated yet', 'royal-publisher' ); ?>
					<?php endif; ?>
				</div>
			</div>

			<div class="rpub-stat-card">
				<div class="rpub-stat-top">
					<span class="rpub-stat-label"><?php esc_html_e( 'Hourly Quota', 'royal-publisher' ); ?></span>
					<span class="rpub-stat-icon rpub-stat-icon--primary" aria-hidden="true">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
						</svg>
					</span>
				</div>
				<div class="rpub-stat-val">
					<?php echo esc_html( number_format_i18n( (int) $rate_limit['used'] ) ); ?>
					<span class="rpub-stat-val-sub">/ <?php echo esc_html( number_format_i18n( (int) $rate_limit['limit'] ) ); ?></span>
				</div>
				<div class="rpub-progress">
					<div class="rpub-progress-fill <?php echo $stats['quota_pct'] >= 90 ? 'rpub-progress-fill--danger' : ''; ?>" style="width: <?php echo esc_attr( $stats['quota_pct'] ); ?>%;"></div>
				</div>
				<div class="rpub-stat-meta">
					<?php
					printf(
						/* translators: %d: minutes until UTC hour reset. */
						esc_html__( 'Resets in %d min', 'royal-publisher' ),
						(int) $rate_limit['reset_in_minutes']
					);
					?>
				</div>
			</div>

			<div class="rpub-stat-card">
				<div class="rpub-stat-top">
					<span class="rpub-stat-label"><?php esc_html_e( 'Managed Content', 'royal-publisher' ); ?></span>
					<span class="rpub-stat-icon rpub-stat-icon--indigo" aria-hidden="true">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>
						</svg>
					</span>
				</div>
				<div class="rpub-stat-val"><?php echo esc_html( number_format_i18n( $stats['content_total'] ) ); ?></div>
				<div class="rpub-stat-meta">
					<?php
					printf(
						/* translators: 1: draft count, 2: scheduled count, 3: published count. */
						esc_html__( '%1$s draft · %2$s sched · %3$s live', 'royal-publisher' ),
						esc_html( number_format_i18n( $stats['draft_total'] ) ),
						esc_html( number_format_i18n( $stats['future_total'] ) ),
						esc_html( number_format_i18n( $stats['publish_total'] ) )
					);
					?>
				</div>
			</div>

			<div class="rpub-stat-card">
				<div class="rpub-stat-top">
					<span class="rpub-stat-label"><?php esc_html_e( 'Activity Health', 'royal-publisher' ); ?></span>
					<span class="rpub-stat-icon <?php echo ( null !== $stats['success_rate'] && $stats['success_rate'] < 80 ) ? 'rpub-stat-icon--warn' : 'rpub-stat-icon--success'; ?>" aria-hidden="true">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
						</svg>
					</span>
				</div>
				<div class="rpub-stat-val">
					<?php echo null !== $stats['success_rate'] ? esc_html( $stats['success_rate'] . '%' ) : '&mdash;'; ?>
				</div>
				<div class="rpub-stat-meta">
					<?php
					if ( $stats['log_total'] > 0 ) {
						printf(
							/* translators: 1: successful requests, 2: total logged events. */
							esc_html__( '%1$d success of %2$d events', 'royal-publisher' ),
							(int) $stats['log_success'],
							(int) $stats['log_total']
						);
					} else {
						esc_html_e( 'No logged events yet', 'royal-publisher' );
					}
					?>
				</div>
			</div>
		</div>

		<!-- Charts Row -->
		<div class="rpub-dash-charts">
			<section class="rpub-card">
				<div class="rpub-card-head">
					<div class="rpub-card-title-wrap">
						<div class="rpub-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'API Activity (Last 7 Days)', 'royal-publisher' ); ?></h2>
							<p class="rpub-card-sub"><?php esc_html_e( 'Grouped from the stored activity log in site timezone.', 'royal-publisher' ); ?></p>
						</div>
					</div>
					<div class="rpub-chart-legend-inline">
						<span class="rpub-legend-dot rpub-legend-dot--success"></span><span><?php esc_html_e( 'Success', 'royal-publisher' ); ?></span>
						<span class="rpub-legend-dot rpub-legend-dot--warn"></span><span><?php esc_html_e( 'Alert / Error', 'royal-publisher' ); ?></span>
					</div>
				</div>
				<div class="rpub-card-body rpub-chart-body">
					<svg class="rpub-bar-svg" viewBox="0 0 480 188" role="img" aria-label="<?php esc_attr_e( 'API activity bar chart for the last 7 days', 'royal-publisher' ); ?>">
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
								__( '%1$s: %2$d success, %3$d alert/error', 'royal-publisher' ),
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

			<section class="rpub-card">
				<div class="rpub-card-head">
					<div class="rpub-card-title-wrap">
						<div class="rpub-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Content by Status', 'royal-publisher' ); ?></h2>
							<p class="rpub-card-sub"><?php esc_html_e( 'Across all currently allowed post types.', 'royal-publisher' ); ?></p>
						</div>
					</div>
				</div>
				<div class="rpub-card-body rpub-donut-wrap">
					<div class="rpub-donut-svg-wrap">
						<svg class="rpub-donut-svg" viewBox="0 0 120 120" role="img" aria-label="<?php esc_attr_e( 'Content status breakdown donut chart', 'royal-publisher' ); ?>">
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
							<text x="60" y="72" text-anchor="middle" font-size="10" font-weight="600" fill="#64748b"><?php esc_html_e( 'TOTAL', 'royal-publisher' ); ?></text>
						</svg>
					</div>
					<ul class="rpub-donut-legend">
						<li>
							<span class="rpub-legend-left"><span class="rpub-legend-dot rpub-legend-dot--indigo"></span><?php esc_html_e( 'Draft', 'royal-publisher' ); ?></span>
							<span class="rpub-legend-val"><strong><?php echo esc_html( number_format_i18n( $stats['draft_total'] ) ); ?></strong> <small><?php echo esc_html( $pct_draft . '%' ); ?></small></span>
						</li>
						<li>
							<span class="rpub-legend-left"><span class="rpub-legend-dot rpub-legend-dot--warn"></span><?php esc_html_e( 'Scheduled', 'royal-publisher' ); ?></span>
							<span class="rpub-legend-val"><strong><?php echo esc_html( number_format_i18n( $stats['future_total'] ) ); ?></strong> <small><?php echo esc_html( $pct_future . '%' ); ?></small></span>
						</li>
						<li>
							<span class="rpub-legend-left"><span class="rpub-legend-dot rpub-legend-dot--success"></span><?php esc_html_e( 'Published', 'royal-publisher' ); ?></span>
							<span class="rpub-legend-val"><strong><?php echo esc_html( number_format_i18n( $stats['publish_total'] ) ); ?></strong> <small><?php echo esc_html( $pct_publish . '%' ); ?></small></span>
						</li>
					</ul>
				</div>
			</section>
		</div>

		<!-- Breakdown Row -->
		<div class="rpub-dash-grid">
			<section class="rpub-card">
				<div class="rpub-card-head">
					<div class="rpub-card-title-wrap">
						<div class="rpub-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Top API Actions', 'royal-publisher' ); ?></h2>
							<p class="rpub-card-sub"><?php esc_html_e( 'Most frequent actions from recent activity.', 'royal-publisher' ); ?></p>
						</div>
					</div>
				</div>
				<div class="rpub-card-body">
					<?php if ( empty( $top_actions ) ) : ?>
						<p class="rpub-empty-compact"><?php esc_html_e( 'No API activity recorded yet.', 'royal-publisher' ); ?></p>
					<?php else : ?>
						<div class="rpub-action-bars">
							<?php foreach ( $top_actions as $action_key => $cnt ) : ?>
								<?php $pct = max( 4, (int) round( ( $cnt / max( 1, $max_action ) ) * 100 ) ); ?>
								<div class="rpub-action-bar-row">
									<div class="rpub-action-bar-head">
										<span><?php echo esc_html( self::action_label( $action_key ) ); ?></span>
										<strong class="rpub-mono"><?php echo esc_html( number_format_i18n( $cnt ) ); ?></strong>
									</div>
									<div class="rpub-progress">
										<div class="rpub-progress-fill" style="width: <?php echo esc_attr( $pct ); ?>%;"></div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</section>

			<section class="rpub-card">
				<div class="rpub-card-head">
					<div class="rpub-card-title-wrap">
						<div class="rpub-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Content by Post Type', 'royal-publisher' ); ?></h2>
							<p class="rpub-card-sub"><?php esc_html_e( 'Counts for post types enabled in Settings.', 'royal-publisher' ); ?></p>
						</div>
					</div>
				</div>
				<div class="rpub-table-wrap">
					<table class="rpub-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Post Type', 'royal-publisher' ); ?></th>
								<th class="rpub-num"><?php esc_html_e( 'Draft', 'royal-publisher' ); ?></th>
								<th class="rpub-num"><?php esc_html_e( 'Scheduled', 'royal-publisher' ); ?></th>
								<th class="rpub-num"><?php esc_html_e( 'Published', 'royal-publisher' ); ?></th>
								<th class="rpub-num"><?php esc_html_e( 'Total', 'royal-publisher' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $stats['by_post_type'] ) ) : ?>
								<tr>
									<td colspan="5" class="rpub-empty-compact"><?php esc_html_e( 'No allowed post types selected.', 'royal-publisher' ); ?></td>
								</tr>
							<?php else : ?>
								<?php foreach ( $stats['by_post_type'] as $row ) : ?>
									<tr>
										<td>
											<strong><?php echo esc_html( $row['label'] ); ?></strong>
											<code class="rpub-inline-code"><?php echo esc_html( $row['slug'] ); ?></code>
										</td>
										<td class="rpub-num rpub-mono"><?php echo esc_html( number_format_i18n( $row['draft'] ) ); ?></td>
										<td class="rpub-num rpub-mono"><?php echo esc_html( number_format_i18n( $row['future'] ) ); ?></td>
										<td class="rpub-num rpub-mono"><?php echo esc_html( number_format_i18n( $row['publish'] ) ); ?></td>
										<td class="rpub-num rpub-mono"><strong><?php echo esc_html( number_format_i18n( $row['total'] ) ); ?></strong></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</section>
		</div>

		<!-- Bottom Row: Recent Activity Preview + Environment Snapshot -->
		<div class="rpub-dash-grid">
			<section class="rpub-card">
				<div class="rpub-card-head">
					<div class="rpub-card-title-wrap">
						<div class="rpub-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Recent Activity', 'royal-publisher' ); ?></h2>
							<p class="rpub-card-sub"><?php esc_html_e( 'Latest 5 API events.', 'royal-publisher' ); ?></p>
						</div>
					</div>
					<a href="<?php echo esc_url( $activity_tab_url ); ?>" class="rpub-btn rpub-btn-secondary rpub-btn-sm" data-switch-tab="activity">
						<?php esc_html_e( 'View all', 'royal-publisher' ); ?> &rarr;
					</a>
				</div>
				<?php if ( empty( $recent_log ) ) : ?>
					<div class="rpub-empty rpub-empty--compact"><?php esc_html_e( 'No API activity recorded yet.', 'royal-publisher' ); ?></div>
				<?php else : ?>
					<div class="rpub-table-wrap">
						<table class="rpub-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Time', 'royal-publisher' ); ?></th>
									<th><?php esc_html_e( 'Action', 'royal-publisher' ); ?></th>
									<th><?php esc_html_e( 'Result', 'royal-publisher' ); ?></th>
									<th><?php esc_html_e( 'ID', 'royal-publisher' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $recent_log as $entry ) : ?>
									<?php
									$res_val     = isset( $entry['result'] ) ? (string) $entry['result'] : '';
									$badge_class = 'rpub-badge rpub-badge--warn';
									if ( 'success' === $res_val ) {
										$badge_class = 'rpub-badge rpub-badge--success';
									} elseif ( 'invalid_key' === $res_val ) {
										$badge_class = 'rpub-badge rpub-badge--danger';
									}
									$obj_id = isset( $entry['object_id'] ) ? (int) $entry['object_id'] : 0;
									?>
									<tr>
										<td class="rpub-mono"><?php echo esc_html( isset( $entry['time'] ) ? $entry['time'] : '' ); ?></td>
										<td><?php echo esc_html( isset( $entry['action'] ) ? self::action_label( $entry['action'] ) : '' ); ?></td>
										<td><span class="<?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $res_val ); ?></span></td>
										<td class="rpub-mono"><?php echo $obj_id ? esc_html( '#' . $obj_id ) : '&mdash;'; ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</section>

			<section class="rpub-card">
				<div class="rpub-card-head">
					<div class="rpub-card-title-wrap">
						<div class="rpub-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Environment & Scope', 'royal-publisher' ); ?></h2>
							<p class="rpub-card-sub"><?php esc_html_e( 'Active configuration snapshot.', 'royal-publisher' ); ?></p>
						</div>
					</div>
					<a href="<?php echo esc_url( $settings_tab_url ); ?>" class="rpub-btn rpub-btn-secondary rpub-btn-sm" data-switch-tab="settings">
						<?php esc_html_e( 'Configure', 'royal-publisher' ); ?> &rarr;
					</a>
				</div>
				<div class="rpub-card-body rpub-env-body">
					<ul class="rpub-env-list">
						<li>
							<span><?php esc_html_e( 'HTTPS / SSL', 'royal-publisher' ); ?></span>
							<span class="rpub-badge <?php echo $stats['is_ssl'] ? 'rpub-badge--success' : 'rpub-badge--danger'; ?>">
								<?php echo $stats['is_ssl'] ? esc_html__( 'Secure', 'royal-publisher' ) : esc_html__( 'Not HTTPS', 'royal-publisher' ); ?>
							</span>
						</li>
						<li>
							<span><?php esc_html_e( 'Author Account', 'royal-publisher' ); ?></span>
							<strong><?php echo esc_html( $stats['author_name'] ); ?></strong>
						</li>
						<li>
							<span><?php esc_html_e( 'Default Target', 'royal-publisher' ); ?></span>
							<span><code><?php echo esc_html( $default_post_type ); ?></code> &middot; <code><?php echo esc_html( $default_status ); ?></code></span>
						</li>
						<li>
							<span><?php esc_html_e( 'Permissions', 'royal-publisher' ); ?></span>
							<span class="rpub-summary-pills">
								<?php if ( $allow_create ) : ?>
									<span class="rpub-summary-pill rpub-summary-pill--ok"><?php esc_html_e( 'Create', 'royal-publisher' ); ?></span>
								<?php endif; ?>
								<?php if ( $allow_edit ) : ?>
									<span class="rpub-summary-pill rpub-summary-pill--ok"><?php esc_html_e( 'Edit', 'royal-publisher' ); ?></span>
								<?php endif; ?>
								<?php if ( $allow_edit_published ) : ?>
									<span class="rpub-summary-pill rpub-summary-pill--warn"><?php esc_html_e( 'Edit Live', 'royal-publisher' ); ?></span>
								<?php endif; ?>
							</span>
						</li>
						<li>
							<span><?php esc_html_e( 'Auto-Schedule', 'royal-publisher' ); ?></span>
							<?php if ( $schedule_enabled && '' !== $next_date ) : ?>
								<span class="rpub-badge rpub-badge--success"><?php echo esc_html( $next_date . ' ' . $settings['schedule_time'] ); ?></span>
							<?php else : ?>
								<span class="rpub-badge rpub-badge--muted"><?php esc_html_e( 'Off', 'royal-publisher' ); ?></span>
							<?php endif; ?>
						</li>
						<li>
							<span><?php esc_html_e( 'SEO Plugin', 'royal-publisher' ); ?></span>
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
			<div class="rpub-inline-notice <?php echo in_array( $notice, $warn_notices, true ) ? 'rpub-inline-notice--warn' : ''; ?>">
				<?php echo esc_html( self::notice_text( $notice ) ); ?>
			</div>
		<?php endif; ?>

		<section class="rpub-card">
			<div class="rpub-card-head rpub-card-head--wrap">
				<div class="rpub-card-title-wrap">
					<div class="rpub-card-icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
						</svg>
					</div>
					<div>
						<h2><?php esc_html_e( 'API Activity Log', 'royal-publisher' ); ?></h2>
						<p class="rpub-card-sub"><?php esc_html_e( 'Latest 50 recorded actions (keys and post content are never logged).', 'royal-publisher' ); ?></p>
					</div>
				</div>
				<button id="rpub-clear-log-btn" type="button" class="rpub-btn rpub-btn-secondary rpub-btn-sm" <?php echo empty( $log ) ? 'hidden' : ''; ?>>
					<?php esc_html_e( 'Clear log', 'royal-publisher' ); ?>
				</button>
			</div>

			<div id="rpub-activity-toolbar" class="rpub-activity-toolbar" <?php echo empty( $log ) ? 'hidden' : ''; ?>>
				<div class="rpub-filter-pills" role="group" aria-label="<?php esc_attr_e( 'Filter activity by result', 'royal-publisher' ); ?>">
					<button type="button" class="rpub-filter-pill rpub-filter-pill--active" data-filter="all">
						<?php esc_html_e( 'All', 'royal-publisher' ); ?>
						<span class="rpub-filter-count" id="rpub-log-count-all"><?php echo esc_html( (string) $total ); ?></span>
					</button>
					<button type="button" class="rpub-filter-pill" data-filter="success">
						<?php esc_html_e( 'Success', 'royal-publisher' ); ?>
						<span class="rpub-filter-count" id="rpub-log-count-success"><?php echo esc_html( (string) $success ); ?></span>
					</button>
					<button type="button" class="rpub-filter-pill" data-filter="warning">
						<?php esc_html_e( 'Warnings', 'royal-publisher' ); ?>
						<span class="rpub-filter-count" id="rpub-log-count-warning"><?php echo esc_html( (string) $warnings ); ?></span>
					</button>
					<button type="button" class="rpub-filter-pill" data-filter="invalid_key">
						<?php esc_html_e( 'Invalid Key', 'royal-publisher' ); ?>
						<span class="rpub-filter-count" id="rpub-log-count-error"><?php echo esc_html( (string) $errors ); ?></span>
					</button>
				</div>
				<input id="rpub-log-search" type="search" class="rpub-mini-search rpub-log-search" placeholder="<?php esc_attr_e( 'Search action, slug, or ID...', 'royal-publisher' ); ?>" aria-label="<?php esc_attr_e( 'Search activity log', 'royal-publisher' ); ?>" />
			</div>

			<div id="rpub-log-empty" class="rpub-empty" <?php echo empty( $log ) ? '' : 'hidden'; ?>>
				<?php esc_html_e( 'No API activity recorded yet.', 'royal-publisher' ); ?>
			</div>

			<div id="rpub-log-filter-empty" class="rpub-empty" hidden>
				<?php esc_html_e( 'No activity entries match your current filter.', 'royal-publisher' ); ?>
			</div>

			<div id="rpub-log-table-wrap" class="rpub-table-wrap" <?php echo empty( $log ) ? 'hidden' : ''; ?>>
				<table class="rpub-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Time', 'royal-publisher' ); ?></th>
							<th><?php esc_html_e( 'Action', 'royal-publisher' ); ?></th>
							<th><?php esc_html_e( 'Result', 'royal-publisher' ); ?></th>
							<th><?php esc_html_e( 'Post / Media ID', 'royal-publisher' ); ?></th>
							<th><?php esc_html_e( 'Slug / File', 'royal-publisher' ); ?></th>
						</tr>
					</thead>
					<tbody id="rpub-log-tbody">
					<?php foreach ( array_slice( $log, 0, 50 ) as $entry ) : ?>
						<?php
						$res_val      = isset( $entry['result'] ) ? (string) $entry['result'] : '';
						$filter_group = 'warning';
						$badge_class  = 'rpub-badge rpub-badge--warn';
						if ( 'success' === $res_val ) {
							$filter_group = 'success';
							$badge_class  = 'rpub-badge rpub-badge--success';
						} elseif ( 'invalid_key' === $res_val ) {
							$filter_group = 'invalid_key';
							$badge_class  = 'rpub-badge rpub-badge--danger';
						}
						$obj_id   = isset( $entry['object_id'] ) ? (int) $entry['object_id'] : 0;
						$slug_val = isset( $entry['slug'] ) ? (string) $entry['slug'] : '';
						$act_raw  = isset( $entry['action'] ) ? (string) $entry['action'] : '';
						$search   = strtolower( $act_raw . ' ' . $res_val . ' ' . $slug_val . ' ' . ( $obj_id ? '#' . $obj_id : '' ) );
						?>
						<tr data-result-group="<?php echo esc_attr( $filter_group ); ?>" data-search="<?php echo esc_attr( $search ); ?>">
							<td class="rpub-mono"><?php echo esc_html( isset( $entry['time'] ) ? $entry['time'] : '' ); ?></td>
							<td><?php echo esc_html( $act_raw ); ?></td>
							<td><span class="<?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $res_val ); ?></span></td>
							<td class="rpub-mono"><?php echo $obj_id ? esc_html( '#' . $obj_id ) : '&mdash;'; ?></td>
							<td class="rpub-mono"><?php echo '' !== $slug_val ? esc_html( $slug_val ) : '&mdash;'; ?></td>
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
		$notice   = isset( $_GET['rpub_notice'] ) ? sanitize_key( wp_unslash( $_GET['rpub_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice code.
		$once_key = '';
		$once_id  = 'rpub_once_key_' . get_current_user_id();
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
		$api_base             = rest_url( RPUB_NAMESPACE );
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
		$relax_featured             = ! empty( $settings['relax_featured_filename'] );
		$allow_page_template        = ! empty( $settings['allow_page_template'] );
		$allow_menu_management      = ! empty( $settings['allow_menu_management'] );
		$allow_taxonomy_management  = ! empty( $settings['allow_taxonomy_management'] );
		$managed_taxonomies         = self::available_managed_taxonomies();
		$active_managed_taxonomies  = self::active_allowed_managed_taxonomies( $settings );
		$allow_elementor_discovery  = ! empty( $settings['allow_elementor_discovery'] );
		$elementor_active           = self::is_elementor_active();
		$rejected_meta_key_id = 'rpub_rejected_meta_' . get_current_user_id();
		$stored_rejected_meta = get_transient( $rejected_meta_key_id );
		$rejected_meta_notice = is_array( $stored_rejected_meta ) ? $stored_rejected_meta : array();
		if ( ! empty( $rejected_meta_notice ) ) {
			delete_transient( $rejected_meta_key_id );
		}
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only tab selection.
		if ( ! in_array( $active_tab, array( 'dashboard', 'settings', 'activity', 'about' ), true ) ) {
			$active_tab = 'dashboard';
		}
		$dashboard_tab_url = admin_url( 'options-general.php?page=royal-publisher' );
		$settings_tab_url  = admin_url( 'options-general.php?page=royal-publisher&tab=settings' );
		$activity_tab_url  = admin_url( 'options-general.php?page=royal-publisher&tab=activity' );
		$about_tab_url     = admin_url( 'options-general.php?page=royal-publisher&tab=about' );
		$warn_notices      = array( 'badposttype', 'badstatus', 'nopermission', 'noauthor', 'nopublishcap', 'badschedule', 'nokey', 'norawcap' );
		?>
		<div class="wrap rpub-wrap">
			<div class="rpub-hero">
				<div class="rpub-hero-left">
					<div class="rpub-hero-logo" aria-hidden="true">
						<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
							<path d="M9 12l2 2 4-4"/>
						</svg>
					</div>
					<div>
						<div class="rpub-hero-title-row">
							<h1><?php esc_html_e( 'Royal Publisher', 'royal-publisher' ); ?></h1>
							<span class="rpub-ver-pill">v<?php echo esc_html( RPUB_VERSION ); ?></span>
							<span id="rpub-hero-status-pill" class="rpub-status-pill <?php echo $is_active ? 'rpub-status-pill--active' : 'rpub-status-pill--inactive'; ?>">
								<?php echo $is_active ? esc_html__( 'API Active', 'royal-publisher' ) : esc_html__( 'API Inactive', 'royal-publisher' ); ?>
							</span>
						</div>
						<p class="rpub-hero-sub">
							<?php esc_html_e( 'Private REST API for creating and editing posts (draft, scheduled, or publish when enabled) and uploading images. Never deletes.', 'royal-publisher' ); ?>
						</p>
					</div>
				</div>
				<div class="rpub-hero-stats">
					<div class="rpub-kpi">
						<div class="rpub-kpi-label"><?php esc_html_e( 'Post Types', 'royal-publisher' ); ?></div>
						<div id="rpub-kpi-post-type" class="rpub-kpi-val"><?php echo esc_html( $post_type_kpi_label ); ?></div>
					</div>
					<div class="rpub-kpi">
						<div class="rpub-kpi-label"><?php esc_html_e( 'Security Mode', 'royal-publisher' ); ?></div>
						<div id="rpub-kpi-mode" class="rpub-kpi-val"><?php echo esc_html( self::mode_label( $post_mode, $allowed_statuses ) ); ?></div>
					</div>
					<div class="rpub-kpi">
						<div class="rpub-kpi-label"><?php esc_html_e( 'SEO Plugin', 'royal-publisher' ); ?></div>
						<div class="rpub-kpi-val"><?php echo esc_html( self::seo_label() ); ?></div>
					</div>
					<div class="rpub-kpi">
						<div class="rpub-kpi-label"><?php esc_html_e( 'Max Image', 'royal-publisher' ); ?></div>
						<div id="rpub-kpi-max-mb" class="rpub-kpi-val"><?php echo esc_html( (int) $settings['max_image_mb'] . ' MB' ); ?></div>
					</div>
				</div>
			</div>

			<nav class="rpub-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Royal Publisher sections', 'royal-publisher' ); ?>">
				<a href="<?php echo esc_url( $dashboard_tab_url ); ?>" class="rpub-tab <?php echo 'dashboard' === $active_tab ? 'rpub-tab--active' : ''; ?>" role="tab" data-tab="dashboard" aria-controls="rpub-panel-dashboard" aria-selected="<?php echo 'dashboard' === $active_tab ? 'true' : 'false'; ?>" <?php echo 'dashboard' === $active_tab ? 'aria-current="page"' : ''; ?>>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>
					</svg>
					<span><?php esc_html_e( 'Dashboard', 'royal-publisher' ); ?></span>
				</a>
				<a href="<?php echo esc_url( $settings_tab_url ); ?>" class="rpub-tab <?php echo 'settings' === $active_tab ? 'rpub-tab--active' : ''; ?>" role="tab" data-tab="settings" aria-controls="rpub-panel-settings" aria-selected="<?php echo 'settings' === $active_tab ? 'true' : 'false'; ?>" <?php echo 'settings' === $active_tab ? 'aria-current="page"' : ''; ?>>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
					</svg>
					<span><?php esc_html_e( 'Settings', 'royal-publisher' ); ?></span>
				</a>
				<a href="<?php echo esc_url( $activity_tab_url ); ?>" class="rpub-tab <?php echo 'activity' === $active_tab ? 'rpub-tab--active' : ''; ?>" role="tab" data-tab="activity" aria-controls="rpub-panel-activity" aria-selected="<?php echo 'activity' === $active_tab ? 'true' : 'false'; ?>" <?php echo 'activity' === $active_tab ? 'aria-current="page"' : ''; ?>>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
					</svg>
					<span><?php esc_html_e( 'Activity', 'royal-publisher' ); ?></span>
					<?php if ( ! empty( $log ) ) : ?>
						<span id="rpub-tab-activity-count" class="rpub-tab-badge"><?php echo esc_html( (string) count( $log ) ); ?></span>
					<?php endif; ?>
				</a>
				<a href="<?php echo esc_url( $about_tab_url ); ?>" class="rpub-tab <?php echo 'about' === $active_tab ? 'rpub-tab--active' : ''; ?>" role="tab" data-tab="about" aria-controls="rpub-panel-about" aria-selected="<?php echo 'about' === $active_tab ? 'true' : 'false'; ?>" <?php echo 'about' === $active_tab ? 'aria-current="page"' : ''; ?>>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
					</svg>
					<span><?php esc_html_e( 'About', 'royal-publisher' ); ?></span>
				</a>
			</nav>

			<div id="rpub-panel-dashboard" class="rpub-tab-panel" role="tabpanel" data-tab-panel="dashboard" <?php echo 'dashboard' === $active_tab ? '' : 'hidden'; ?>>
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

			<div id="rpub-panel-activity" class="rpub-tab-panel" role="tabpanel" data-tab-panel="activity" <?php echo 'activity' === $active_tab ? '' : 'hidden'; ?>>
				<?php self::render_activity_tab( $log, 'cleared' === $notice ? $notice : '', $warn_notices ); ?>
			</div>

			<div id="rpub-panel-about" class="rpub-tab-panel" role="tabpanel" data-tab-panel="about" <?php echo 'about' === $active_tab ? '' : 'hidden'; ?>>
				<div class="rpub-about-wrap">
					<?php
					$hub_client_file = RPUB_PATH . 'includes/royal-hub/class-royal-hub-client.php';
					$hub_about_file  = RPUB_PATH . 'includes/royal-hub/class-royal-hub-about.php';
					if ( file_exists( $hub_client_file ) && file_exists( $hub_about_file ) ) {
						require_once $hub_client_file;
						require_once $hub_about_file;
						if ( class_exists( 'Royal_Hub_About' ) ) {
							Royal_Hub_About::render(
								array(
									'slug'       => 'royal-publisher',
									'name'       => __( 'Royal Publisher', 'royal-publisher' ),
									'version'    => RPUB_VERSION,
									'logo_url'   => RPUB_URL . 'includes/royal-hub/royal-logo.png',
									'plugin_url' => 'https://www.royaltechbd.com/plugins/',
									'license'    => 'free',
								)
							);
						}
					} else {
						?>
						<div class="rpub-inline-notice rpub-inline-notice--warn">
							<?php esc_html_e( 'About content files are missing.', 'royal-publisher' ); ?>
						</div>
						<?php
					}
					?>
				</div>
			</div>

			<div id="rpub-panel-settings" class="rpub-tab-panel" role="tabpanel" data-tab-panel="settings" <?php echo 'settings' === $active_tab ? '' : 'hidden'; ?>>
			<?php if ( '' !== $notice && 'cleared' !== $notice && '' !== self::notice_text( $notice ) ) : ?>
				<div class="rpub-inline-notice <?php echo in_array( $notice, $warn_notices, true ) ? 'rpub-inline-notice--warn' : ''; ?>">
					<?php echo esc_html( self::notice_text( $notice ) ); ?>
				</div>
			<?php endif; ?>

			<?php if ( '' !== $once_key ) : ?>
				<div class="rpub-inline-notice">
					<strong><?php esc_html_e( 'Your API Key (shown once):', 'royal-publisher' ); ?></strong>
					<div class="rpub-copy-row" style="margin-top:8px;">
						<input type="text" readonly class="rpub-copy-input" value="<?php echo esc_attr( $once_key ); ?>" onclick="this.select();" />
					</div>
				</div>
			<?php endif; ?>

			<div class="rpub-grid">
				<!-- Settings Card -->
				<section class="rpub-card">
					<div class="rpub-card-head">
						<div class="rpub-card-title-wrap">
							<div class="rpub-card-icon" aria-hidden="true">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>
								</svg>
							</div>
							<div>
								<h2><?php esc_html_e( 'API Configuration', 'royal-publisher' ); ?></h2>
								<p class="rpub-card-sub"><?php esc_html_e( 'Control API status, draft author, and upload limits.', 'royal-publisher' ); ?></p>
							</div>
						</div>
					</div>
					<div class="rpub-card-body">
						<form id="rpub-settings-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="rpub_save_settings" />
							<?php wp_nonce_field( 'rpub_save_settings' ); ?>

							<div class="rpub-field">
								<div class="rpub-toggle-row">
									<div class="rpub-toggle-text">
										<strong><?php esc_html_e( 'Enable API access', 'royal-publisher' ); ?></strong>
										<span><?php esc_html_e( 'Turn off anytime to pause external draft requests without deleting your key.', 'royal-publisher' ); ?></span>
									</div>
									<label class="rpub-switch" for="rpub-enabled">
										<input id="rpub-enabled" type="checkbox" name="enabled" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> />
										<span class="rpub-switch-slider"></span>
									</label>
								</div>
							</div>

							<div class="rpub-field">
								<label class="rpub-field-label" for="rpub-author"><?php esc_html_e( 'Post author', 'royal-publisher' ); ?></label>
								<select id="rpub-author" class="rpub-select" name="author_id">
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
								<p class="rpub-field-desc"><?php esc_html_e( 'Use a dedicated Editor user (e.g. royal-publisher), not your main Administrator account.', 'royal-publisher' ); ?></p>
								<div id="rpub-author-admin-warn" class="rpub-admin-warn" hidden>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'This account has Administrator privileges. Creating and selecting a dedicated Editor user is recommended.', 'royal-publisher' ); ?></span>
								</div>
								<div id="rpub-author-edit-warn" class="rpub-admin-warn" hidden>
									<span>&#9888;</span>
									<span id="rpub-author-edit-warn-text"><?php esc_html_e( 'This user lacks permission to edit/create items for one or more selected post types.', 'royal-publisher' ); ?></span>
								</div>
								<div id="rpub-author-publish-warn" class="rpub-admin-warn" hidden>
									<span>&#9888;</span>
									<span id="rpub-author-publish-warn-text"><?php esc_html_e( 'This user lacks permission to publish/schedule items for one or more selected post types.', 'royal-publisher' ); ?></span>
								</div>
							</div>

							<div class="rpub-field">
								<div class="rpub-field-head">
									<div class="rpub-field-head-left">
										<label class="rpub-field-label rpub-field-label--flush"><?php esc_html_e( 'Allowed post types', 'royal-publisher' ); ?></label>
										<span id="rpub-pt-count" class="rpub-count-pill">
											<?php
											printf(
												/* translators: %d: number of selected post types. */
												esc_html__( '%d selected', 'royal-publisher' ),
												(int) $selected_count
											);
											?>
										</span>
									</div>
									<div class="rpub-field-head-actions">
										<?php if ( count( $post_types ) > 3 ) : ?>
											<input id="rpub-pt-search" type="search" class="rpub-mini-search" placeholder="<?php esc_attr_e( 'Filter post types...', 'royal-publisher' ); ?>" aria-label="<?php esc_attr_e( 'Filter post types', 'royal-publisher' ); ?>" />
										<?php endif; ?>
										<button id="rpub-pt-select-all" type="button" class="rpub-link-btn"><?php esc_html_e( 'Select all', 'royal-publisher' ); ?></button>
										<button id="rpub-pt-only-post" type="button" class="rpub-link-btn"><?php esc_html_e( 'Only post', 'royal-publisher' ); ?></button>
									</div>
								</div>
								<div id="rpub-post-type-box" class="rpub-taxonomy-box rpub-taxonomy-box--scroll">
									<div class="rpub-taxonomy-list rpub-taxonomy-list--grid">
										<?php foreach ( $post_types as $pt_slug => $pt_obj ) : ?>
											<?php
											$pt_label    = self::post_type_label( $pt_slug );
											$is_custom   = self::is_custom_post_type( $pt_obj );
											$pt_cats     = self::post_type_supports_taxonomy( $pt_slug, 'category' );
											$pt_tags     = self::post_type_supports_taxonomy( $pt_slug, 'post_tag' );
											$pt_checked  = in_array( $pt_slug, $allowed_post_types, true );
											$pt_input_id = 'rpub-pt-' . sanitize_html_class( $pt_slug );
											$search_key  = strtolower( $pt_label . ' ' . $pt_slug );
											?>
											<label class="rpub-taxonomy-item" for="<?php echo esc_attr( $pt_input_id ); ?>" data-search="<?php echo esc_attr( $search_key ); ?>">
												<input id="<?php echo esc_attr( $pt_input_id ); ?>" type="checkbox" name="allowed_post_types[]" value="<?php echo esc_attr( $pt_slug ); ?>" <?php checked( $pt_checked ); ?> />
												<span class="rpub-taxonomy-meta">
													<span class="rpub-taxonomy-name">
														<?php echo esc_html( $pt_label ); ?>
														<?php if ( $is_custom ) : ?>
															<span class="rpub-type-badge"><?php esc_html_e( 'Custom', 'royal-publisher' ); ?></span>
														<?php endif; ?>
													</span>
													<span class="rpub-taxonomy-sub">
														<code><?php echo esc_html( $pt_slug ); ?></code>
														<?php if ( $pt_cats ) : ?>
															&middot; <?php esc_html_e( 'Categories', 'royal-publisher' ); ?>
														<?php endif; ?>
														<?php if ( $pt_tags ) : ?>
															&middot; <?php esc_html_e( 'Tags', 'royal-publisher' ); ?>
														<?php endif; ?>
													</span>
												</span>
											</label>
										<?php endforeach; ?>
									</div>
									<p id="rpub-pt-filter-empty" class="rpub-taxonomy-empty" hidden><?php esc_html_e( 'No post types match your filter.', 'royal-publisher' ); ?></p>
								</div>
								<p class="rpub-field-desc"><?php esc_html_e( 'Check one or more post types (including Custom Post Types) that the API key may create, check, read, and update.', 'royal-publisher' ); ?></p>
								<div id="rpub-post-type-missing-warn" class="rpub-admin-warn" <?php echo empty( $unavailable_types ) ? 'hidden' : ''; ?>>
									<span>&#9888;</span>
									<span>
										<?php
										printf(
											/* translators: %s: comma-separated post type slugs. */
											esc_html__( 'Previously selected post type(s) no longer registered: %s. Review your selection and save settings.', 'royal-publisher' ),
											esc_html( implode( ', ', $unavailable_types ) )
										);
										?>
									</span>
								</div>
							</div>

							<div class="rpub-field">
								<label class="rpub-field-label"><?php esc_html_e( 'Allowed post statuses', 'royal-publisher' ); ?></label>
								<div id="rpub-status-box" class="rpub-taxonomy-box">
									<div class="rpub-taxonomy-list rpub-taxonomy-list--statuses">
										<label class="rpub-taxonomy-item" for="rpub-status-draft">
											<input id="rpub-status-draft" type="checkbox" name="allowed_statuses[]" value="draft" <?php checked( in_array( 'draft', $allowed_statuses, true ) ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name"><?php esc_html_e( 'Draft', 'royal-publisher' ); ?></span>
												<span class="rpub-taxonomy-sub"><code>draft</code> &middot; <?php esc_html_e( 'Manual review', 'royal-publisher' ); ?></span>
											</span>
										</label>
										<label class="rpub-taxonomy-item" for="rpub-status-future">
											<input id="rpub-status-future" type="checkbox" name="allowed_statuses[]" value="future" <?php checked( in_array( 'future', $allowed_statuses, true ) ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name"><?php esc_html_e( 'Schedule', 'royal-publisher' ); ?></span>
												<span class="rpub-taxonomy-sub"><code>future</code> &middot; <?php esc_html_e( 'Future date', 'royal-publisher' ); ?></span>
											</span>
										</label>
										<label class="rpub-taxonomy-item" for="rpub-status-publish">
											<input id="rpub-status-publish" type="checkbox" name="allowed_statuses[]" value="publish" <?php checked( in_array( 'publish', $allowed_statuses, true ) ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name">
													<?php esc_html_e( 'Publish', 'royal-publisher' ); ?>
													<span class="rpub-type-badge rpub-type-badge--warn"><?php esc_html_e( 'Live', 'royal-publisher' ); ?></span>
												</span>
												<span class="rpub-taxonomy-sub"><code>publish</code> &middot; <?php esc_html_e( 'Opt-in live', 'royal-publisher' ); ?></span>
											</span>
										</label>
									</div>
								</div>
								<p class="rpub-field-desc"><?php esc_html_e( 'Check one or more statuses the API is allowed to create or set. Private, pending, and trash/delete statuses are always blocked.', 'royal-publisher' ); ?></p>
								<div id="rpub-publish-warn" class="rpub-admin-warn" <?php echo in_array( 'publish', $allowed_statuses, true ) ? '' : 'hidden'; ?>>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'Immediate publishing is enabled. Authorized API requests can publish live content without manual review. Keep your API key strictly protected.', 'royal-publisher' ); ?></span>
								</div>
							</div>

							<div class="rpub-field rpub-field-row">
								<div>
									<label class="rpub-field-label" for="rpub-post-type"><?php esc_html_e( 'Default post type', 'royal-publisher' ); ?></label>
									<select id="rpub-post-type" class="rpub-select" name="post_type">
										<?php foreach ( $allowed_post_types as $pt_slug ) : ?>
											<option value="<?php echo esc_attr( $pt_slug ); ?>" <?php selected( $default_post_type, $pt_slug ); ?>>
												<?php echo esc_html( self::post_type_label( $pt_slug ) . ' (' . $pt_slug . ')' ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<p class="rpub-field-desc"><?php esc_html_e( 'Used when "post_type" is omitted in API requests.', 'royal-publisher' ); ?></p>
								</div>
								<div>
									<label class="rpub-field-label" for="rpub-default-status"><?php esc_html_e( 'Default post status', 'royal-publisher' ); ?></label>
									<select id="rpub-default-status" class="rpub-select" name="default_status">
										<?php foreach ( $allowed_statuses as $st_slug ) : ?>
											<option value="<?php echo esc_attr( $st_slug ); ?>" <?php selected( $default_status, $st_slug ); ?>>
												<?php echo esc_html( self::status_label( $st_slug ) . ' (' . $st_slug . ')' ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<p class="rpub-field-desc"><?php esc_html_e( 'Used when "status" is omitted in POST /posts.', 'royal-publisher' ); ?></p>
								</div>
							</div>

							<div class="rpub-field">
								<label class="rpub-field-label"><?php esc_html_e( 'API permissions (Create & Edit)', 'royal-publisher' ); ?></label>
								<div id="rpub-permissions-box" class="rpub-taxonomy-box">
									<div class="rpub-taxonomy-list">
										<label class="rpub-taxonomy-item" for="rpub-allow-create">
											<input id="rpub-allow-create" type="checkbox" name="allow_create" value="1" <?php checked( $allow_create ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name"><?php esc_html_e( 'Allow creating new items', 'royal-publisher' ); ?></span>
												<span class="rpub-taxonomy-sub"><code>POST /posts</code> &middot; <?php esc_html_e( 'Create new items in any allowed status', 'royal-publisher' ); ?></span>
											</span>
										</label>
										<label class="rpub-taxonomy-item" for="rpub-allow-edit">
											<input id="rpub-allow-edit" type="checkbox" name="allow_edit" value="1" <?php checked( $allow_edit ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name"><?php esc_html_e( 'Allow editing existing items', 'royal-publisher' ); ?></span>
												<span class="rpub-taxonomy-sub"><code>POST /posts/{id}</code> &middot; <?php esc_html_e( 'Update existing items matching allowed statuses', 'royal-publisher' ); ?></span>
											</span>
										</label>
										<label id="rpub-allow-edit-pub-label" class="rpub-taxonomy-item rpub-taxonomy-item--nested <?php echo $allow_edit ? '' : 'rpub-is-disabled'; ?>" for="rpub-allow-edit-published">
											<input id="rpub-allow-edit-published" type="checkbox" name="allow_edit_published" value="1" <?php checked( $allow_edit_published ); ?> <?php disabled( ! $allow_edit ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name">
													<?php esc_html_e( 'Allow editing already-published items', 'royal-publisher' ); ?>
													<span class="rpub-type-badge rpub-type-badge--warn"><?php esc_html_e( 'Live', 'royal-publisher' ); ?></span>
												</span>
												<span class="rpub-taxonomy-sub"><?php esc_html_e( 'When enabled, POST /posts/{id} can update live published items of enabled post types (delete/trash remains blocked)', 'royal-publisher' ); ?></span>
											</span>
										</label>
									</div>
								</div>
								<div id="rpub-edit-published-warn" class="rpub-admin-warn" <?php echo $allow_edit_published ? '' : 'hidden'; ?>>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'Editing already-published items is enabled. Authorized API requests can modify live content on this site.', 'royal-publisher' ); ?></span>
								</div>
							</div>

							<div class="rpub-field">
								<div class="rpub-schedule-box">
									<div class="rpub-toggle-row rpub-toggle-row--flush">
										<div class="rpub-toggle-text">
											<strong><?php esc_html_e( 'Schedule date in drafts / posts', 'royal-publisher' ); ?></strong>
											<span><?php esc_html_e( 'Automatically assign a schedule date and time to each new post. A date sent with the API request always wins.', 'royal-publisher' ); ?></span>
										</div>
										<label class="rpub-switch" for="rpub-schedule-enabled">
											<input id="rpub-schedule-enabled" type="checkbox" name="schedule_enabled" value="1" <?php checked( $schedule_enabled ); ?> />
											<span class="rpub-switch-slider"></span>
										</label>
									</div>

									<div id="rpub-schedule-fields" class="rpub-schedule-fields" <?php echo $schedule_enabled ? '' : 'hidden'; ?>>
										<div class="rpub-field">
											<label class="rpub-field-label" for="rpub-schedule-start"><?php esc_html_e( 'First schedule date & time', 'royal-publisher' ); ?></label>
											<div class="rpub-datetime-row">
												<input id="rpub-schedule-start" class="rpub-input" type="date" name="schedule_start_date" value="<?php echo esc_attr( $settings['schedule_start_date'] ); ?>" />
												<input id="rpub-schedule-time" class="rpub-input" type="time" name="schedule_time" value="<?php echo esc_attr( $settings['schedule_time'] ); ?>" />
											</div>
											<p class="rpub-field-desc">
												<?php
												printf(
													/* translators: %s: site timezone string. */
													esc_html__( 'Date and time in site timezone (%s) for the first post. Later posts move forward by the interval below.', 'royal-publisher' ),
													esc_html( wp_timezone_string() )
												);
												?>
											</p>
										</div>

										<div class="rpub-field">
											<label class="rpub-field-label" for="rpub-schedule-interval"><?php esc_html_e( 'Days between posts', 'royal-publisher' ); ?></label>
											<div class="rpub-input-group">
												<input id="rpub-schedule-interval" type="number" name="schedule_interval_days" min="1" max="30" step="1" value="<?php echo esc_attr( (int) $settings['schedule_interval_days'] ); ?>" />
												<span class="rpub-input-suffix"><?php esc_html_e( 'days', 'royal-publisher' ); ?></span>
											</div>
											<div id="rpub-schedule-next-preview" class="rpub-next-slot">
												<?php if ( '' !== $next_date ) : ?>
													<span><?php echo esc_html( sprintf( __( 'Next post will get: %s', 'royal-publisher' ), $next_date . ' ' . $settings['schedule_time'] ) ); ?></span>
												<?php else : ?>
													<span><?php esc_html_e( 'Set a first schedule date to preview the next slot.', 'royal-publisher' ); ?></span>
												<?php endif; ?>
											</div>
											<div id="rpub-schedule-past-warn" class="rpub-admin-warn" hidden>
												<span>&#9888;</span>
												<span><?php esc_html_e( 'The selected date and time is in the past. Scheduled posts require a date at least 2 minutes in the future.', 'royal-publisher' ); ?></span>
											</div>
											<label id="rpub-schedule-reset-wrap" class="rpub-checkbox-inline" <?php echo ( '' !== $next_date && '' !== (string) $settings['schedule_start_date'] && $next_date !== (string) $settings['schedule_start_date'] ) ? '' : 'hidden'; ?>>
												<input id="rpub-schedule-reset" type="checkbox" name="schedule_reset_next" value="1" />
												<span><?php esc_html_e( 'Reset next post date back to First schedule date on save', 'royal-publisher' ); ?></span>
											</label>
										</div>
									</div>
								</div>
							</div>

							<div class="rpub-field">
								<label class="rpub-field-label"><?php esc_html_e( 'Allowed custom taxonomies', 'royal-publisher' ); ?></label>
								<div id="rpub-taxonomy-box" class="rpub-taxonomy-box rpub-taxonomy-box--scroll">
									<?php if ( empty( $custom_taxonomies ) ) : ?>
										<p class="rpub-taxonomy-empty"><?php esc_html_e( 'No additional taxonomies are registered for the selected post type(s) on this site.', 'royal-publisher' ); ?></p>
									<?php else : ?>
										<div class="rpub-taxonomy-list rpub-taxonomy-list--grid">
											<?php foreach ( $custom_taxonomies as $tax_slug => $tax_obj ) : ?>
												<?php
												$tax_label  = self::taxonomy_label( $tax_slug, $tax_obj );
												$term_count = wp_count_terms( array( 'taxonomy' => $tax_slug, 'hide_empty' => false ) );
												$term_count = is_wp_error( $term_count ) ? 0 : (int) $term_count;
												$is_checked = in_array( $tax_slug, $active_taxonomies, true );
												$input_id   = 'rpub-tax-' . sanitize_html_class( $tax_slug );
												$tax_types  = array();
												foreach ( $tax_target_types as $pt_slug ) {
													if ( self::post_type_supports_taxonomy( $pt_slug, $tax_slug ) ) {
														$tax_types[] = $pt_slug;
													}
												}
												?>
												<label class="rpub-taxonomy-item" for="<?php echo esc_attr( $input_id ); ?>">
													<input id="<?php echo esc_attr( $input_id ); ?>" type="checkbox" name="allowed_taxonomies[]" value="<?php echo esc_attr( $tax_slug ); ?>" <?php checked( $is_checked ); ?> />
													<span class="rpub-taxonomy-meta">
														<span class="rpub-taxonomy-name"><?php echo esc_html( $tax_label ); ?></span>
														<span class="rpub-taxonomy-sub">
															<code><?php echo esc_html( $tax_slug ); ?></code>
															&middot;
															<code><?php echo esc_html( $tax_slug . '_slugs' ); ?></code>
															&middot;
															<?php
															printf(
																/* translators: %d: number of terms in this taxonomy. */
																esc_html( _n( '%d term', '%d terms', $term_count, 'royal-publisher' ) ),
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
								<p id="rpub-taxonomy-desc" class="rpub-field-desc">
									<?php
									if ( 0 === $cat_support_count && 0 === $tag_support_count ) {
										esc_html_e( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories and tags are not registered for the selected post type(s), so they are optional.', 'royal-publisher' );
									} elseif ( 0 === $cat_support_count && $tag_support_count === $selected_count ) {
										esc_html_e( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories are not registered for the selected post type(s), so category_slugs is optional.', 'royal-publisher' );
									} elseif ( 0 === $tag_support_count && $cat_support_count === $selected_count ) {
										esc_html_e( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in tags are not registered for the selected post type(s), so tags is optional.', 'royal-publisher' );
									} elseif ( $cat_support_count === $selected_count && $tag_support_count === $selected_count ) {
										esc_html_e( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Categories and tags remain separately managed.', 'royal-publisher' );
									} else {
										esc_html_e( 'Checked taxonomies can be set or replaced via the API using existing term slugs only (via "<taxonomy>_slugs" or "taxonomies"). New terms are never auto-created. Built-in categories and tags are required/allowed per post type support.', 'royal-publisher' );
									}
									?>
								</p>
							</div>

							<div class="rpub-field">
								<label class="rpub-field-label"><?php esc_html_e( 'Allowed custom meta keys (Optional)', 'royal-publisher' ); ?></label>
								<div class="rpub-field-row">
									<div>
										<label class="rpub-sub-label" for="rpub-read-meta-keys"><?php esc_html_e( 'Readable meta keys', 'royal-publisher' ); ?></label>
										<textarea id="rpub-read-meta-keys" class="rpub-textarea" name="allowed_read_meta_keys" rows="4" placeholder="<?php esc_attr_e( "One meta key per line\ne.g. custom_image_url\nexternal_id", 'royal-publisher' ); ?>"><?php echo esc_textarea( implode( "\n", $saved_read_meta ) ); ?></textarea>
										<p class="rpub-field-desc"><?php esc_html_e( 'Returned under "meta" on GET /items, GET /posts/{id}, and write responses.', 'royal-publisher' ); ?></p>
									</div>
									<div>
										<label class="rpub-sub-label" for="rpub-write-meta-keys"><?php esc_html_e( 'Writable meta keys', 'royal-publisher' ); ?></label>
										<textarea id="rpub-write-meta-keys" class="rpub-textarea" name="allowed_write_meta_keys" rows="4" placeholder="<?php esc_attr_e( "One meta key per line\ne.g. needs_review\ncustom_note", 'royal-publisher' ); ?>"><?php echo esc_textarea( implode( "\n", $saved_write_meta ) ); ?></textarea>
										<p class="rpub-field-desc"><?php esc_html_e( 'Accepted in "meta_fields" on POST /posts/{id}. Writable keys are also readable.', 'royal-publisher' ); ?></p>
									</div>
								</div>
								<p class="rpub-field-desc">
									<?php esc_html_e( 'Leave blank to block all custom meta access (default). One key per line or comma-separated. Core WordPress, plugin internal, and SEO keys are always blocked. Never whitelist credentials, license data, or raw HTML/shortcode fields. Developers may also use the rpub_allowed_read_meta_keys, rpub_allowed_write_meta_keys, and rpub_blocked_meta_keys filters.', 'royal-publisher' ); ?>
								</p>
								<div id="rpub-write-meta-warn" class="rpub-admin-warn" <?php echo empty( $saved_write_meta ) ? 'hidden' : ''; ?>>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'Custom meta writing is enabled. Non-whitelisted keys are always rejected with HTTP 422 before saving.', 'royal-publisher' ); ?></span>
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
										? __( 'protected/blocked', 'royal-publisher' )
										: __( 'invalid format', 'royal-publisher' );
									$rejected_text_parts[] = $rej_key . ' (' . $rej_reason . ')';
									if ( '_wp_page_template' === $rej_key ) {
										$rejected_has_tpl = true;
									}
								}
								$rejected_message = '';
								if ( ! empty( $rejected_text_parts ) ) {
									$rejected_message = __( 'Skipped meta keys (not saved):', 'royal-publisher' ) . ' ' . implode( ', ', $rejected_text_parts ) . '.';
									if ( $rejected_has_tpl ) {
										$rejected_message .= ' ' . __( 'To set templates such as elementor_canvas securely, enable "Allow setting page template" below and send the "page_template" field instead of "_wp_page_template".', 'royal-publisher' );
									}
								}
								?>
								<div id="rpub-rejected-meta-warn" class="rpub-admin-warn" <?php echo '' === $rejected_message ? 'hidden' : ''; ?>>
									<span>&#9888;</span>
									<span id="rpub-rejected-meta-text"><?php echo esc_html( $rejected_message ); ?></span>
								</div>
							</div>

							<div class="rpub-field">
								<label class="rpub-field-label"><?php esc_html_e( 'Advanced & trusted API options', 'royal-publisher' ); ?></label>
								<div class="rpub-field-row" style="margin-bottom: 12px;">
									<div>
										<label class="rpub-sub-label" for="rpub-meta-max-length"><?php esc_html_e( 'Max meta string length', 'royal-publisher' ); ?></label>
										<div class="rpub-input-group">
											<input id="rpub-meta-max-length" type="number" name="meta_max_length" min="1000" max="200000" step="1000" value="<?php echo esc_attr( (int) $meta_max_length ); ?>" />
											<span class="rpub-input-suffix"><?php esc_html_e( 'chars', 'royal-publisher' ); ?></span>
										</div>
										<p class="rpub-field-desc"><?php esc_html_e( '1,000–200,000 characters per meta value (default 10,000). Increase to 200,000 for large JSON such as _elementor_data.', 'royal-publisher' ); ?></p>
									</div>
								</div>
								<div class="rpub-taxonomy-box">
									<div class="rpub-taxonomy-list">
										<label class="rpub-taxonomy-item" for="rpub-auto-create-terms">
											<input id="rpub-auto-create-terms" type="checkbox" name="auto_create_terms" value="1" <?php checked( $auto_create_terms ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name"><?php esc_html_e( 'Allow creating new categories & taxonomy terms', 'royal-publisher' ); ?></span>
												<span class="rpub-taxonomy-sub"><code>POST /terms</code> &middot; <?php esc_html_e( 'Enables creating terms via API and auto-creating missing category/allowed taxonomy slugs on post create/update', 'royal-publisher' ); ?></span>
											</span>
										</label>
										<label class="rpub-taxonomy-item" for="rpub-relax-featured-filename">
											<input id="rpub-relax-featured-filename" type="checkbox" name="relax_featured_filename" value="1" <?php checked( $relax_featured ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name"><?php esc_html_e( 'Relax featured image filename check', 'royal-publisher' ); ?></span>
												<span class="rpub-taxonomy-sub"><?php esc_html_e( 'When enabled, featured images no longer need to match the post slug exactly. MIME validation and duplicate filename conflicts remain enforced.', 'royal-publisher' ); ?></span>
											</span>
										</label>
										<label class="rpub-taxonomy-item" for="rpub-allow-page-template">
											<input id="rpub-allow-page-template" type="checkbox" name="allow_page_template" value="1" <?php checked( $allow_page_template ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name"><?php esc_html_e( 'Allow setting page template', 'royal-publisher' ); ?></span>
												<span class="rpub-taxonomy-sub"><code>page_template</code> &middot; <?php esc_html_e( 'Lets API requests read and set registered page templates (such as elementor_canvas or elementor_header_footer) using WordPress core validation. _wp_page_template remains blocked in raw meta_fields.', 'royal-publisher' ); ?></span>
											</span>
										</label>
										<label class="rpub-taxonomy-item" for="rpub-allow-menu-management">
											<input id="rpub-allow-menu-management" type="checkbox" name="allow_menu_management" value="1" <?php checked( $allow_menu_management ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name"><?php esc_html_e( 'Allow menu management', 'royal-publisher' ); ?></span>
												<span class="rpub-taxonomy-sub"><code>/menus</code> &middot; <?php esc_html_e( 'Lets API requests list menus and create, update, or delete menu items only (linked pages, categories, and products are never deleted).', 'royal-publisher' ); ?></span>
											</span>
										</label>
										<label class="rpub-taxonomy-item" for="rpub-allow-taxonomy-management">
											<input id="rpub-allow-taxonomy-management" type="checkbox" name="allow_taxonomy_management" value="1" <?php checked( $allow_taxonomy_management ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name"><?php esc_html_e( 'Allow taxonomy term management', 'royal-publisher' ); ?></span>
												<span class="rpub-taxonomy-sub"><code>/taxonomies/{taxonomy}/terms</code> &middot; <?php esc_html_e( 'Lets API requests list and create terms for the whitelisted taxonomies selected below (such as product_cat).', 'royal-publisher' ); ?></span>
											</span>
										</label>
										<div id="rpub-managed-tax-wrap" class="rpub-taxonomy-item--nested" <?php echo $allow_taxonomy_management ? '' : 'hidden'; ?>>
											<div class="rpub-sub-label" style="margin-bottom:6px;"><?php esc_html_e( 'Managed taxonomy whitelist', 'royal-publisher' ); ?></div>
											<div class="rpub-taxonomy-box rpub-taxonomy-box--scroll" style="max-height:180px;">
												<?php if ( empty( $managed_taxonomies ) ) : ?>
													<p class="rpub-taxonomy-empty"><?php esc_html_e( 'No public or UI taxonomies are registered on this site.', 'royal-publisher' ); ?></p>
												<?php else : ?>
													<div class="rpub-taxonomy-list rpub-taxonomy-list--grid">
														<?php foreach ( $managed_taxonomies as $mt_slug => $mt_obj ) : ?>
															<?php
															$mt_label   = self::taxonomy_label( $mt_slug, $mt_obj );
															$mt_count   = wp_count_terms( array( 'taxonomy' => $mt_slug, 'hide_empty' => false ) );
															$mt_count   = is_wp_error( $mt_count ) ? 0 : (int) $mt_count;
															$mt_checked = in_array( $mt_slug, $active_managed_taxonomies, true );
															$mt_id      = 'rpub-managed-tax-' . sanitize_html_class( $mt_slug );
															?>
															<label class="rpub-taxonomy-item" for="<?php echo esc_attr( $mt_id ); ?>">
																<input id="<?php echo esc_attr( $mt_id ); ?>" type="checkbox" name="allowed_managed_taxonomies[]" value="<?php echo esc_attr( $mt_slug ); ?>" <?php checked( $mt_checked ); ?> />
																<span class="rpub-taxonomy-meta">
																	<span class="rpub-taxonomy-name"><?php echo esc_html( $mt_label ); ?></span>
																	<span class="rpub-taxonomy-sub">
																		<code><?php echo esc_html( $mt_slug ); ?></code>
																		&middot;
																		<?php
																		printf(
																			/* translators: %d: number of terms in this taxonomy. */
																			esc_html( _n( '%d term', '%d terms', $mt_count, 'royal-publisher' ) ),
																			(int) $mt_count
																		);
																		?>
																	</span>
																</span>
															</label>
														<?php endforeach; ?>
													</div>
												<?php endif; ?>
											</div>
										</div>
										<label class="rpub-taxonomy-item" for="rpub-allow-elementor-discovery">
											<input id="rpub-allow-elementor-discovery" type="checkbox" name="allow_elementor_discovery" value="1" <?php checked( $allow_elementor_discovery ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name">
													<?php esc_html_e( 'Allow Elementor widget discovery', 'royal-publisher' ); ?>
													<span class="rpub-type-badge"><?php echo $elementor_active ? esc_html__( 'Read-only', 'royal-publisher' ) : esc_html__( 'Elementor inactive', 'royal-publisher' ); ?></span>
												</span>
												<span class="rpub-taxonomy-sub"><code>GET /elementor/widgets</code> &middot; <?php esc_html_e( 'Exposes registered Elementor and addon widgets (including controls, defaults, and options) as read-only metadata.', 'royal-publisher' ); ?></span>
											</span>
										</label>
										<label class="rpub-taxonomy-item" for="rpub-allow-raw-html">
											<input id="rpub-allow-raw-html" type="checkbox" name="allow_raw_html" value="1" <?php checked( $allow_raw_html ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name">
													<?php esc_html_e( 'Allow raw HTML, <style> & <script> in content/meta', 'royal-publisher' ); ?>
													<span class="rpub-type-badge rpub-type-badge--warn"><?php esc_html_e( 'Trusted', 'royal-publisher' ); ?></span>
												</span>
												<span class="rpub-taxonomy-sub"><?php esc_html_e( 'Bypasses wp_kses_post() and preserves raw HTML/CSS/JS inside content and whitelisted meta strings. Requires an author with unfiltered_html.', 'royal-publisher' ); ?></span>
											</span>
										</label>
									</div>
								</div>
								<div id="rpub-raw-html-warn" class="rpub-admin-warn" <?php echo $allow_raw_html ? '' : 'hidden'; ?>>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'Raw HTML/style/script mode is enabled. Only use this with a strictly trusted API key and an Administrator author (unfiltered_html).', 'royal-publisher' ); ?></span>
								</div>
							</div>

							<div class="rpub-field">
								<div class="rpub-field-row">
									<div>
										<label class="rpub-field-label" for="rpub-max-image"><?php esc_html_e( 'Maximum image size', 'royal-publisher' ); ?></label>
										<div class="rpub-input-group">
											<input id="rpub-max-image" type="number" name="max_image_mb" min="1" max="20" step="1" value="<?php echo esc_attr( (int) $settings['max_image_mb'] ); ?>" />
											<span class="rpub-input-suffix">MB</span>
										</div>
										<p class="rpub-field-desc"><?php esc_html_e( 'JPG, PNG and WebP only (1–20 MB).', 'royal-publisher' ); ?></p>
									</div>
									<div>
										<label class="rpub-field-label" for="rpub-hourly-limit"><?php esc_html_e( 'Hourly request limit', 'royal-publisher' ); ?></label>
										<div class="rpub-input-group">
											<input id="rpub-hourly-limit" type="number" name="hourly_limit" min="10" max="5000" step="1" value="<?php echo esc_attr( (int) $rate_limit['limit'] ); ?>" />
											<span class="rpub-input-suffix"><?php esc_html_e( 'req / hour', 'royal-publisher' ); ?></span>
										</div>
										<p class="rpub-field-desc"><?php esc_html_e( 'Per UTC hour for active key (10–5000).', 'royal-publisher' ); ?></p>
									</div>
								</div>
								<div id="rpub-hourly-limit-warn" class="rpub-admin-warn" <?php echo ( (int) $rate_limit['limit'] > 600 ) ? '' : 'hidden'; ?>>
									<span>&#9888;</span>
									<span><?php esc_html_e( 'High hourly limits can increase server CPU and RAM load during bulk image uploads. Keep at 300–600 on shared hosting.', 'royal-publisher' ); ?></span>
								</div>
								<div id="rpub-rate-usage-row" class="rpub-usage-bar <?php echo ( $rate_limit['used'] >= $rate_limit['limit'] ) ? 'rpub-usage-bar--reached' : ''; ?>" <?php echo $has_key ? '' : 'hidden'; ?>>
									<span id="rpub-rate-usage-text">
										<?php
										if ( $rate_limit['used'] >= $rate_limit['limit'] ) {
											printf(
												/* translators: 1: used requests this hour, 2: hourly limit, 3: minutes until UTC hour reset. */
												esc_html__( 'Used this hour: %1$d / %2$d — Limit reached (resets in %3$d min)', 'royal-publisher' ),
												(int) $rate_limit['used'],
												(int) $rate_limit['limit'],
												(int) $rate_limit['reset_in_minutes']
											);
										} else {
											printf(
												/* translators: 1: used requests this hour, 2: hourly limit, 3: minutes until UTC hour reset. */
												esc_html__( 'Used this hour: %1$d / %2$d (resets in %3$d min)', 'royal-publisher' ),
												(int) $rate_limit['used'],
												(int) $rate_limit['limit'],
												(int) $rate_limit['reset_in_minutes']
											);
										}
										?>
									</span>
									<button id="rpub-reset-limit-btn" type="submit" form="rpub-reset-limit-form" class="rpub-btn rpub-btn-secondary rpub-btn-sm">
										<?php esc_html_e( 'Reset counter', 'royal-publisher' ); ?>
									</button>
								</div>
							</div>

							<div class="rpub-actions">
								<button id="rpub-save-btn" type="submit" class="rpub-btn rpub-btn-primary">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
										<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>
									</svg>
									<span><?php esc_html_e( 'Save settings', 'royal-publisher' ); ?></span>
								</button>
							</div>
						</form>
						<form id="rpub-reset-limit-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="rpub_reset_rate_limit" />
							<?php wp_nonce_field( 'rpub_reset_rate_limit' ); ?>
						</form>
					</div>
				</section>

				<!-- Right Sticky Sidebar -->
				<div class="rpub-sidebar">
					<!-- API Key & Connection Card -->
					<section class="rpub-card">
					<div class="rpub-card-head">
						<div class="rpub-card-title-wrap">
							<div class="rpub-card-icon" aria-hidden="true">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>
								</svg>
							</div>
							<div>
								<h2><?php esc_html_e( 'API Key & Endpoint', 'royal-publisher' ); ?></h2>
								<p class="rpub-card-sub"><?php esc_html_e( 'Generate, rotate, or permanently delete the site API key.', 'royal-publisher' ); ?></p>
							</div>
						</div>
					</div>
					<div class="rpub-card-body">
						<div id="rpub-key-panel" class="rpub-key-panel <?php echo $has_key ? 'rpub-key-panel--active' : ''; ?>">
							<?php if ( $has_key ) : ?>
								<div class="rpub-key-panel-top">
									<span class="rpub-badge rpub-badge--success"><?php esc_html_e( 'Active Key', 'royal-publisher' ); ?></span>
									<code class="rpub-key-prefix"><?php echo esc_html( $settings['key_prefix'] . '…' ); ?></code>
								</div>
								<p class="rpub-key-meta">
									<?php
									printf(
										/* translators: %s: creation timestamp. */
										esc_html__( 'Created: %s · SHA-256 hashed', 'royal-publisher' ),
										esc_html( $settings['key_created'] )
									);
									?>
								</p>
							<?php else : ?>
								<div class="rpub-key-panel-top">
									<span class="rpub-badge rpub-badge--muted"><?php esc_html_e( 'No Key', 'royal-publisher' ); ?></span>
								</div>
								<p class="rpub-key-meta"><?php esc_html_e( 'No API key generated yet. Click Generate API key below to create one.', 'royal-publisher' ); ?></p>
							<?php endif; ?>
						</div>

						<p class="rpub-field-desc">
							<?php esc_html_e( 'The full key is displayed once in a popup on this page. Generating a new key invalidates the previous one, and Delete removes it permanently.', 'royal-publisher' ); ?>
						</p>

						<div class="rpub-actions">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-flex;">
								<input type="hidden" name="action" value="rpub_generate_key" />
								<?php wp_nonce_field( 'rpub_generate_key' ); ?>
								<button id="rpub-generate-btn" type="button" class="rpub-btn rpub-btn-primary">
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
										<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>
									</svg>
									<span class="rpub-btn-label"><?php echo $has_key ? esc_html__( 'Rotate API key', 'royal-publisher' ) : esc_html__( 'Generate API key', 'royal-publisher' ); ?></span>
								</button>
							</form>

							<button id="rpub-revoke-btn" type="button" class="rpub-btn rpub-btn-danger-outline" <?php echo $has_key ? '' : 'hidden'; ?>>
								<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
									<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
								</svg>
								<span><?php esc_html_e( 'Delete API key', 'royal-publisher' ); ?></span>
							</button>
						</div>

						<div class="rpub-endpoint-box">
							<label class="rpub-field-label" for="rpub-api-base-input"><?php esc_html_e( 'REST API Base URL', 'royal-publisher' ); ?></label>
							<div class="rpub-copy-row">
								<input id="rpub-api-base-input" type="text" readonly class="rpub-copy-input" value="<?php echo esc_attr( $api_base ); ?>" onclick="this.select();" />
								<button id="rpub-copy-base-btn" type="button" class="rpub-btn rpub-btn-secondary rpub-btn-sm"><?php esc_html_e( 'Copy', 'royal-publisher' ); ?></button>
							</div>
							<div class="rpub-chip-row">
								<span class="rpub-chip"><?php esc_html_e( 'HTTPS Required', 'royal-publisher' ); ?></span>
								<span id="rpub-chip-rate-limit" class="rpub-chip">
									<?php
									printf(
										/* translators: %d: hourly API request limit. */
										esc_html__( '%d req / hour', 'royal-publisher' ),
										(int) $rate_limit['limit']
									);
									?>
								</span>
								<span class="rpub-chip"><?php esc_html_e( 'SHA-256 Key Hash', 'royal-publisher' ); ?></span>
								<span class="rpub-chip"><?php esc_html_e( 'No Delete Endpoint', 'royal-publisher' ); ?></span>
								<span class="rpub-chip"><?php esc_html_e( 'GitHub Auto-Updates', 'royal-publisher' ); ?></span>
							</div>
						</div>
					</div>
					</section>

					<!-- Active Scope & Endpoint Reference Card -->
					<section class="rpub-card">
						<div class="rpub-card-head">
							<div class="rpub-card-title-wrap">
								<div class="rpub-card-icon" aria-hidden="true">
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
										<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
									</svg>
								</div>
								<div>
									<h2><?php esc_html_e( 'Active Scope & Routes', 'royal-publisher' ); ?></h2>
									<p class="rpub-card-sub"><?php esc_html_e( 'Live summary of what this API key can access.', 'royal-publisher' ); ?></p>
								</div>
							</div>
						</div>
						<div class="rpub-card-body rpub-summary-body">
							<div class="rpub-summary-group">
								<div class="rpub-summary-label"><?php esc_html_e( 'Post Types', 'royal-publisher' ); ?></div>
								<div id="rpub-summary-post-types" class="rpub-summary-pills">
									<?php foreach ( $allowed_post_types as $pt_slug ) : ?>
										<span class="rpub-summary-pill <?php echo ( $pt_slug === $default_post_type ) ? 'rpub-summary-pill--default' : ''; ?>">
											<?php echo esc_html( self::post_type_label( $pt_slug ) ); ?>
											<?php if ( $pt_slug === $default_post_type ) : ?>
												<small>(<?php esc_html_e( 'default', 'royal-publisher' ); ?>)</small>
											<?php endif; ?>
										</span>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="rpub-summary-group">
								<div class="rpub-summary-label"><?php esc_html_e( 'Statuses', 'royal-publisher' ); ?></div>
								<div id="rpub-summary-statuses" class="rpub-summary-pills">
									<?php foreach ( $allowed_statuses as $st_slug ) : ?>
										<?php
										$st_cls = 'rpub-summary-pill';
										if ( 'publish' === $st_slug ) {
											$st_cls .= ' rpub-summary-pill--warn';
										} elseif ( $st_slug === $default_status ) {
											$st_cls .= ' rpub-summary-pill--default';
										}
										?>
										<span class="<?php echo esc_attr( $st_cls ); ?>">
											<?php echo esc_html( self::status_label( $st_slug ) ); ?>
											<?php if ( $st_slug === $default_status ) : ?>
												<small>(<?php esc_html_e( 'default', 'royal-publisher' ); ?>)</small>
											<?php endif; ?>
										</span>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="rpub-summary-group">
								<div class="rpub-summary-label"><?php esc_html_e( 'Permissions', 'royal-publisher' ); ?></div>
								<div id="rpub-summary-perms" class="rpub-summary-pills">
									<?php if ( $allow_create ) : ?>
										<span class="rpub-summary-pill rpub-summary-pill--ok"><?php esc_html_e( 'Create', 'royal-publisher' ); ?></span>
									<?php endif; ?>
									<?php if ( $allow_edit ) : ?>
										<span class="rpub-summary-pill rpub-summary-pill--ok"><?php esc_html_e( 'Edit', 'royal-publisher' ); ?></span>
									<?php endif; ?>
									<?php if ( $allow_edit_published ) : ?>
										<span class="rpub-summary-pill rpub-summary-pill--warn"><?php esc_html_e( 'Edit Live', 'royal-publisher' ); ?></span>
									<?php endif; ?>
									<?php if ( ! $allow_create && ! $allow_edit ) : ?>
										<span class="rpub-summary-pill"><?php esc_html_e( 'None', 'royal-publisher' ); ?></span>
									<?php endif; ?>
								</div>
							</div>

							<div class="rpub-summary-group rpub-summary-group--routes">
								<div class="rpub-summary-label"><?php esc_html_e( 'Available Routes', 'royal-publisher' ); ?></div>
								<ul class="rpub-route-list">
									<li><span class="rpub-method rpub-method--get">GET</span><code>/ping</code><span class="rpub-route-note"><?php esc_html_e( 'Status & quota', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--get">GET</span><code>/categories</code><span class="rpub-route-note"><?php esc_html_e( 'List terms', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--get">GET</span><code>/items</code><span class="rpub-route-note"><?php esc_html_e( 'List items', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--get">GET</span><code>/check-slug</code><span class="rpub-route-note"><?php esc_html_e( 'Slug check', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--post">POST</span><code>/media</code><span class="rpub-route-note"><?php esc_html_e( 'Image upload', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--post">POST</span><code>/posts</code><span class="rpub-route-note"><?php esc_html_e( 'Create item', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--get">GET</span><code>/posts/{id}</code><span class="rpub-route-note"><?php esc_html_e( 'Read item', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--post">POST</span><code>/posts/{id}</code><span class="rpub-route-note"><?php esc_html_e( 'Update item', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--get">GET</span><code>/menus</code><span class="rpub-route-note"><?php esc_html_e( 'List menus', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--post">POST</span><code>/menus/{id}/items</code><span class="rpub-route-note"><?php esc_html_e( 'Menu items', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--delete">DEL</span><code>/menus/{id}/items/{item}</code><span class="rpub-route-note"><?php esc_html_e( 'Unlink item', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--get">GET</span><code>/taxonomies/{tax}/terms</code><span class="rpub-route-note"><?php esc_html_e( 'List/create terms', 'royal-publisher' ); ?></span></li>
									<li><span class="rpub-method rpub-method--get">GET</span><code>/elementor/widgets</code><span class="rpub-route-note"><?php esc_html_e( 'Widget schemas', 'royal-publisher' ); ?></span></li>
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
			var genBtn = document.getElementById('rpub-generate-btn');
			if (genBtn && typeof rpubAdmin === 'undefined') {
				genBtn.type = 'submit';
			}
		});
		</script>
		<?php
	}
}
