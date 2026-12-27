<?php
/**
 * API key authentication, memoization, and rate limiting.
 *
 * @package RoyalPublisher
 */

defined( 'ABSPATH' ) || exit;

trait Royal_Publisher_Auth {

	/* ---------------------------------------------------------------------
	 * Authentication and rate limiting
	 * ------------------------------------------------------------------- */

	private static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
	}

	private static function fail_key() {
		return 'rpub_fail_' . md5( self::client_ip() );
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
		$header = $request->get_header( 'x-rpub-api-key' );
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
			. '|' . self::sanitize_meta_max_length( $settings['meta_max_length'] )
			. '|' . ( ! empty( $settings['auto_create_terms'] ) ? '1' : '0' )
			. ( ! empty( $settings['allow_raw_html'] ) ? '1' : '0' )
			. ( ! empty( $settings['relax_featured_filename'] ) ? '1' : '0' )
			. ( ! empty( $settings['allow_page_template'] ) ? '1' : '0' )
			. ( ! empty( $settings['allow_menu_management'] ) ? '1' : '0' )
			. ( ! empty( $settings['allow_taxonomy_management'] ) ? '1' : '0' )
			. ( ! empty( $settings['allow_elementor_discovery'] ) ? '1' : '0' )
			. '|' . implode( ',', self::saved_allowed_managed_taxonomies( isset( $settings['allowed_managed_taxonomies'] ) ? $settings['allowed_managed_taxonomies'] : array() ) )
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
			return new WP_Error( 'rpub_https_required', __( 'HTTPS is required for API access.', 'royal-publisher' ), array( 'status' => 403 ) );
		}
		if ( empty( $settings['enabled'] ) || empty( $settings['key_hash'] ) ) {
			return new WP_Error( 'rpub_disabled', __( 'API access is disabled or no key exists.', 'royal-publisher' ), array( 'status' => 403 ) );
		}

		$failures = (int) get_transient( self::fail_key() );
		if ( $failures >= 20 ) {
			return new WP_Error( 'rpub_rate_limited', __( 'Too many failed attempts. Try again later.', 'royal-publisher' ), array( 'status' => 429 ) );
		}

		if ( '' === $key || ! hash_equals( (string) $settings['key_hash'], hash( 'sha256', $key ) ) ) {
			set_transient( self::fail_key(), $failures + 1, 15 * MINUTE_IN_SECONDS );
			// Log at most one auth failure per IP every five minutes to avoid log flooding.
			$log_key = 'rpub_fail_logged_' . md5( self::client_ip() );
			if ( false === get_transient( $log_key ) ) {
				set_transient( $log_key, 1, 5 * MINUTE_IN_SECONDS );
				self::log( 'auth', 'invalid_key', 0, '' );
			}
			return new WP_Error( 'rpub_invalid_key', __( 'Invalid API key.', 'royal-publisher' ), array( 'status' => 401 ) );
		}

		$post_type       = self::default_post_type( $settings );
		$require_publish = self::requires_publish_capability( $settings );
		if ( ! self::valid_author( (int) $settings['author_id'], $require_publish, $post_type ) ) {
			return new WP_Error( 'rpub_invalid_author', __( 'The configured post author does not have the required capabilities for the active post type and permissions.', 'royal-publisher' ), array( 'status' => 403 ) );
		}

		// Overall request budget for this key per UTC hour bucket.
		$hourly_limit = self::sanitize_hourly_limit( isset( $settings['hourly_limit'] ) ? $settings['hourly_limit'] : 120 );
		$budget_key   = self::budget_transient_key( (string) $settings['key_hash'] );
		$used         = (int) get_transient( $budget_key );
		if ( $used >= $hourly_limit ) {
			return new WP_Error(
				'rpub_rate_limited',
				__( 'Hourly API request limit reached.', 'royal-publisher' ),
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
}
