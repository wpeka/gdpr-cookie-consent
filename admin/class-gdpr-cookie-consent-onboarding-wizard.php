<?php
/**
 * Onboarding wizard: saved progress, rendering and the AJAX save handler.
 *
 * @package Gdpr_Cookie_Consent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Full-screen onboarding wizard shown on the plugin screens.
 */
class Gdpr_Cookie_Consent_Onboarding_Wizard {

	/**
	 * Progress option, per plugin (WP Legal Pages keeps its own). Kept on deactivation, deleted on uninstall.
	 */
	const OPTION = 'wplp_onboarding_wizard_gdpr';

	/**
	 * The only screen where the wizard opens by itself.
	 */
	const AUTO_OPEN_PAGE = 'gdpr-cookie-consent';

	/**
	 * Every status. 'not_started' and 'in_progress' open the wizard by itself; 'completed' comes with the last step.
	 */
	const STATUSES = array( 'not_started', 'in_progress', 'dismissed', 'completed' );

	/**
	 * Statuses the browser may save: "Start Wizard" and closing the wizard.
	 */
	const CLIENT_STATUSES = array( 'in_progress', 'dismissed' );

	/**
	 * Steps shown in the stepper, in order.
	 */
	const STEPS = array( 'connect', 'scan', 'banner' );

	/**
	 * Steps that have a screen. TEMP: 'banner' is a placeholder for now.
	 */
	const BUILT_STEPS = array( 'connect', 'scan', 'banner' );

	/**
	 * Saved progress, with defaults for a fresh install and anything invalid.
	 *
	 * @return array { status, current_step, updated_at }
	 */
	public static function get_state() {
		$stored = get_option( self::OPTION );
		$state  = array_merge(
			array(
				'status'       => 'not_started',
				'current_step' => 'connect',
				'updated_at'   => 0,
			),
			is_array( $stored ) ? $stored : array()
		);

		if ( ! in_array( $state['status'], self::STATUSES, true ) ) {
			$state['status'] = 'not_started';
		}
		if ( ! in_array( $state['current_step'], self::BUILT_STEPS, true ) ) {
			$state['current_step'] = 'connect';
		}

		return $state;
	}

	/**
	 * Prints the wizard. Called from the plugin screens' templates, before their navbar.
	 *
	 * @param mixed $is_connected GDPR_Cookie_Consent_Settings::is_connected(). The connection is shared
	 * with WP Legal Pages, so connecting there also skips the Connect step here.
	 */
	public static function render( $is_connected ) {
		$is_connected = filter_var( $is_connected, FILTER_VALIDATE_BOOLEAN );
		$state        = self::get_state();
		$current_step = ( $is_connected && 'connect' === $state['current_step'] ) ? 'scan' : $state['current_step'];
		$is_scanning  = (bool) get_option( 'gdpr_scanning_action_hash' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads the screen slug.
		$page      = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$auto_open = self::AUTO_OPEN_PAGE === $page && in_array( $state['status'], array( 'not_started', 'in_progress' ), true );

		// Screens enqueue from their render callback, after <head>, so WordPress would only print this
		// stylesheet in the footer and an auto-opened wizard would show unstyled until then.
		wp_enqueue_style( 'wplp-onboarding-wizard', GDPR_URL . 'admin/css/wplp-onboarding-wizard.css', array(), GDPR_COOKIE_CONSENT_VERSION );
		wp_print_styles( 'wplp-onboarding-wizard' );
		wp_enqueue_script( 'wplp-onboarding-wizard', GDPR_URL . 'admin/js/wplp-onboarding-wizard.js', array( 'jquery' ), GDPR_COOKIE_CONSENT_VERSION, true );
		wp_localize_script(
			'wplp-onboarding-wizard',
			'wplp_wizard_data',
			array(
				'scan_nonce' => wp_create_nonce( 'wpl_cookie_scanner' ),
				'messages'   => array(
					'scan_failed'   => __( 'The scan could not be started. Please try again. If the problem persists, please raise a support ticket.', 'gdpr-cookie-consent' ),
					'scan_timeout'  => __( 'The scan did not finish. Please try again. If the problem persists, please raise a support ticket.', 'gdpr-cookie-consent' ),
					'pages_limit'   => __( 'You have exhausted your pages limit. Please upgrade your plan to continue scanning.', 'gdpr-cookie-consent' ),
					'monthly_limit' => __( 'You have exhausted your monthly scan limit. Either wait for a month or upgrade your plan to continue scanning.', 'gdpr-cookie-consent' ),
				),
			)
		);

		include GDPR_COOKIE_CONSENT_PLUGIN_PATH . 'admin/partials/wplp-onboarding-wizard.php';
	}

	/**
	 * AJAX (wplp_wizard_save): saves a status and/or a step. Uses the screens' gdpr_localize_data nonce.
	 */
	public static function ajax_save() {
		check_ajax_referer( 'gdpr-cookie-consent' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$state   = self::get_state();
		$changed = false;
		foreach ( array( 'status' => self::CLIENT_STATUSES, 'current_step' => self::BUILT_STEPS ) as $key => $allowed ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				continue;
			}
			$value = sanitize_key( wp_unslash( $_POST[ $key ] ) );
			if ( ! in_array( $value, $allowed, true ) ) {
				wp_send_json_error( null, 400 );
			}
			$state[ $key ] = $value;
			$changed       = true;
		}
		if ( ! $changed ) {
			wp_send_json_error( null, 400 );
		}

		$state['updated_at'] = time();
		update_option( self::OPTION, $state, false );
		wp_send_json_success( $state );
	}
}
