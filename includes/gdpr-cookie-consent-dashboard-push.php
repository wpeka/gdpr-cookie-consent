<?php
/**
 * WP Cookie Consent: what to push to the app's All Sites list, and when.
 *
 * @package Gdpr_Cookie_Consent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/appwplp-dashboard-push.php';

appwplp_register_dashboard_push_source( 'gdpr', GDPR_COOKIE_CONSENT_VERSION );

/**
 * Same check as Gdpr_Cookie_Consent_Admin::gdpr_ensure_no_other_cookie_plugins_activated(),
 * usable without the admin class (pushes run from WP-Cron).
 *
 * @return bool
 */
function gdpr_cookie_consent_push_other_cookie_plugin_active() {
	foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
		if ( 'gdpr-cookie-consent/gdpr-cookie-consent.php' === $plugin || 'wpl-cookie-consent/wpl-cookie-consent.php' === $plugin ) {
			continue;
		}
		foreach ( array( 'cookie', 'gdpr', 'ccpa', 'compliance' ) as $keyword ) {
			if ( false !== strpos( $plugin, $keyword ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * The small snapshot the All Sites list needs. A few cheap queries,
 * no page-view history and no 100-row cookie list.
 *
 * @return array
 */
function gdpr_cookie_consent_dashboard_push_data() {
	global $wpdb;

	$scan_table    = $wpdb->prefix . 'wpl_cookie_scan';
	$cookies_table = $wpdb->prefix . 'wpl_cookie_scan_cookies';

	$last_scan_time = null;
	$total_cookies  = 0;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $scan_table ) ) === $scan_table ) {
		// Same rows the dashboard endpoint uses: latest scan of any status for the time,
		// latest completed scan for the cookie count.
		$last_scan_time = $wpdb->get_var( "SELECT created_at FROM `$scan_table` ORDER BY id_wpl_cookie_scan DESC LIMIT 1" );
		$latest_scan_id = (int) $wpdb->get_var( "SELECT id_wpl_cookie_scan FROM `$scan_table` WHERE status = '2' ORDER BY created_at DESC, id_wpl_cookie_scan DESC LIMIT 1" );
		if ( $latest_scan_id && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $cookies_table ) ) === $cookies_table ) {
			$total_cookies = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id_wpl_cookie_scan_cookies) FROM `$cookies_table` WHERE id_wpl_cookie_scan = %d", $latest_scan_id ) );
		}
	}
	// phpcs:enable

	$the_options   = Gdpr_Cookie_Consent::gdpr_get_settings();
	$app_settings  = get_option( 'wpeka_api_framework_app_settings' );
	$schedule_data = get_option( 'gdpr_scan_schedule_data', array() );

	return array(
		'last_scan_time'                   => $last_scan_time,
		'total_no_of_found_cookies'        => $total_cookies,
		'total_scanned_pages'              => get_option( 'gdpr_last_scan' ) . ' Pages',
		'schedule_scan_when'               => is_array( $schedule_data ) && isset( $schedule_data['schedule_scan_when'] ) ? $schedule_data['schedule_scan_when'] : null,
		'is_user_connected'                => is_array( $app_settings ) && ! empty( $app_settings['account']['connected'] ),
		'client_site_is_on'                => isset( $the_options['is_on'] ) ? $the_options['is_on'] : false,
		'is_other_cookie_plugin_activated' => gdpr_cookie_consent_push_other_cookie_plugin_active(),
		'client_site_url'                  => get_site_url(),
		'client_site_name'                 => get_bloginfo( 'name' ),
	);
}
add_filter( 'appwplp_dashboard_push_data_gdpr', 'gdpr_cookie_consent_dashboard_push_data' );

/**
 * Queues a push (collapsed to one per minute).
 */
function gdpr_cookie_consent_queue_dashboard_push() {
	appwplp_queue_dashboard_push( 'gdpr' );
}

// Banner settings changed (every settings writer goes through this option).
add_action( 'update_option_' . GDPR_COOKIE_CONSENT_SETTINGS_FIELD, 'gdpr_cookie_consent_queue_dashboard_push' );
// Scan schedule added, changed or removed.
add_action( 'update_option_gdpr_scan_schedule_data', 'gdpr_cookie_consent_queue_dashboard_push' );
add_action( 'add_option_gdpr_scan_schedule_data', 'gdpr_cookie_consent_queue_dashboard_push' );
add_action( 'delete_option_gdpr_scan_schedule_data', 'gdpr_cookie_consent_queue_dashboard_push' );

/**
 * Another plugin was turned on or off (it may be a cookie plugin).
 *
 * Skips our own deactivation: WordPress fires 'deactivated_plugin' right after
 * our deactivation hook has cleared the push events, so queueing here would
 * leave a push behind for a plugin that is no longer active.
 *
 * @param string $plugin Plugin basename.
 */
function gdpr_cookie_consent_queue_push_on_plugin_toggle( $plugin ) {
	if ( 'deactivated_plugin' === current_filter() && GDPR_COOKIE_CONSENT_PLUGIN_BASENAME === $plugin ) {
		return;
	}
	gdpr_cookie_consent_queue_dashboard_push();
}
add_action( 'activated_plugin', 'gdpr_cookie_consent_queue_push_on_plugin_toggle' );
add_action( 'deactivated_plugin', 'gdpr_cookie_consent_queue_push_on_plugin_toggle' );
// Scan finished / timed out / cookies cleared: called from the cookie scanner.
add_action( 'gdpr_cookie_consent_scan_data_changed', 'gdpr_cookie_consent_queue_dashboard_push' );
