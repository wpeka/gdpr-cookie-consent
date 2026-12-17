<?php
/**
 * Dashboard push - shared by WP Cookie Consent and WPLegalPages.
 *
 * Each plugin registers itself with appwplp_register_dashboard_push_source() and
 * supplies its data through the 'appwplp_dashboard_push_data_{source}' filter.
 *
 * @package Gdpr_Cookie_Consent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'appwplp_register_dashboard_push_source' ) ) {

	/**
	 * Where pushes are sent. Filterable for local testing.
	 *
	 * @return string
	 */
	function appwplp_dashboard_push_url() {
		if ( defined( 'GDPR_APP_URL' ) ) {
			$base = GDPR_APP_URL;
		} elseif ( defined( 'WPLEGAL_APP_URL' ) ) {
			$base = WPLEGAL_APP_URL;
		} else {
			$base = 'https://app.wplegalpages.com';
		}
		return apply_filters( 'appwplp_dashboard_push_url', untrailingslashit( $base ) . '/wp-json/appwplp/v1/site_snapshot' );
	}

	/**
	 * Push only when the site is connected and the app has confirmed our secret.
	 *
	 * @return bool
	 */
	function appwplp_dashboard_push_ready() {
		if ( ! defined( 'APPWPLP_SECRET_KEY_OPTION' ) || ! defined( 'APPWPLP_SECRET_KEY_STATUS_OPTION' ) ) {
			return false;
		}
		$settings = get_option( 'wpeka_api_framework_app_settings' );
		if ( ! is_array( $settings ) || empty( $settings['account']['connected'] ) ) {
			return false;
		}
		return '' !== (string) get_option( APPWPLP_SECRET_KEY_OPTION, '' )
			&& 'confirmed' === get_option( APPWPLP_SECRET_KEY_STATUS_OPTION );
	}

	/**
	 * Registered sources: source => plugin version.
	 *
	 * @param string|null $source  Source to add.
	 * @param string      $version Plugin version.
	 * @return array
	 */
	function appwplp_dashboard_push_sources( $source = null, $version = '' ) {
		static $sources = array();
		if ( null !== $source ) {
			$sources[ $source ] = (string) $version;
		}
		return $sources;
	}

	/**
	 * Registers a plugin as a push source ('gdpr' or 'wpl').
	 *
	 * @param string $source  Source name.
	 * @param string $version Plugin version.
	 */
	function appwplp_register_dashboard_push_source( $source, $version ) {
		appwplp_dashboard_push_sources( $source, $version );
		add_action(
			'init',
			function () use ( $source, $version ) {
				appwplp_dashboard_push_maintain( $source, $version );
			}
		);
	}

	/**
	 * Runs on init: keeps the daily check-in scheduled and pushes once after
	 * the plugin is installed or updated. Both checks read autoloaded data only.
	 *
	 * @param string $source  Source name.
	 * @param string $version Plugin version.
	 */
	function appwplp_dashboard_push_maintain( $source, $version ) {
		if ( ! wp_next_scheduled( 'appwplp_daily_dashboard_push', array( $source ) ) ) {
			// Random start time, so sites do not all check in at the same moment.
			wp_schedule_event( time() + wp_rand( HOUR_IN_SECONDS, DAY_IN_SECONDS ), 'daily', 'appwplp_daily_dashboard_push', array( $source ) );
		}

		$version_option = 'appwplp_dashboard_push_version_' . $source;
		if ( get_option( $version_option ) !== $version ) {
			update_option( $version_option, $version );
			appwplp_queue_dashboard_push( $source );
		}
	}

	/**
	 * Asks for a push in about a minute. Calling it again before then does nothing,
	 * so a burst of changes sends one push.
	 *
	 * @param string $source Source name.
	 * @return bool True when a push is scheduled.
	 */
	function appwplp_queue_dashboard_push( $source ) {
		if ( ! appwplp_dashboard_push_ready() ) {
			return false;
		}
		if ( appwplp_send_dashboard_push_on_shutdown( $source, true ) ) {
			// Already set to send at the end of this request.
			return true;
		}
		$next = wp_next_scheduled( 'appwplp_send_dashboard_push', array( $source ) );
		if ( $next && time() - $next > 10 * MINUTE_IN_SECONDS ) {
			// WP-Cron never ran the push it was given (DISABLE_WP_CRON without a real
			// cron, blocked loopback, ...). Collapsing into it would mean never sending,
			// so drop it and send at the end of this request instead.
			wp_unschedule_event( $next, 'appwplp_send_dashboard_push', array( $source ) );
			appwplp_send_dashboard_push_on_shutdown( $source );
			return true;
		}
		if ( $next ) {
			return true;
		}
		return (bool) wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'appwplp_send_dashboard_push', array( $source ) );
	}

	/**
	 * Sends a push once, when the current request ends. Fallback for when
	 * WP-Cron is not running scheduled pushes.
	 *
	 * @param string $source     Source name.
	 * @param bool   $check_only Only report whether a send is already pending.
	 * @return bool Whether a send was already pending for this source.
	 */
	function appwplp_send_dashboard_push_on_shutdown( $source, $check_only = false ) {
		static $pending = array();
		if ( isset( $pending[ $source ] ) || $check_only ) {
			return isset( $pending[ $source ] );
		}
		$pending[ $source ] = true;
		add_action(
			'shutdown',
			function () use ( $source ) {
				appwplp_send_dashboard_push( $source );
			}
		);
		return false;
	}

	/**
	 * Queues a push for every registered source.
	 */
	function appwplp_queue_all_dashboard_pushes() {
		foreach ( array_keys( appwplp_dashboard_push_sources() ) as $source ) {
			appwplp_queue_dashboard_push( $source );
		}
	}

	/**
	 * Builds, signs and sends one snapshot.
	 *
	 * @param string $source   Source name.
	 * @param bool   $is_retry Whether this is the single retry.
	 * @return int HTTP status code, 0 on transport error, -1 when skipped.
	 */
	function appwplp_send_dashboard_push( $source, $is_retry = false ) {
		if ( ! appwplp_dashboard_push_ready() ) {
			return -1;
		}

		$data = apply_filters( 'appwplp_dashboard_push_data_' . $source, null );
		if ( ! is_array( $data ) ) {
			return -1;
		}

		$sources = appwplp_dashboard_push_sources();
		$body    = wp_json_encode(
			array(
				'source'         => $source,
				// Same value the secret was registered with.
				'site_url'       => site_url(),
				'plugin_version' => isset( $sources[ $source ] ) ? $sources[ $source ] : '',
				'data'           => $data,
			)
		);

		$timestamp = (string) time();
		$response  = wp_remote_post(
			appwplp_dashboard_push_url(),
			array(
				'timeout' => 10, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- Runs from WP-Cron, not a page view.
				'headers' => array(
					'Content-Type'     => 'application/json',
					'X-WPLP-Timestamp' => $timestamp,
					'X-WPLP-Signature' => hash_hmac( 'sha256', 'wplc-push-v1|' . $timestamp . '|' . $body, (string) get_option( APPWPLP_SECRET_KEY_OPTION ) ),
				),
				'body'    => $body,
			)
		);

		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		// Retry once for "try again later" answers. 401 / 404 will not fix themselves.
		$retryable = 0 === $code || 429 === $code || $code >= 500;
		if ( $retryable && ! $is_retry && ! wp_next_scheduled( 'appwplp_send_dashboard_push', array( $source, true ) ) ) {
			wp_schedule_single_event( time() + 15 * MINUTE_IN_SECONDS, 'appwplp_send_dashboard_push', array( $source, true ) );
		}

		return $code;
	}

	/**
	 * Daily check-in.
	 *
	 * @param string $source Source name.
	 */
	function appwplp_daily_dashboard_push( $source ) {
		appwplp_send_dashboard_push( $source );
	}

	/**
	 * Removes this source's scheduled events. Call on plugin deactivation.
	 *
	 * @param string $source Source name.
	 */
	function appwplp_clear_dashboard_push_events( $source ) {
		wp_clear_scheduled_hook( 'appwplp_daily_dashboard_push', array( $source ) );
		wp_clear_scheduled_hook( 'appwplp_send_dashboard_push', array( $source ) );
		wp_clear_scheduled_hook( 'appwplp_send_dashboard_push', array( $source, true ) );
		delete_option( 'appwplp_dashboard_push_version_' . $source );
	}

	add_action( 'appwplp_send_dashboard_push', 'appwplp_send_dashboard_push', 10, 2 );
	add_action( 'appwplp_daily_dashboard_push', 'appwplp_daily_dashboard_push', 10, 1 );

	// The app confirmed our secret: pushes can start now.
	$appwplp_on_secret_status = function ( $old_value, $value = null ) {
		// The add_option hook passes the option name and value; the update_option hook passes the old and new values.
		if ( 'confirmed' === $value ) {
			appwplp_queue_all_dashboard_pushes();
		}
	};
	add_action( 'add_option_appwplp_shared_secret_key_status', $appwplp_on_secret_status, 10, 2 );
	add_action( 'update_option_appwplp_shared_secret_key_status', $appwplp_on_secret_status, 10, 2 );

	// The site was just connected to an account (covers both plugins' connect flows).
	$appwplp_on_account_settings = function ( $old_value, $value = null ) {
		$was = is_array( $old_value ) && ! empty( $old_value['account']['connected'] );
		$now = is_array( $value ) && ! empty( $value['account']['connected'] );
		if ( $now && ! $was ) {
			appwplp_queue_all_dashboard_pushes();
		}
	};
	add_action( 'add_option_wpeka_api_framework_app_settings', $appwplp_on_account_settings, 10, 2 );
	add_action( 'update_option_wpeka_api_framework_app_settings', $appwplp_on_account_settings, 10, 2 );

	unset( $appwplp_on_secret_status, $appwplp_on_account_settings );
}
