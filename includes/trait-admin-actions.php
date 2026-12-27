<?php
/**
 * Admin form & AJAX handlers, key/settings/rate-limit operations.
 *
 * @package RoyalPublisher
 */

defined( 'ABSPATH' ) || exit;

trait Royal_Publisher_Admin_Actions {

	private static function require_admin_action( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'royal-publisher' ) );
		}
		check_admin_referer( $nonce_action );
	}

	private static function require_ajax_admin() {
		if ( ! check_ajax_referer( 'rpub_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please refresh the page and try again.', 'royal-publisher' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'royal-publisher' ) ), 403 );
		}
	}

	private static function redirect_notice( $code, $tab = 'settings' ) {
		$tab = in_array( $tab, array( 'dashboard', 'settings', 'activity', 'api', 'about' ), true ) ? $tab : 'settings';
		wp_safe_redirect( admin_url( 'options-general.php?page=royal-publisher&tab=' . $tab . '&rpub_notice=' . $code ) );
		exit;
	}

	private static function budget_transient_key( $key_hash ) {
		$key_hash = (string) $key_hash;
		if ( '' === $key_hash ) {
			return '';
		}
		return 'rpub_budget_' . substr( $key_hash, 0, 16 ) . '_' . gmdate( 'YmdH' );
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
			return new WP_Error( 'rpub_badposttype', __( 'Select at least one valid post type registered on this site.', 'royal-publisher' ) );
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
			return new WP_Error( 'rpub_badstatus', __( 'Select at least one allowed post status (Draft, Schedule, or Publish).', 'royal-publisher' ) );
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
			return new WP_Error( 'rpub_nopermission', __( 'Enable at least one API action (Create new items or Edit existing items).', 'royal-publisher' ) );
		}
		$hourly_limit           = isset( $extra['hourly_limit'] ) ? self::sanitize_hourly_limit( $extra['hourly_limit'] ) : self::sanitize_hourly_limit( $settings['hourly_limit'] );
		$schedule_enabled       = isset( $extra['schedule_enabled'] ) ? (bool) $extra['schedule_enabled'] : false;
		$schedule_start_date    = isset( $extra['schedule_start_date'] ) ? trim( (string) $extra['schedule_start_date'] ) : '';
		$schedule_time          = isset( $extra['schedule_time'] ) ? trim( (string) $extra['schedule_time'] ) : '09:00';
		$schedule_interval_days = isset( $extra['schedule_interval_days'] ) ? max( 1, min( 30, absint( $extra['schedule_interval_days'] ) ) ) : 1;
		$schedule_reset_next    = ! empty( $extra['schedule_reset_next'] );
		$meta_max_length        = array_key_exists( 'meta_max_length', $extra ) ? self::sanitize_meta_max_length( $extra['meta_max_length'] ) : self::sanitize_meta_max_length( $settings['meta_max_length'] );
		$auto_create_terms      = array_key_exists( 'auto_create_terms', $extra ) ? (bool) $extra['auto_create_terms'] : ! empty( $settings['auto_create_terms'] );
		$allow_raw_html         = array_key_exists( 'allow_raw_html', $extra ) ? (bool) $extra['allow_raw_html'] : ! empty( $settings['allow_raw_html'] );
		$relax_featured             = array_key_exists( 'relax_featured_filename', $extra ) ? (bool) $extra['relax_featured_filename'] : ! empty( $settings['relax_featured_filename'] );
		$allow_page_template        = array_key_exists( 'allow_page_template', $extra ) ? (bool) $extra['allow_page_template'] : ! empty( $settings['allow_page_template'] );
		$allow_menu_management      = array_key_exists( 'allow_menu_management', $extra ) ? (bool) $extra['allow_menu_management'] : ! empty( $settings['allow_menu_management'] );
		$allow_taxonomy_management  = array_key_exists( 'allow_taxonomy_management', $extra ) ? (bool) $extra['allow_taxonomy_management'] : ! empty( $settings['allow_taxonomy_management'] );
		$allow_elementor_discovery  = array_key_exists( 'allow_elementor_discovery', $extra ) ? (bool) $extra['allow_elementor_discovery'] : ! empty( $settings['allow_elementor_discovery'] );
		$allow_public_docs          = array_key_exists( 'allow_public_docs', $extra ) ? (bool) $extra['allow_public_docs'] : ! empty( $settings['allow_public_docs'] );

		$author_id       = absint( $author_id );
		$require_publish = self::requires_publish_capability( $allowed_statuses, $allow_edit_published );
		$missing_caps    = self::missing_author_caps_for_types( $author_id, $allowed_post_types, $require_publish );
		if ( ! empty( $missing_caps['edit'] ) ) {
			return new WP_Error(
				'rpub_noauthor',
				sprintf(
					/* translators: %s: comma-separated post type slugs. */
					__( 'Choose a valid author user with permission to edit all selected post types (missing: %s).', 'royal-publisher' ),
					implode( ', ', $missing_caps['edit'] )
				)
			);
		}
		if ( $require_publish && ! empty( $missing_caps['publish'] ) ) {
			return new WP_Error(
				'rpub_nopublishcap',
				sprintf(
					/* translators: %s: comma-separated post type slugs. */
					__( 'The selected author must have permission to publish/schedule all selected post types when Schedule, Publish, or Edit Published is enabled (missing: %s).', 'royal-publisher' ),
					implode( ', ', $missing_caps['publish'] )
				)
			);
		}

		if ( $allow_raw_html && ! user_can( $author_id, 'unfiltered_html' ) ) {
			return new WP_Error( 'rpub_norawcap', __( 'Raw HTML/style/script mode requires an author user with the unfiltered_html capability (an Administrator on single sites).', 'royal-publisher' ) );
		}

		if ( '' !== $schedule_start_date ) {
			$dt = DateTimeImmutable::createFromFormat( 'Y-m-d', $schedule_start_date, wp_timezone() );
			if ( ! $dt || $dt->format( 'Y-m-d' ) !== $schedule_start_date ) {
				return new WP_Error( 'rpub_badschedule', __( 'Enter a valid first schedule date (YYYY-MM-DD).', 'royal-publisher' ) );
			}
		} elseif ( $schedule_enabled ) {
			return new WP_Error( 'rpub_badschedule', __( 'Enter a first schedule date when schedule date automation is enabled.', 'royal-publisher' ) );
		}

		if ( '' === $schedule_time ) {
			$schedule_time = '09:00';
		} else {
			$tt = DateTimeImmutable::createFromFormat( 'H:i', $schedule_time, wp_timezone() );
			if ( ! $tt || $tt->format( 'H:i' ) !== $schedule_time ) {
				return new WP_Error( 'rpub_badschedule', __( 'Enter a valid schedule time (HH:MM).', 'royal-publisher' ) );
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
		$settings['meta_max_length']         = $meta_max_length;
		$settings['auto_create_terms']       = $auto_create_terms;
		$settings['allow_raw_html']          = $allow_raw_html;
		$settings['relax_featured_filename']   = $relax_featured;
		$settings['allow_page_template']       = $allow_page_template;
		$settings['allow_menu_management']     = $allow_menu_management;
		$settings['allow_taxonomy_management'] = $allow_taxonomy_management;
		$settings['allow_elementor_discovery'] = $allow_elementor_discovery;
		$settings['allow_public_docs']         = $allow_public_docs;
		if ( array_key_exists( 'allowed_managed_taxonomies', $extra ) ) {
			$settings['allowed_managed_taxonomies'] = self::sanitize_allowed_managed_taxonomies_for_save( $extra['allowed_managed_taxonomies'] );
		} else {
			$settings['allowed_managed_taxonomies'] = self::active_allowed_managed_taxonomies( $settings );
		}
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
			$saved_req = self::saved_allowed_post_types( $allowed_post_types );
			if ( ! empty( $saved_req ) ) {
				$available                      = array_keys( self::available_post_types() );
				$existing_unavailable           = self::unavailable_saved_post_types( $settings );
				$settings['allowed_post_types'] = array_values( array_unique( array_merge( array_intersect( $saved_req, $available ), $existing_unavailable ) ) );
			}
		}
		if ( '' !== $default_post_type ) {
			$settings['post_type'] = self::sanitize_post_type( $default_post_type );
		}
		$active_post_types = self::active_allowed_post_types( $settings );
		if ( empty( $active_post_types ) ) {
			return new WP_Error( 'rpub_badposttype', __( 'Select at least one valid post type registered on this site before generating an API key.', 'royal-publisher' ) );
		}
		if ( ! in_array( self::configured_post_type( $settings ), $active_post_types, true ) ) {
			$settings['post_type'] = $active_post_types[0];
		}
		$require_publish = self::requires_publish_capability( $settings );
		$missing_caps    = self::missing_author_caps_for_types( (int) $settings['author_id'], $active_post_types, $require_publish );
		if ( ! empty( $missing_caps['edit'] ) ) {
			return new WP_Error(
				'rpub_noauthor',
				sprintf(
					/* translators: %s: comma-separated post type slugs. */
					__( 'Choose a valid author user with permission to edit all selected post types (missing: %s).', 'royal-publisher' ),
					implode( ', ', $missing_caps['edit'] )
				)
			);
		}
		if ( $require_publish && ! empty( $missing_caps['publish'] ) ) {
			return new WP_Error(
				'rpub_nopublishcap',
				sprintf(
					/* translators: %s: comma-separated post type slugs. */
					__( 'The selected author must have permission to publish/schedule all selected post types when Schedule, Publish, or Edit Published is enabled (missing: %s).', 'royal-publisher' ),
					implode( ', ', $missing_caps['publish'] )
				)
			);
		}
		self::clear_key_budget_transient( (string) $settings['key_hash'] );
		$key                     = 'rpub_live_' . bin2hex( random_bytes( 24 ) );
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
			return new WP_Error( 'rpub_nokey', __( 'Generate an API key first before resetting the hourly counter.', 'royal-publisher' ) );
		}
		self::clear_key_budget_transient( (string) $settings['key_hash'] );
		self::log( 'reset_rate_limit', 'success', 0, '' );
		return $settings;
	}

	private static function collect_rejected_meta_keys( $read_parsed, $write_parsed ) {
		$merged = array();
		$seen   = array();
		foreach ( array( $read_parsed, $write_parsed ) as $parsed ) {
			if ( empty( $parsed['rejected'] ) || ! is_array( $parsed['rejected'] ) ) {
				continue;
			}
			foreach ( $parsed['rejected'] as $item ) {
				if ( ! is_array( $item ) || empty( $item['key'] ) ) {
					continue;
				}
				$k = (string) $item['key'];
				if ( isset( $seen[ $k ] ) ) {
					continue;
				}
				$seen[ $k ] = true;
				$merged[]   = array(
					'key'    => $k,
					'reason' => isset( $item['reason'] ) && 'blocked' === $item['reason'] ? 'blocked' : 'invalid',
				);
			}
		}
		return $merged;
	}

	public static function handle_save_settings() {
		self::require_admin_action( 'rpub_save_settings' );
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
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by saved_allowed_managed_taxonomies().
		$allowed_managed_taxonomies = isset( $_POST['allowed_managed_taxonomies'] ) ? self::saved_allowed_managed_taxonomies( wp_unslash( $_POST['allowed_managed_taxonomies'] ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by parse_meta_keys_with_rejected().
		$read_meta_parsed = isset( $_POST['allowed_read_meta_keys'] ) ? self::parse_meta_keys_with_rejected( wp_unslash( $_POST['allowed_read_meta_keys'] ) ) : array( 'allowed' => array(), 'rejected' => array() );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by parse_meta_keys_with_rejected().
		$write_meta_parsed       = isset( $_POST['allowed_write_meta_keys'] ) ? self::parse_meta_keys_with_rejected( wp_unslash( $_POST['allowed_write_meta_keys'] ) ) : array( 'allowed' => array(), 'rejected' => array() );
		$allowed_read_meta_keys  = $read_meta_parsed['allowed'];
		$allowed_write_meta_keys = $write_meta_parsed['allowed'];
		$rejected_meta_keys      = self::collect_rejected_meta_keys( $read_meta_parsed, $write_meta_parsed );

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
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'meta_max_length'         => isset( $_POST['meta_max_length'] ) ? absint( $_POST['meta_max_length'] ) : 10000,
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'auto_create_terms'       => ! empty( $_POST['auto_create_terms'] ) && '0' !== (string) $_POST['auto_create_terms'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_raw_html'          => ! empty( $_POST['allow_raw_html'] ) && '0' !== (string) $_POST['allow_raw_html'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'relax_featured_filename' => ! empty( $_POST['relax_featured_filename'] ) && '0' !== (string) $_POST['relax_featured_filename'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_page_template'        => ! empty( $_POST['allow_page_template'] ) && '0' !== (string) $_POST['allow_page_template'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_menu_management'      => ! empty( $_POST['allow_menu_management'] ) && '0' !== (string) $_POST['allow_menu_management'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_taxonomy_management'  => ! empty( $_POST['allow_taxonomy_management'] ) && '0' !== (string) $_POST['allow_taxonomy_management'],
			'allowed_managed_taxonomies' => $allowed_managed_taxonomies,
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_elementor_discovery'  => ! empty( $_POST['allow_elementor_discovery'] ) && '0' !== (string) $_POST['allow_elementor_discovery'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_public_docs'          => ! empty( $_POST['allow_public_docs'] ) && '0' !== (string) $_POST['allow_public_docs'],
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
			$code = str_replace( 'rpub_', '', $result->get_error_code() );
			self::redirect_notice( '' !== self::notice_text( $code ) ? $code : 'noauthor' );
		}
		if ( ! empty( $rejected_meta_keys ) ) {
			set_transient( 'rpub_rejected_meta_' . get_current_user_id(), $rejected_meta_keys, 30 );
		} else {
			delete_transient( 'rpub_rejected_meta_' . get_current_user_id() );
		}
		self::redirect_notice( 'saved' );
	}

	public static function handle_generate_key() {
		self::require_admin_action( 'rpub_generate_key' );
		$result = self::perform_generate_key();
		if ( is_wp_error( $result ) ) {
			$code = str_replace( 'rpub_', '', $result->get_error_code() );
			self::redirect_notice( '' !== self::notice_text( $code ) ? $code : 'noauthor' );
		}
		set_transient( 'rpub_once_key_' . get_current_user_id(), $result['key'], 30 );
		self::redirect_notice( 'saved' );
	}

	public static function handle_revoke_key() {
		self::require_admin_action( 'rpub_revoke_key' );
		self::perform_revoke_key();
		self::redirect_notice( 'revoked' );
	}

	public static function handle_clear_log() {
		self::require_admin_action( 'rpub_clear_log' );
		update_option( RPUB_LOG_OPTION, array(), false );
		self::redirect_notice( 'cleared', 'activity' );
	}

	public static function handle_reset_rate_limit() {
		self::require_admin_action( 'rpub_reset_rate_limit' );
		$result = self::perform_reset_rate_limit();
		if ( is_wp_error( $result ) ) {
			$code = str_replace( 'rpub_', '', $result->get_error_code() );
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
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by saved_allowed_managed_taxonomies().
		$allowed_managed_taxonomies = isset( $_POST['allowed_managed_taxonomies'] ) ? self::saved_allowed_managed_taxonomies( wp_unslash( $_POST['allowed_managed_taxonomies'] ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by parse_meta_keys_with_rejected().
		$read_meta_parsed = isset( $_POST['allowed_read_meta_keys'] ) ? self::parse_meta_keys_with_rejected( wp_unslash( $_POST['allowed_read_meta_keys'] ) ) : array( 'allowed' => array(), 'rejected' => array() );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; sanitized by parse_meta_keys_with_rejected().
		$write_meta_parsed       = isset( $_POST['allowed_write_meta_keys'] ) ? self::parse_meta_keys_with_rejected( wp_unslash( $_POST['allowed_write_meta_keys'] ) ) : array( 'allowed' => array(), 'rejected' => array() );
		$allowed_read_meta_keys  = $read_meta_parsed['allowed'];
		$allowed_write_meta_keys = $write_meta_parsed['allowed'];
		$rejected_meta_keys      = self::collect_rejected_meta_keys( $read_meta_parsed, $write_meta_parsed );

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
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'meta_max_length'         => isset( $_POST['meta_max_length'] ) ? absint( $_POST['meta_max_length'] ) : 10000,
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'auto_create_terms'       => ! empty( $_POST['auto_create_terms'] ) && '0' !== (string) $_POST['auto_create_terms'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_raw_html'          => ! empty( $_POST['allow_raw_html'] ) && '0' !== (string) $_POST['allow_raw_html'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'relax_featured_filename' => ! empty( $_POST['relax_featured_filename'] ) && '0' !== (string) $_POST['relax_featured_filename'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_page_template'        => ! empty( $_POST['allow_page_template'] ) && '0' !== (string) $_POST['allow_page_template'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_menu_management'      => ! empty( $_POST['allow_menu_management'] ) && '0' !== (string) $_POST['allow_menu_management'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_taxonomy_management'  => ! empty( $_POST['allow_taxonomy_management'] ) && '0' !== (string) $_POST['allow_taxonomy_management'],
			'allowed_managed_taxonomies' => $allowed_managed_taxonomies,
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_elementor_discovery'  => ! empty( $_POST['allow_elementor_discovery'] ) && '0' !== (string) $_POST['allow_elementor_discovery'],
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
			'allow_public_docs'          => ! empty( $_POST['allow_public_docs'] ) && '0' !== (string) $_POST['allow_public_docs'],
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
		$save_message = empty( $rejected_meta_keys )
			? __( 'Settings saved.', 'royal-publisher' )
			: __( 'Settings saved, but some meta keys were skipped.', 'royal-publisher' );
		wp_send_json_success(
			self::ui_state_payload(
				$result,
				array(
					'message'            => $save_message,
					'rejected_meta_keys' => $rejected_meta_keys,
				)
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
				array( 'message' => __( 'Previous API key deleted. API access stopped.', 'royal-publisher' ) )
			)
		);
	}

	public static function ajax_clear_log() {
		self::require_ajax_admin();
		update_option( RPUB_LOG_OPTION, array(), false );
		wp_send_json_success(
			array(
				'message' => __( 'Activity log cleared.', 'royal-publisher' ),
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
				array( 'message' => __( 'Hourly API request counter reset to 0.', 'royal-publisher' ) )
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
}
