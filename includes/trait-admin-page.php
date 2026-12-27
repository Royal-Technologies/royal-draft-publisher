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
					'snippetCopied'      => __( 'Copied to clipboard.', 'royal-publisher' ),
					'linkCopied'         => __( 'Public API Docs link copied.', 'royal-publisher' ),
					'publicLinkActive'   => __( 'Public Link Active', 'royal-publisher' ),
					'publicLinkOff'      => __( 'Public Link Off', 'royal-publisher' ),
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
				'allow_public_docs'          => ! empty( $settings['allow_public_docs'] ),
				'public_docs_url'            => self::public_docs_url(),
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

	public static function public_docs_url() {
		return add_query_arg( 'rpub_api_docs', '1', home_url( '/' ) );
	}

	private static function api_docs_badge( $enabled, $label_on = null, $label_off = null ) {
		if ( null === $label_on ) {
			$label_on = __( 'Enabled', 'royal-publisher' );
		}
		if ( null === $label_off ) {
			$label_off = __( 'Disabled', 'royal-publisher' );
		}
		$cls  = $enabled ? 'rpub-badge rpub-badge--success' : 'rpub-badge rpub-badge--muted';
		$text = $enabled ? $label_on : $label_off;
		return '<span class="' . esc_attr( $cls ) . '">' . esc_html( $text ) . '</span>';
	}

	private static function api_docs_data( $args ) {
		$is_public                 = ! empty( $args['is_public'] );
		$api_base                  = isset( $args['api_base'] ) ? (string) $args['api_base'] : rest_url( RPUB_NAMESPACE );
		$base_clean                = untrailingslashit( $api_base );
		$default_post_type         = $is_public ? '<post_type>' : (string) $args['default_post_type'];
		$default_status            = $is_public ? 'draft' : (string) $args['default_status'];
		$hourly_limit              = $is_public ? 0 : (int) $args['hourly_limit'];
		$max_image_mb              = $is_public ? 0 : (int) $args['max_image_mb'];
		$meta_max_length           = $is_public ? 0 : (int) $args['meta_max_length'];
		$auto_create_terms         = ! $is_public && ! empty( $args['auto_create_terms'] );
		$allow_raw_html            = ! $is_public && ! empty( $args['allow_raw_html'] );
		$relax_featured            = ! $is_public && ! empty( $args['relax_featured'] );
		$allow_create              = ! $is_public && ! empty( $args['allow_create'] );
		$allow_edit                = ! $is_public && ! empty( $args['allow_edit'] );
		$allow_edit_published      = ! $is_public && ! empty( $args['allow_edit_published'] );
		$allow_menu_management     = ! $is_public && ! empty( $args['allow_menu_management'] );
		$allow_taxonomy_management = ! $is_public && ! empty( $args['allow_taxonomy_management'] );
		$allow_elementor_discovery = ! $is_public && ! empty( $args['allow_elementor_discovery'] );
		$elementor_active          = ! $is_public && ! empty( $args['elementor_active'] );

		$opt_in_badge = self::api_docs_badge( false, '', __( 'Opt-in', 'royal-publisher' ) );
		$always_badge = self::api_docs_badge( true, __( 'Always on', 'royal-publisher' ) );
		$core_badge   = self::api_docs_badge( true, __( 'Core', 'royal-publisher' ) );

		$rules = array(
			array(
				'title' => __( 'Authentication & Key Hygiene', 'royal-publisher' ),
				'desc'  => __( 'Send your key in the X-RPUB-API-Key header or Authorization: Bearer <key>. Never pass the key in query parameters. Only a SHA-256 hash is stored and verified with hash_equals(). 20 failed attempts from the same IP trigger a 15-minute lockout (HTTP 429).', 'royal-publisher' ),
				'tags'  => array( 'X-RPUB-API-Key', 'Bearer', 'SHA-256' ),
			),
			array(
				'title' => __( 'HTTPS & Author Scope', 'royal-publisher' ),
				'desc'  => __( 'All REST endpoints require HTTPS (is_ssl()); HTTP requests are rejected with HTTP 403. Requests execute as the configured WordPress author account, and edit/publish capabilities are checked dynamically for each enabled post type.', 'royal-publisher' ),
				'tags'  => array( 'HTTPS', 'HTTP 403' ),
			),
			array(
				'title' => __( 'Hourly Rate Limit', 'royal-publisher' ),
				'desc'  => $is_public
					? __( 'Requests are limited per UTC hour bucket (configurable 10–5,000 in Settings, default 120). Exceeding the budget returns HTTP 429 with rate_limit_per_hour, rate_limit_used, and retry_after seconds. Check live quota via GET /ping.', 'royal-publisher' )
					: sprintf(
						/* translators: %d: configured hourly request limit. */
						__( 'Current limit: %d requests per UTC hour bucket (configurable 10–5,000 in Settings). Exceeding the budget returns HTTP 429 with rate_limit_per_hour, rate_limit_used, and retry_after seconds. Check live quota via GET /ping.', 'royal-publisher' ),
						$hourly_limit
					),
				'tags'  => $is_public
					? array( __( '10–5,000 req / hour', 'royal-publisher' ), 'UTC' )
					: array( sprintf( __( '%d req / hour', 'royal-publisher' ), $hourly_limit ), 'UTC' ),
			),
			array(
				'title' => __( 'Post Types, Statuses & Delete Safety', 'royal-publisher' ),
				'desc'  => __( 'Only post types and statuses enabled in Settings may be created, read, or updated. Supported statuses are draft, future, and opt-in publish. private, pending, and trash are always blocked. Changing an existing item\'s post_type is rejected. No post delete or trash endpoint exists.', 'royal-publisher' ),
				'tags'  => array( 'draft', 'future', 'publish' ),
			),
			array(
				'title' => __( 'Slugs & Idempotency', 'royal-publisher' ),
				'desc'  => __( 'Slugs must use lowercase letters, numbers, and single dashes only (max 200 chars); duplicate slugs return HTTP 409. client_request_id must be 8–128 characters ([A-Za-z0-9_-]) and safely returns the original record on retries instead of creating duplicates.', 'royal-publisher' ),
				'tags'  => array( '^[a-z0-9-]+$', 'client_request_id' ),
			),
			array(
				'title' => __( 'Content, Title & Sanitization', 'royal-publisher' ),
				'desc'  => $allow_raw_html
					? __( 'Title: 1–300 chars. Content: required, max 500,000 chars. Trusted raw HTML mode is currently ACTIVE (unfiltered_html author): raw HTML, <style>, and <script> are preserved in content and whitelisted meta strings.', 'royal-publisher' )
					: __( 'Title: 1–300 chars. Content: required, max 500,000 chars. Shortcodes are stripped and HTML is sanitized with wp_kses_post() and a safe core Gutenberg block whitelist unless raw HTML mode is enabled for an unfiltered_html author.', 'royal-publisher' ),
				'tags'  => array( 'max 300 title', 'max 500k content' ),
			),
			array(
				'title' => __( 'Scheduling & post_date Rules', 'royal-publisher' ),
				'desc'  => __( 'post_date must be formatted as Y-m-d H:i:s in the site timezone. Status "future" strictly requires a date at least 2 minutes (120s) ahead so WordPress never auto-publishes immediately. Status "publish" rejects future dates more than 2 minutes ahead (HTTP 422).', 'royal-publisher' ),
				'tags'  => array( 'Y-m-d H:i:s', '> 120s buffer' ),
			),
			array(
				'title' => __( 'Media Uploads & Featured Image Rule', 'royal-publisher' ),
				'desc'  => $is_public
					? __( 'Upload via multipart field "file" (JPG, PNG, or WebP only, configurable 1–20 MB, default 5 MB). Filenames must match ^[a-z0-9][a-z0-9_-]*\\.(jpg|jpeg|png|webp)$ (no dots in stem). Existing filenames return HTTP 409 with no silent renames. Featured image filename stem must match the post slug unless relaxed in Settings.', 'royal-publisher' )
					: sprintf(
						/* translators: 1: max image MB, 2: filename matching rule description. */
						__( 'Upload via multipart field "file" (JPG, PNG, or WebP only, max %1$d MB). Filenames must match ^[a-z0-9][a-z0-9_-]*\\.(jpg|jpeg|png|webp)$ (no dots in stem). Existing filenames return HTTP 409 with no silent renames. %2$s', 'royal-publisher' ),
						$max_image_mb,
						$relax_featured
							? __( 'Featured image filename check is currently RELAXED (does not need to match post slug).', 'royal-publisher' )
							: __( 'Featured image filename stem must exactly match the post slug.', 'royal-publisher' )
					),
				'tags'  => $is_public
					? array( 'JPG/PNG/WebP', __( '1–20 MB max', 'royal-publisher' ) )
					: array( 'JPG/PNG/WebP', sprintf( '%d MB max', $max_image_mb ) ),
			),
			array(
				'title' => __( 'Categories, Tags & Custom Taxonomies', 'royal-publisher' ),
				'desc'  => $auto_create_terms
					? __( 'category_slugs (max 10) is required when the post type supports category; tags (max 20) are optional when supported. Custom taxonomies accept existing or new slugs via <taxonomy>_slugs or taxonomies (never both, max 20 slugs each). Auto-create terms is currently ENABLED.', 'royal-publisher' )
					: __( 'category_slugs (max 10) is required when the post type supports category and terms must already exist (unless term auto-creation is enabled). tags (max 20) may be created automatically when supported. Enabled custom taxonomies accept existing term slugs via <taxonomy>_slugs or taxonomies (never both, max 20 slugs each). Pass [] on update to clear.', 'royal-publisher' ),
				'tags'  => array( 'category_slugs', 'taxonomies' ),
			),
			array(
				'title' => __( 'Custom Meta & Page Templates', 'royal-publisher' ),
				'desc'  => $is_public
					? __( 'meta_fields must be a JSON object (not a list) containing only whitelisted writable keys. Blocked or non-whitelisted keys fail atomically with HTTP 422 and rejected_keys. Max depth: 3, max array items: 100, max string length: 1,000–200,000 chars (default 10,000). Booleans are saved as "1"/"0". _wp_page_template is always blocked in meta_fields — use the dedicated page_template field instead.', 'royal-publisher' )
					: sprintf(
						/* translators: %s: formatted max meta character length. */
						__( 'meta_fields must be a JSON object (not a list) containing only whitelisted writable keys. Blocked or non-whitelisted keys fail atomically with HTTP 422 and rejected_keys. Max depth: 3, max array items: 100, max string length: %s chars. Booleans are saved as "1"/"0". _wp_page_template is always blocked in meta_fields — use the dedicated page_template field instead.', 'royal-publisher' ),
						number_format_i18n( $meta_max_length )
					),
				'tags'  => array( 'meta_fields', 'page_template' ),
			),
		);

		$endpoints = array(
			array(
				'method' => 'GET',
				'route'  => '/ping',
				'status' => $always_badge,
				'params' => __( 'No parameters.', 'royal-publisher' ),
				'notes'  => __( 'Verifies key, author, allowed post types (with page_templates), statuses, permissions, custom/managed taxonomies, meta whitelists, SEO plugin, image limit, Elementor status, and live hourly quota.', 'royal-publisher' ),
			),
			array(
				'method' => 'GET',
				'route'  => '/categories',
				'status' => $always_badge,
				'params' => __( 'No parameters (returns up to 200 categories, including empty ones).', 'royal-publisher' ),
				'notes'  => __( 'Returns id, name, slug, parent, and count for each category.', 'royal-publisher' ),
			),
			array(
				'method' => 'POST',
				'route'  => '/terms',
				'status' => $is_public ? $opt_in_badge : self::api_docs_badge( $auto_create_terms ),
				'params' => __( 'Required: name (1–200). Optional: taxonomy (default category; supports category, post_tag, enabled custom taxonomies), slug, parent (ID or slug, hierarchical only), description (≤1,000).', 'royal-publisher' ),
				'notes'  => __( 'Idempotent by slug. Requires "Allow creating new categories & taxonomy terms".', 'royal-publisher' ),
			),
			array(
				'method' => 'GET',
				'route'  => '/items',
				'status' => $always_badge,
				'params' => __( 'Optional: post_type (default configured type), status (publish|draft|future|pending, default publish), page (default 1), per_page (1–200, default 100).', 'royal-publisher' ),
				'notes'  => __( 'Paginated list ordered by ID ascending. Includes page_template, featured_image_url, whitelisted meta, total, and total_pages.', 'royal-publisher' ),
			),
			array(
				'method' => 'GET',
				'route'  => '/check-slug',
				'status' => $always_badge,
				'params' => __( 'Required: slug. Optional: post_type (checks all enabled post types when omitted).', 'royal-publisher' ),
				'notes'  => __( 'Reports exists, matching posts, checked_post_types, and page_exists.', 'royal-publisher' ),
			),
			array(
				'method' => 'POST',
				'route'  => '/media',
				'status' => $always_badge,
				'params' => __( 'Multipart required: file (JPG/PNG/WebP). Optional: alt_text, title, caption, purpose (featured|inline), client_request_id.', 'royal-publisher' ),
				'notes'  => __( 'No dots in filename stem, disables "-scaled" rename, returns HTTP 409 on exact duplicate filename.', 'royal-publisher' ),
			),
			array(
				'method' => 'POST',
				'route'  => '/posts',
				'status' => $is_public ? $core_badge : self::api_docs_badge( $allow_create ),
				'params' => __( 'Required: title, content, slug, client_request_id (+ category_slugs when supported). Optional: post_type, status, post_date, excerpt, tags, taxonomies or <tax>_slugs, page_template, featured_media_id, seo_title, meta_description, focus_keyword, meta_fields.', 'royal-publisher' ),
				'notes'  => __( 'Returns HTTP 201 on create or HTTP 200 (idempotent: true) on retry. meta_fields are validated atomically before insert (returns meta_updated; _elementor_* writes regenerate Elementor CSS and report elementor_css).', 'royal-publisher' ),
			),
			array(
				'method' => 'GET',
				'route'  => '/posts/{id}',
				'status' => $always_badge,
				'params' => __( 'Path: id (integer).', 'royal-publisher' ),
				'notes'  => __( 'Scoped to enabled post types (draft, pending, publish, future). Returns full summary, taxonomies, page_template, SEO, and whitelisted meta.', 'royal-publisher' ),
			),
			array(
				'method' => 'POST',
				'route'  => '/posts/{id}',
				'status' => $is_public ? $core_badge : self::api_docs_badge( $allow_edit, $allow_edit_published ? __( 'Enabled (+Live)', 'royal-publisher' ) : __( 'Enabled', 'royal-publisher' ) ),
				'params' => __( 'Optional: title, content, slug, excerpt, status, post_date, category_slugs, tags, taxonomies or <tax>_slugs, page_template, featured_media_id, seo_title, meta_description, focus_keyword, meta_fields.', 'royal-publisher' ),
				'notes'  => __( 'Updating live published items requires "Allow editing already-published items". Meta-only updates skip wp_update_post(). Writing _elementor_* meta clears caches and regenerates Elementor CSS (elementor_css).', 'royal-publisher' ),
			),
			array(
				'method' => 'GET',
				'route'  => '/menus',
				'status' => $is_public ? $opt_in_badge : self::api_docs_badge( $allow_menu_management ),
				'params' => __( 'No parameters.', 'royal-publisher' ),
				'notes'  => __( 'Lists navigation menus with id, name, slug, locations[], and item_count.', 'royal-publisher' ),
			),
			array(
				'method' => 'GET',
				'route'  => '/menus/{menu_id}/items',
				'status' => $is_public ? $opt_in_badge : self::api_docs_badge( $allow_menu_management ),
				'params' => __( 'Path: menu_id (integer).', 'royal-publisher' ),
				'notes'  => __( 'Lists menu items ordered by menu_order, including design, dropdown_width, dropdown_height, dropdown_padding, html_block_id, and mega_menu (with theme _menu_item_* meta).', 'royal-publisher' ),
			),
			array(
				'method' => 'POST',
				'route'  => '/menus/{menu_id}/items',
				'status' => $is_public ? $opt_in_badge : self::api_docs_badge( $allow_menu_management ),
				'params' => __( 'Required: url OR (object_type + object_id). Optional: title (required for custom url), parent_id, menu_order, css_classes[] (≤50), target (""|_blank|_self), attr_title (≤200), description (≤1,000), design/dropdown_design (default|full-width|full-height|set-sizes|sized|aside), dropdown_width, dropdown_height, dropdown_padding, html_block_id, mega_menu {enabled, columns 0–12, layout}, client_request_id.', 'royal-publisher' ),
				'notes'  => __( 'Writes theme _menu_item_design/width/height/padding/block meta (auto-setting design=full-width when mega_menu.enabled=true). Returns HTTP 201 on create or HTTP 200 on idempotent retry.', 'royal-publisher' ),
			),
			array(
				'method' => 'POST',
				'route'  => '/menus/{menu_id}/items/{item_id}',
				'status' => $is_public ? $opt_in_badge : self::api_docs_badge( $allow_menu_management ),
				'params' => __( 'Optional: title, url, object_type, object_id, parent_id, menu_order, css_classes[], target, attr_title, description, design/dropdown_design, dropdown_width, dropdown_height, dropdown_padding, html_block_id, mega_menu.', 'royal-publisher' ),
				'notes'  => __( 'Updates an existing nav_menu_item and returns the full formatted item. Unknown-only payloads return HTTP 422 listing accepted_fields.', 'royal-publisher' ),
			),
			array(
				'method' => 'DELETE',
				'route'  => '/menus/{menu_id}/items/{item_id}',
				'status' => $is_public ? $opt_in_badge : self::api_docs_badge( $allow_menu_management ),
				'params' => __( 'Path: menu_id, item_id. Alias: POST /menus/{menu_id}/items/{item_id}/delete.', 'royal-publisher' ),
				'notes'  => __( 'Deletes only the nav_menu_item record. Never deletes the linked page, post, product, or taxonomy term.', 'royal-publisher' ),
			),
			array(
				'method' => 'GET',
				'route'  => '/taxonomies/{taxonomy}/terms',
				'status' => $is_public ? $opt_in_badge : self::api_docs_badge( $allow_taxonomy_management ),
				'params' => __( 'Optional: per_page (1–500, default 200), page (default 1), hide_empty (bool), search, parent.', 'royal-publisher' ),
				'notes'  => __( 'Taxonomy must be enabled in the Managed taxonomy whitelist.', 'royal-publisher' ),
			),
			array(
				'method' => 'POST',
				'route'  => '/taxonomies/{taxonomy}/terms',
				'status' => $is_public ? $opt_in_badge : self::api_docs_badge( $allow_taxonomy_management ),
				'params' => __( 'Required: name (1–200). Optional: slug, parent_id (or parent), description (≤1,000), client_request_id.', 'royal-publisher' ),
				'notes'  => __( 'Idempotent by client_request_id and slug. Returns term object including public link.', 'royal-publisher' ),
			),
			array(
				'method' => 'GET',
				'route'  => '/elementor/widgets',
				'status' => $is_public
					? $opt_in_badge
					: self::api_docs_badge(
						$allow_elementor_discovery && $elementor_active,
						__( 'Enabled', 'royal-publisher' ),
						$allow_elementor_discovery ? __( 'Elementor inactive', 'royal-publisher' ) : __( 'Disabled', 'royal-publisher' )
					),
				'params' => __( 'Optional: search (or q, matches name/title/categories), category, widget_type (or widget, comma-separated), page (default 1), limit/per_page (default 200, max 500 lightweight; max 25 with controls), controls/include_controls (bool).', 'royal-publisher' ),
				'notes'  => __( 'Read-only discovery. Returns lightweight metadata by default with pagination (total, total_pages, has_more). Controls load only when controls=1 or widget/widget_type is given; large font/icons/icon option lists are skipped.', 'royal-publisher' ),
			),
		);

		$status_codes = array(
			array( '200', 'rpub-badge--success', __( 'OK — Request succeeded (including idempotent retries returning existing resources).', 'royal-publisher' ) ),
			array( '201', 'rpub-badge--success', __( 'Created — New post, media item, term, or menu item was created.', 'royal-publisher' ) ),
			array( '401', 'rpub-badge--danger', __( 'Unauthorized — Missing or invalid API key.', 'royal-publisher' ) ),
			array( '403', 'rpub-badge--danger', __( 'Forbidden — HTTP used instead of HTTPS, API disabled, capability missing, or opt-in feature disabled.', 'royal-publisher' ) ),
			array( '404', 'rpub-badge--warn', __( 'Not Found — Post, menu, menu item, or taxonomy not found (or Elementor inactive).', 'royal-publisher' ) ),
			array( '409', 'rpub-badge--warn', __( 'Conflict — Duplicate post slug, exact duplicate media filename, or disallowed status update.', 'royal-publisher' ) ),
			array( '422', 'rpub-badge--warn', __( 'Unprocessable — Validation error (bad slug/date/image, missing category, disallowed meta key or template).', 'royal-publisher' ) ),
			array( '429', 'rpub-badge--danger', __( 'Too Many Requests — Hourly request quota exhausted or IP locked after 20 failed auth attempts.', 'royal-publisher' ) ),
			array( '500', 'rpub-badge--danger', __( 'Server Error — File move, attachment creation, or WordPress write failure.', 'royal-publisher' ) ),
		);

		$examples = array(
			array(
				'id'    => 'rpub-ex-ping',
				'title' => __( '1. Verify connection & quota', 'royal-publisher' ),
				'code'  => "curl -sS \\\n  -H \"X-RPUB-API-Key: YOUR_API_KEY\" \\\n  \"" . $base_clean . "/ping\"",
			),
			array(
				'id'    => 'rpub-ex-media',
				'title' => __( '2. Upload featured image', 'royal-publisher' ),
				'code'  => "curl -sS -X POST \\\n  -H \"X-RPUB-API-Key: YOUR_API_KEY\" \\\n  -F \"file=@my-post-slug.webp\" \\\n  -F \"alt_text=Featured image description\" \\\n  -F \"purpose=featured\" \\\n  \"" . $base_clean . "/media\"",
			),
			array(
				'id'    => 'rpub-ex-create',
				'title' => __( '3. Create item', 'royal-publisher' ),
				'code'  => "curl -sS -X POST \\\n  -H \"X-RPUB-API-Key: YOUR_API_KEY\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\n    \"title\": \"Example Post Title\",\n    \"slug\": \"example-post-slug\",\n    \"content\": \"<p>Post body content.</p>\",\n    \"status\": \"" . $default_status . "\",\n    \"post_type\": \"" . $default_post_type . "\",\n    \"category_slugs\": [\"news\"],\n    \"client_request_id\": \"req_example_0001\"\n  }' \\\n  \"" . $base_clean . "/posts\"",
			),
			array(
				'id'    => 'rpub-ex-update',
				'title' => __( '4. Update item & whitelisted meta', 'royal-publisher' ),
				'code'  => "curl -sS -X POST \\\n  -H \"X-RPUB-API-Key: YOUR_API_KEY\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\n    \"excerpt\": \"Updated excerpt text.\",\n    \"meta_fields\": { \"your_whitelisted_key\": \"value\" }\n  }' \\\n  \"" . $base_clean . "/posts/123\"",
			),
		);

		return array(
			'rules'        => $rules,
			'endpoints'    => $endpoints,
			'status_codes' => $status_codes,
			'examples'     => $examples,
		);
	}

	private static function render_api_docs_sections( $data ) {
		?>
			<!-- Core Rules Grid -->
			<section class="rpub-card">
				<div class="rpub-card-head">
					<div class="rpub-card-title-wrap">
						<div class="rpub-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Core Rules & Constraints', 'royal-publisher' ); ?></h2>
							<p class="rpub-card-sub"><?php esc_html_e( 'Enforced server-side on every REST request.', 'royal-publisher' ); ?></p>
						</div>
					</div>
				</div>
				<div class="rpub-card-body">
					<div class="rpub-docs-rules-grid">
						<?php foreach ( $data['rules'] as $rule ) : ?>
							<article class="rpub-docs-rule">
								<div class="rpub-docs-rule-head">
									<h3><?php echo esc_html( $rule['title'] ); ?></h3>
									<div class="rpub-docs-rule-tags">
										<?php foreach ( $rule['tags'] as $tag ) : ?>
											<code><?php echo esc_html( $tag ); ?></code>
										<?php endforeach; ?>
									</div>
								</div>
								<p><?php echo esc_html( $rule['desc'] ); ?></p>
							</article>
						<?php endforeach; ?>
					</div>
				</div>
			</section>

			<!-- Endpoints Table -->
			<section class="rpub-card">
				<div class="rpub-card-head">
					<div class="rpub-card-title-wrap">
						<div class="rpub-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Endpoints Reference', 'royal-publisher' ); ?></h2>
							<p class="rpub-card-sub"><?php esc_html_e( 'All routes are relative to the REST API Base URL above.', 'royal-publisher' ); ?></p>
						</div>
					</div>
				</div>
				<div class="rpub-table-wrap">
					<table class="rpub-table rpub-docs-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Endpoint', 'royal-publisher' ); ?></th>
								<th><?php esc_html_e( 'Status', 'royal-publisher' ); ?></th>
								<th><?php esc_html_e( 'Parameters & Behavior', 'royal-publisher' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $data['endpoints'] as $ep ) : ?>
								<?php
								$method_class = 'rpub-method--get';
								if ( 'POST' === $ep['method'] ) {
									$method_class = 'rpub-method--post';
								} elseif ( 'DELETE' === $ep['method'] ) {
									$method_class = 'rpub-method--delete';
								}
								?>
								<tr>
									<td class="rpub-docs-ep-cell">
										<span class="rpub-method <?php echo esc_attr( $method_class ); ?>"><?php echo esc_html( $ep['method'] ); ?></span>
										<code class="rpub-docs-route"><?php echo esc_html( $ep['route'] ); ?></code>
									</td>
									<td class="rpub-docs-status-cell">
										<?php echo $ep['status']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside api_docs_badge(). ?>
									</td>
									<td>
										<div class="rpub-docs-ep-params"><?php echo esc_html( $ep['params'] ); ?></div>
										<div class="rpub-docs-ep-notes"><?php echo esc_html( $ep['notes'] ); ?></div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>

			<!-- Quick Examples -->
			<section class="rpub-card">
				<div class="rpub-card-head">
					<div class="rpub-card-title-wrap">
						<div class="rpub-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<polyline points="4 17 10 11 4 5"/><line x1="12" y1="19" x2="20" y2="19"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'Quick Examples (cURL)', 'royal-publisher' ); ?></h2>
							<p class="rpub-card-sub"><?php esc_html_e( 'Replace YOUR_API_KEY with your generated key.', 'royal-publisher' ); ?></p>
						</div>
					</div>
				</div>
				<div class="rpub-card-body">
					<div class="rpub-docs-examples-grid">
						<?php foreach ( $data['examples'] as $ex ) : ?>
							<div class="rpub-docs-code-card">
								<div class="rpub-docs-code-head">
									<span><?php echo esc_html( $ex['title'] ); ?></span>
									<button type="button" class="rpub-btn rpub-btn-secondary rpub-btn-sm" data-copy-target="<?php echo esc_attr( $ex['id'] ); ?>"><?php esc_html_e( 'Copy', 'royal-publisher' ); ?></button>
								</div>
								<pre id="<?php echo esc_attr( $ex['id'] ); ?>" class="rpub-docs-pre"><?php echo esc_html( $ex['code'] ); ?></pre>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</section>

			<!-- Response Format & Status Codes -->
			<div class="rpub-dash-grid">
				<section class="rpub-card">
					<div class="rpub-card-head">
						<div class="rpub-card-title-wrap">
							<div class="rpub-card-icon" aria-hidden="true">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>
								</svg>
							</div>
							<div>
								<h2><?php esc_html_e( 'Response Envelopes', 'royal-publisher' ); ?></h2>
								<p class="rpub-card-sub"><?php esc_html_e( 'Standard success and WordPress REST error JSON shapes.', 'royal-publisher' ); ?></p>
							</div>
						</div>
					</div>
					<div class="rpub-card-body rpub-docs-envelopes">
						<div>
							<div class="rpub-sub-label"><?php esc_html_e( 'Success', 'royal-publisher' ); ?></div>
							<pre class="rpub-docs-pre"><?php echo esc_html( "{\n  \"success\": true,\n  \"data\": { ... }\n}" ); ?></pre>
						</div>
						<div>
							<div class="rpub-sub-label"><?php esc_html_e( 'Error (WP_Error)', 'royal-publisher' ); ?></div>
							<pre class="rpub-docs-pre"><?php echo esc_html( "{\n  \"code\": \"rpub_invalid_slug\",\n  \"message\": \"Slug must be lowercase letters, numbers and single dashes only.\",\n  \"data\": { \"status\": 422 }\n}" ); ?></pre>
						</div>
						<p class="rpub-field-desc">
							<?php esc_html_e( 'Developer filter hooks for custom meta: rpub_allowed_read_meta_keys, rpub_allowed_write_meta_keys, rpub_blocked_meta_keys, rpub_sanitize_meta_value, rpub_format_meta_value. Mega-menu hooks: rpub_read_menu_item_mega_menu, rpub_save_menu_item_mega_menu.', 'royal-publisher' ); ?>
						</p>
					</div>
				</section>

				<section class="rpub-card">
					<div class="rpub-card-head">
						<div class="rpub-card-title-wrap">
							<div class="rpub-card-icon" aria-hidden="true">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
								</svg>
							</div>
							<div>
								<h2><?php esc_html_e( 'HTTP Status Codes', 'royal-publisher' ); ?></h2>
								<p class="rpub-card-sub"><?php esc_html_e( 'Key status codes returned by Royal Publisher.', 'royal-publisher' ); ?></p>
							</div>
						</div>
					</div>
					<div class="rpub-table-wrap">
						<table class="rpub-table">
							<tbody>
								<?php foreach ( $data['status_codes'] as $sc ) : ?>
									<tr>
										<td style="width:76px;"><span class="rpub-badge <?php echo esc_attr( $sc[1] ); ?>"><?php echo esc_html( $sc[0] ); ?></span></td>
										<td><?php echo esc_html( $sc[2] ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</section>
			</div>
		<?php
	}

	public static function maybe_render_public_api_docs() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read-only documentation query flag.
		if ( ! isset( $_GET['rpub_api_docs'] ) || '1' !== (string) wp_unslash( $_GET['rpub_api_docs'] ) ) {
			return;
		}
		$settings = self::settings();
		if ( empty( $settings['allow_public_docs'] ) ) {
			global $wp_query;
			if ( isset( $wp_query ) && is_object( $wp_query ) && method_exists( $wp_query, 'set_404' ) ) {
				$wp_query->set_404();
			}
			status_header( 404 );
			nocache_headers();
			return;
		}

		$api_base  = rest_url( RPUB_NAMESPACE );
		$site_name = get_bloginfo( 'name' );
		$data      = self::api_docs_data(
			array(
				'is_public' => true,
				'api_base'  => $api_base,
			)
		);

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Content-Type-Options: nosniff' );

		$copied_label = __( 'Copied!', 'royal-publisher' );
		$copy_label   = __( 'Copy', 'royal-publisher' );
		$doc_title    = sprintf(
			/* translators: %s: site name. */
			__( 'API Rules & Reference — %s', 'royal-publisher' ),
			$site_name
		);
		?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="robots" content="noindex,nofollow" />
<title><?php echo esc_html( $doc_title ); ?></title>
<style>
:root{--rpub-primary:#4f46e5;--rpub-primary-hover:#4338ca;--rpub-bg:#f8fafc;--rpub-card:#fff;--rpub-border:#e2e8f0;--rpub-text:#0f172a;--rpub-muted:#64748b;--rpub-success:#059669;--rpub-success-bg:#ecfdf5;--rpub-danger:#dc2626;--rpub-danger-bg:#fef2f2;--rpub-warning:#d97706;--rpub-warning-bg:#fffbeb;--rpub-radius:14px}
*{box-sizing:border-box}
body{margin:0;background:var(--rpub-bg);color:var(--rpub-text);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;line-height:1.5;-webkit-font-smoothing:antialiased}
.rpub-pub-wrap{max-width:1160px;margin:0 auto;padding:28px 20px 52px}
.rpub-hero{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:20px;background:linear-gradient(135deg,#1e1b4b 0%,#3730a3 55%,#2c4bff 100%);color:#fff;padding:26px 28px;border-radius:16px;box-shadow:0 12px 30px rgba(44,75,255,.18);margin-bottom:22px}
.rpub-hero-left{display:flex;align-items:center;gap:16px;max-width:740px}
.rpub-hero-logo{width:52px;height:52px;border-radius:14px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.24);display:flex;align-items:center;justify-content:center;flex-shrink:0}
.rpub-hero-title-row{display:flex;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:6px}
.rpub-hero-title-row h1{margin:0;font-size:22px;font-weight:700;line-height:1.2}
.rpub-ver-pill{font-size:11px;font-weight:700;background:rgba(255,255,255,.16);padding:3px 10px;border-radius:999px;color:#e0e7ff}
.rpub-hero-sub{margin:0;font-size:13.5px;color:rgba(255,255,255,.88)}
.rpub-docs-stack{display:flex;flex-direction:column;gap:20px}
.rpub-card{background:var(--rpub-card);border:1px solid var(--rpub-border);border-radius:var(--rpub-radius);box-shadow:0 2px 10px rgba(15,23,42,.04);overflow:hidden}
.rpub-card-head{padding:18px 22px;border-bottom:1px solid var(--rpub-border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;background:#fcfdff}
.rpub-card-title-wrap{display:flex;align-items:center;gap:10px}
.rpub-card-icon{width:34px;height:34px;border-radius:9px;background:#eef2ff;color:var(--rpub-primary);display:flex;align-items:center;justify-content:center;flex-shrink:0}
.rpub-card-head h2{margin:0;font-size:15.5px;font-weight:700}
.rpub-card-sub{font-size:12.5px;color:var(--rpub-muted);margin:2px 0 0}
.rpub-card-body{padding:22px}
.rpub-field-label{display:block;font-size:13px;font-weight:600;margin-bottom:7px}
.rpub-sub-label{display:block;font-size:12px;font-weight:600;color:#334155;margin-bottom:5px}
.rpub-field-desc{margin:0;font-size:12.5px;color:var(--rpub-muted);line-height:1.5}
.rpub-docs-base-grid,.rpub-docs-rules-grid,.rpub-docs-examples-grid,.rpub-dash-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.rpub-copy-row{display:flex;align-items:center;gap:8px}
.rpub-copy-input{flex:1;min-width:0;height:38px;padding:0 11px;border-radius:8px;border:1px solid var(--rpub-border);background:var(--rpub-bg);font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12.5px;color:var(--rpub-text)}
.rpub-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;height:36px;padding:0 14px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;color:var(--rpub-text);font-size:12.5px;font-weight:600;cursor:pointer;text-decoration:none}
.rpub-btn:hover{background:var(--rpub-bg);border-color:#94a3b8}
.rpub-btn-sm{height:30px;padding:0 11px;font-size:12px}
.rpub-docs-header-box{display:flex;align-items:center;flex-wrap:wrap;gap:8px;min-height:38px;padding:6px 11px;border-radius:8px;border:1px solid var(--rpub-border);background:var(--rpub-bg);font-size:12px;color:var(--rpub-muted)}
.rpub-docs-header-box code{background:#fff;border:1px solid var(--rpub-border);padding:2px 7px;border-radius:5px;font-size:11.5px;font-weight:600;color:var(--rpub-text)}
.rpub-pub-note{margin-top:16px;padding:11px 14px;border-radius:9px;background:#eef2ff;border:1px solid #c7d2fe;color:#3730a3;font-size:12.5px;line-height:1.5}
.rpub-pub-note code{background:#fff;padding:1px 5px;border-radius:4px;font-size:11.5px;color:#1e1b4b}
.rpub-docs-rule{padding:14px 16px;border-radius:11px;border:1px solid var(--rpub-border);background:var(--rpub-bg)}
.rpub-docs-rule-head{display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:6px}
.rpub-docs-rule h3{margin:0;font-size:13.5px;font-weight:700;line-height:1.35}
.rpub-docs-rule-tags{display:inline-flex;flex-wrap:wrap;gap:5px}
.rpub-docs-rule-tags code{background:#eef2ff;border:1px solid #c7d2fe;color:#3730a3;padding:1px 6px;border-radius:5px;font-size:10.5px;font-weight:600}
.rpub-docs-rule p{margin:0;font-size:12.5px;line-height:1.5;color:#475569}
.rpub-table-wrap{overflow-x:auto}
.rpub-table{width:100%;border-collapse:collapse;font-size:13px}
.rpub-table th{text-align:left;padding:12px 16px;font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--rpub-muted);background:var(--rpub-bg);border-bottom:1px solid var(--rpub-border)}
.rpub-table td{padding:12px 16px;border-bottom:1px solid #f1f5f9;vertical-align:middle}
.rpub-table tbody tr:last-child td{border-bottom:none}
.rpub-docs-ep-cell,.rpub-docs-status-cell{white-space:nowrap;vertical-align:top}
.rpub-method{display:inline-flex;align-items:center;justify-content:center;min-width:44px;padding:2px 6px;border-radius:5px;font-size:10px;font-weight:700;letter-spacing:.03em;margin-right:7px}
.rpub-method--get{background:#dbeafe;color:#1e40af}
.rpub-method--post{background:#dcfce7;color:#166534}
.rpub-method--delete{background:#fee2e2;color:#991b1b}
.rpub-docs-route{font-size:12px;font-weight:700;background:#f1f5f9;padding:2px 6px;border-radius:5px}
.rpub-docs-ep-params{font-size:12.5px;font-weight:600;margin-bottom:3px}
.rpub-docs-ep-notes{font-size:12px;color:var(--rpub-muted)}
.rpub-badge{display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:700}
.rpub-badge--success{background:#d1fae5;color:#065f46}
.rpub-badge--warn{background:#fef3c7;color:#92400e}
.rpub-badge--danger{background:#fee2e2;color:#991b1b}
.rpub-badge--muted{background:#e2e8f0;color:#475569}
.rpub-docs-code-card{border:1px solid var(--rpub-border);border-radius:11px;overflow:hidden;background:#0f172a}
.rpub-docs-code-head{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 12px;background:#1e293b;border-bottom:1px solid rgba(255,255,255,.08);color:#e2e8f0;font-size:12px;font-weight:600}
.rpub-docs-code-head .rpub-btn-sm{height:28px;padding:0 10px;font-size:11.5px}
.rpub-docs-pre{margin:0;padding:13px 14px;background:#0f172a;color:#e2e8f0;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;line-height:1.5;overflow-x:auto;border-radius:8px;white-space:pre}
.rpub-docs-code-card .rpub-docs-pre{border-radius:0}
.rpub-docs-envelopes{display:flex;flex-direction:column;gap:14px}
.rpub-pub-footer{margin-top:26px;text-align:center;font-size:12px;color:var(--rpub-muted)}
@media (max-width:860px){.rpub-docs-base-grid,.rpub-docs-rules-grid,.rpub-docs-examples-grid,.rpub-dash-grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="rpub-pub-wrap">
	<header class="rpub-hero">
		<div class="rpub-hero-left">
			<div class="rpub-hero-logo" aria-hidden="true">
				<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
				</svg>
			</div>
			<div>
				<div class="rpub-hero-title-row">
					<h1><?php esc_html_e( 'Royal Publisher API Reference', 'royal-publisher' ); ?></h1>
					<span class="rpub-ver-pill">v<?php echo esc_html( RPUB_VERSION ); ?></span>
				</div>
				<p class="rpub-hero-sub"><?php echo esc_html( sprintf( __( 'Public REST API rules, endpoints, and request examples for %s.', 'royal-publisher' ), $site_name ) ); ?></p>
			</div>
		</div>
	</header>

	<main class="rpub-docs-stack">
		<section class="rpub-card">
			<div class="rpub-card-head">
				<div class="rpub-card-title-wrap">
					<div class="rpub-card-icon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
						</svg>
					</div>
					<div>
						<h2><?php esc_html_e( 'Connection & Authentication', 'royal-publisher' ); ?></h2>
						<p class="rpub-card-sub"><?php esc_html_e( 'HTTPS is required. Authenticate every request using an API key header.', 'royal-publisher' ); ?></p>
					</div>
				</div>
			</div>
			<div class="rpub-card-body">
				<div class="rpub-docs-base-grid">
					<div>
						<label class="rpub-field-label" for="rpub-docs-api-base"><?php esc_html_e( 'REST API Base URL', 'royal-publisher' ); ?></label>
						<div class="rpub-copy-row">
							<input id="rpub-docs-api-base" type="text" readonly class="rpub-copy-input" value="<?php echo esc_attr( $api_base ); ?>" onclick="this.select();" />
							<button type="button" class="rpub-btn rpub-btn-sm" data-copy-target="rpub-docs-api-base"><?php echo esc_html( $copy_label ); ?></button>
						</div>
					</div>
					<div>
						<label class="rpub-field-label"><?php esc_html_e( 'Authentication Header', 'royal-publisher' ); ?></label>
						<div class="rpub-docs-header-box">
							<code>X-RPUB-API-Key: &lt;your-key&gt;</code>
							<span><?php esc_html_e( 'or', 'royal-publisher' ); ?></span>
							<code>Authorization: Bearer &lt;your-key&gt;</code>
						</div>
					</div>
				</div>
				<div class="rpub-pub-note">
					<?php echo wp_kses( __( 'This public reference does not expose API keys, author details, logs, or site-specific scope settings. Specific post types, statuses, taxonomies, limits, and meta keys are controlled by the site administrator &mdash; call <code>GET /ping</code> with your API key to inspect active permissions.', 'royal-publisher' ), array( 'code' => array() ) ); ?>
				</div>
			</div>
		</section>

		<?php self::render_api_docs_sections( $data ); ?>
	</main>

	<footer class="rpub-pub-footer">
		<?php
		printf(
			/* translators: %s: plugin version. */
			esc_html__( 'Powered by Royal Publisher v%s · Royal Technologies', 'royal-publisher' ),
			esc_html( RPUB_VERSION )
		);
		?>
	</footer>
</div>
<script>
(function () {
	var copiedText = <?php echo wp_json_encode( $copied_label ); ?>;
	function copyText(text) {
		if (navigator.clipboard && window.isSecureContext) {
			return navigator.clipboard.writeText(text);
		}
		return new Promise(function (resolve, reject) {
			try {
				var el = document.createElement('textarea');
				el.value = text;
				el.setAttribute('readonly', '');
				el.style.position = 'fixed';
				el.style.opacity = '0';
				document.body.appendChild(el);
				el.select();
				var ok = document.execCommand('copy');
				document.body.removeChild(el);
				ok ? resolve() : reject();
			} catch (err) {
				reject(err);
			}
		});
	}
	document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
		var original = btn.textContent;
		btn.addEventListener('click', function () {
			var el = document.getElementById(btn.getAttribute('data-copy-target') || '');
			if (!el) return;
			var val = (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') ? el.value : el.textContent;
			copyText(val || '').then(function () {
				btn.textContent = copiedText;
				setTimeout(function () { btn.textContent = original; }, 1600);
			}).catch(function () {
				if (typeof el.select === 'function') el.select();
			});
		});
	});
})();
</script>
</body>
</html>
		<?php
		exit;
	}

	private static function render_api_docs_tab( $settings, $rate_limit, $allowed_post_types, $default_post_type, $allowed_statuses, $default_status, $allow_create, $allow_edit, $allow_edit_published, $is_active, $api_base, $settings_tab_url ) {
		$auto_create_terms         = ! empty( $settings['auto_create_terms'] );
		$allow_raw_html            = self::raw_html_active( $settings );
		$raw_html_setting          = ! empty( $settings['allow_raw_html'] );
		$relax_featured            = ! empty( $settings['relax_featured_filename'] );
		$allow_page_template       = ! empty( $settings['allow_page_template'] );
		$allow_menu_management     = ! empty( $settings['allow_menu_management'] );
		$allow_taxonomy_management = ! empty( $settings['allow_taxonomy_management'] );
		$managed_tax_slugs         = self::active_allowed_managed_taxonomies( $settings );
		$allow_elementor_discovery = ! empty( $settings['allow_elementor_discovery'] );
		$elementor_active          = self::is_elementor_active();
		$allow_public_docs         = ! empty( $settings['allow_public_docs'] );
		$public_docs_url           = self::public_docs_url();
		$meta_max_length           = self::sanitize_meta_max_length( $settings['meta_max_length'] );
		$max_image_mb              = (int) $settings['max_image_mb'];
		$hourly_limit              = (int) $rate_limit['limit'];
		$active_tax_slugs          = self::active_allowed_taxonomies( $settings, ! empty( $allowed_post_types ) ? $allowed_post_types : array( $default_post_type ) );
		$read_meta_keys            = self::active_readable_meta_keys( $settings );
		$write_meta_keys           = self::active_writable_meta_keys( $settings );

		$data = self::api_docs_data(
			array(
				'is_public'                 => false,
				'api_base'                  => $api_base,
				'default_post_type'         => $default_post_type,
				'default_status'            => $default_status,
				'hourly_limit'              => $hourly_limit,
				'max_image_mb'              => $max_image_mb,
				'meta_max_length'           => $meta_max_length,
				'auto_create_terms'         => $auto_create_terms,
				'allow_raw_html'            => $allow_raw_html,
				'relax_featured'            => $relax_featured,
				'allow_create'              => $allow_create,
				'allow_edit'                => $allow_edit,
				'allow_edit_published'      => $allow_edit_published,
				'allow_menu_management'     => $allow_menu_management,
				'allow_taxonomy_management' => $allow_taxonomy_management,
				'allow_elementor_discovery' => $allow_elementor_discovery,
				'elementor_active'          => $elementor_active,
			)
		);
		?>
		<div class="rpub-docs-stack">
			<!-- Connection & Live Site Scope -->
			<section class="rpub-card">
				<div class="rpub-card-head rpub-card-head--wrap">
					<div class="rpub-card-title-wrap">
						<div class="rpub-card-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
							</svg>
						</div>
						<div>
							<h2><?php esc_html_e( 'API Rules & Reference', 'royal-publisher' ); ?></h2>
							<p class="rpub-card-sub"><?php esc_html_e( 'Live endpoint availability, security rules, and request constraints for this site.', 'royal-publisher' ); ?></p>
						</div>
					</div>
					<a href="<?php echo esc_url( $settings_tab_url ); ?>" class="rpub-btn rpub-btn-secondary rpub-btn-sm" data-switch-tab="settings">
						<?php esc_html_e( 'Open Settings', 'royal-publisher' ); ?> &rarr;
					</a>
				</div>
				<div class="rpub-card-body">
					<div class="rpub-docs-base-grid">
						<div>
							<label class="rpub-field-label" for="rpub-docs-api-base"><?php esc_html_e( 'REST API Base URL', 'royal-publisher' ); ?></label>
							<div class="rpub-copy-row">
								<input id="rpub-docs-api-base" type="text" readonly class="rpub-copy-input" value="<?php echo esc_attr( $api_base ); ?>" onclick="this.select();" />
								<button type="button" class="rpub-btn rpub-btn-secondary rpub-btn-sm" data-copy-target="rpub-docs-api-base"><?php esc_html_e( 'Copy', 'royal-publisher' ); ?></button>
							</div>
						</div>
						<div>
							<label class="rpub-field-label"><?php esc_html_e( 'Authentication Header', 'royal-publisher' ); ?></label>
							<div class="rpub-docs-header-box">
								<code>X-RPUB-API-Key: &lt;your-key&gt;</code>
								<span><?php esc_html_e( 'or', 'royal-publisher' ); ?></span>
								<code>Authorization: Bearer &lt;your-key&gt;</code>
							</div>
						</div>
					</div>

					<div id="rpub-public-docs-bar" class="rpub-public-docs-bar <?php echo $allow_public_docs ? 'rpub-public-docs-bar--on' : ''; ?>">
						<div class="rpub-public-docs-bar-top">
							<div class="rpub-public-docs-bar-info">
								<span id="rpub-public-docs-badge" class="rpub-badge <?php echo $allow_public_docs ? 'rpub-badge--success' : 'rpub-badge--muted'; ?>">
									<?php echo $allow_public_docs ? esc_html__( 'Public Link Active', 'royal-publisher' ) : esc_html__( 'Public Link Off', 'royal-publisher' ); ?>
								</span>
								<span><?php esc_html_e( 'Shareable read-only API rules page (no keys, authors, logs, or private scope exposed).', 'royal-publisher' ); ?></span>
							</div>
							<a id="rpub-public-docs-enable-link" href="<?php echo esc_url( $settings_tab_url ); ?>" class="rpub-link-btn" data-switch-tab="settings" <?php echo $allow_public_docs ? 'hidden' : ''; ?>>
								<?php esc_html_e( 'Enable in Settings', 'royal-publisher' ); ?> &rarr;
							</a>
						</div>
						<div id="rpub-public-docs-controls" class="rpub-copy-row" <?php echo $allow_public_docs ? '' : 'hidden'; ?>>
							<input id="rpub-public-docs-url-input" type="text" readonly class="rpub-copy-input" value="<?php echo esc_attr( $public_docs_url ); ?>" onclick="this.select();" />
							<button type="button" class="rpub-btn rpub-btn-secondary rpub-btn-sm" data-copy-target="rpub-public-docs-url-input"><?php esc_html_e( 'Copy Link', 'royal-publisher' ); ?></button>
							<a id="rpub-public-docs-open-link" href="<?php echo esc_url( $public_docs_url ); ?>" target="_blank" rel="noopener noreferrer" class="rpub-btn rpub-btn-primary rpub-btn-sm"><?php esc_html_e( 'Open Page', 'royal-publisher' ); ?> &#8599;</a>
						</div>
					</div>

					<div class="rpub-chip-row rpub-docs-chips">
						<span class="rpub-badge <?php echo $is_active ? 'rpub-badge--success' : 'rpub-badge--danger'; ?>">
							<?php echo $is_active ? esc_html__( 'API Active', 'royal-publisher' ) : esc_html__( 'API Inactive', 'royal-publisher' ); ?>
						</span>
						<span class="rpub-chip">
							<?php
							printf(
								/* translators: %d: hourly request limit. */
								esc_html__( 'Limit: %d req/hr', 'royal-publisher' ),
								$hourly_limit
							);
							?>
						</span>
						<span class="rpub-chip">
							<?php
							printf(
								/* translators: %d: max image size in MB. */
								esc_html__( 'Max Image: %d MB', 'royal-publisher' ),
								$max_image_mb
							);
							?>
						</span>
						<span class="rpub-chip">
							<?php
							printf(
								/* translators: %s: formatted max meta string length. */
								esc_html__( 'Max Meta: %s chars', 'royal-publisher' ),
								esc_html( number_format_i18n( $meta_max_length ) )
							);
							?>
						</span>
						<span class="rpub-chip">
							<?php
							printf(
								/* translators: %s: active SEO plugin name. */
								esc_html__( 'SEO: %s', 'royal-publisher' ),
								esc_html( self::seo_label() )
							);
							?>
						</span>
						<span class="rpub-chip">
							<?php
							printf(
								/* translators: %s: comma-separated post types. */
								esc_html__( 'Post Types: %s', 'royal-publisher' ),
								esc_html( ! empty( $allowed_post_types ) ? implode( ', ', $allowed_post_types ) : __( 'none', 'royal-publisher' ) )
							);
							?>
						</span>
						<span class="rpub-chip">
							<?php
							printf(
								/* translators: %s: comma-separated statuses. */
								esc_html__( 'Statuses: %s', 'royal-publisher' ),
								esc_html( ! empty( $allowed_statuses ) ? implode( ', ', $allowed_statuses ) : __( 'none', 'royal-publisher' ) )
							);
							?>
						</span>
						<?php if ( $raw_html_setting ) : ?>
							<span class="rpub-badge <?php echo $allow_raw_html ? 'rpub-badge--warn' : 'rpub-badge--muted'; ?>">
								<?php echo $allow_raw_html ? esc_html__( 'Raw HTML: Active', 'royal-publisher' ) : esc_html__( 'Raw HTML: Needs unfiltered_html', 'royal-publisher' ); ?>
							</span>
						<?php endif; ?>
						<?php if ( ! empty( $active_tax_slugs ) ) : ?>
							<span class="rpub-chip">
								<?php
								printf(
									/* translators: %s: comma-separated custom taxonomy slugs. */
									esc_html__( 'Post Taxonomies: %s', 'royal-publisher' ),
									esc_html( implode( ', ', $active_tax_slugs ) )
								);
								?>
							</span>
						<?php endif; ?>
						<?php if ( $allow_taxonomy_management && ! empty( $managed_tax_slugs ) ) : ?>
							<span class="rpub-chip">
								<?php
								printf(
									/* translators: %s: comma-separated managed taxonomy slugs. */
									esc_html__( 'Managed Taxonomies: %s', 'royal-publisher' ),
									esc_html( implode( ', ', $managed_tax_slugs ) )
								);
								?>
							</span>
						<?php endif; ?>
						<?php if ( ! empty( $read_meta_keys ) || ! empty( $write_meta_keys ) ) : ?>
							<span class="rpub-chip">
								<?php
								printf(
									/* translators: 1: readable meta count, 2: writable meta count. */
									esc_html__( 'Meta Keys: %1$d read / %2$d write', 'royal-publisher' ),
									count( $read_meta_keys ),
									count( $write_meta_keys )
								);
								?>
							</span>
						<?php endif; ?>
					</div>
				</div>
			</section>

			<?php self::render_api_docs_sections( $data ); ?>
		</div>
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
		if ( ! in_array( $active_tab, array( 'dashboard', 'settings', 'activity', 'api', 'about' ), true ) ) {
			$active_tab = 'dashboard';
		}
		$dashboard_tab_url = admin_url( 'options-general.php?page=royal-publisher' );
		$settings_tab_url  = admin_url( 'options-general.php?page=royal-publisher&tab=settings' );
		$activity_tab_url  = admin_url( 'options-general.php?page=royal-publisher&tab=activity' );
		$api_tab_url       = admin_url( 'options-general.php?page=royal-publisher&tab=api' );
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
				<a href="<?php echo esc_url( $api_tab_url ); ?>" class="rpub-tab <?php echo 'api' === $active_tab ? 'rpub-tab--active' : ''; ?>" role="tab" data-tab="api" aria-controls="rpub-panel-api" aria-selected="<?php echo 'api' === $active_tab ? 'true' : 'false'; ?>" <?php echo 'api' === $active_tab ? 'aria-current="page"' : ''; ?>>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
					</svg>
					<span><?php esc_html_e( 'API Docs', 'royal-publisher' ); ?></span>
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

			<div id="rpub-panel-api" class="rpub-tab-panel" role="tabpanel" data-tab-panel="api" <?php echo 'api' === $active_tab ? '' : 'hidden'; ?>>
				<?php
				self::render_api_docs_tab(
					$settings,
					$rate_limit,
					$allowed_post_types,
					$default_post_type,
					$allowed_statuses,
					$default_status,
					$allow_create,
					$allow_edit,
					$allow_edit_published,
					$is_active,
					$api_base,
					$settings_tab_url
				);
				?>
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
										<label class="rpub-taxonomy-item" for="rpub-allow-public-docs">
											<input id="rpub-allow-public-docs" type="checkbox" name="allow_public_docs" value="1" <?php checked( ! empty( $settings['allow_public_docs'] ) ); ?> />
											<span class="rpub-taxonomy-meta">
												<span class="rpub-taxonomy-name"><?php esc_html_e( 'Enable public API Docs page', 'royal-publisher' ); ?></span>
												<span class="rpub-taxonomy-sub"><code>/?rpub_api_docs=1</code> &middot; <?php esc_html_e( 'Shares a public, read-only API rules and endpoints reference page with anyone (marked noindex; never exposes keys, authors, logs, or site-specific scope settings).', 'royal-publisher' ); ?></span>
											</span>
										</label>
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
