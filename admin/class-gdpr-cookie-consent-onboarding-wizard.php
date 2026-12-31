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
	 * The first release with the wizard. A site that ran an older one is an existing site.
	 */
	const FIRST_VERSION = '4.5.3';

	/**
	 * The only screen where the wizard opens by itself.
	 */
	const AUTO_OPEN_PAGE = 'gdpr-cookie-consent';

	/**
	 * Every status. 'not_started' and 'in_progress' open the wizard by itself. Only ajax_publish() and
	 * check_existing_site() set 'completed'.
	 */
	const STATUSES = array( 'not_started', 'in_progress', 'dismissed', 'completed' );

	/**
	 * Statuses the browser may save: the setup card's button and closing the wizard.
	 */
	const CLIENT_STATUSES = array( 'in_progress', 'dismissed' );

	/**
	 * Steps shown in the stepper, in order.
	 */
	const STEPS = array( 'connect', 'scan', 'banner' );

	/**
	 * Steps that have a screen.
	 */
	const BUILT_STEPS = array( 'connect', 'scan', 'banner' );

	/**
	 * Step 3's banner styles. Each one is a template from the settings page, so that page shows it as selected:
	 * these are that template's colours, sizes (in px) and layout. Keep them in step with the template library.
	 *
	 * 'solid' buttons are filled with the accent colour, the others are outlined. 'min_width' is per button, and
	 * 'layouts' and 'structure' are merged into the banner builder's settings (see gdpr_add_banner_builder_settings_once()).
	 */
	const BANNER_STYLES = array(
		'light'   => array(
			'template'      => 'new_default',
			'background'    => '#F8FBFF',
			'text'          => '#3A3A41',
			'accent'        => '#074FA8',
			'outline'       => '#074FA8',
			'solid_decline' => true,
			'radius'        => '8',
			'button_radius' => '0',
			'button_border' => '1',
			'min_width'     => array( 132, 132, 132, 132 ),
			'layouts'       => array(
				'c2' => array( 'justify' => 'start', 'direction' => 'col' ),
				'c4' => array( 'justify' => 'start', 'direction' => 'row' ),
				'c5' => array( 'justify' => 'start', 'direction' => 'row' ),
				'c6' => array( 'justify' => 'end', 'direction' => 'row' ),
			),
			'structure'     => array(
				'c5' => array( 'settings', 'accept', 'decline', 'accept_all' ),
				'c6' => array(),
			),
		),
		'dark'    => array(
			'template'      => 'dark',
			'background'    => '#262626',
			'text'          => '#FFFFFF',
			'accent'        => '#4570DC',
			'outline'       => '#FFFFFF',
			'solid_decline' => false,
			'radius'        => '0',
			'button_radius' => '0',
			'button_border' => '2',
			'min_width'     => array( 110, 100, 100, 140 ),
			'layouts'       => array(
				'c2' => array( 'justify' => 'start', 'direction' => 'col' ),
				'c4' => array( 'justify' => 'start', 'direction' => 'row' ),
				'c5' => array( 'justify' => 'start', 'direction' => 'row' ),
				'c6' => array( 'justify' => 'end', 'direction' => 'row' ),
			),
			'structure'     => array(
				'c5' => array( 'decline', 'settings' ),
				'c6' => array( 'accept', 'accept_all' ),
			),
		),
		'minimal' => array(
			'template'      => 'bold',
			'background'    => '#FFFFFF',
			'text'          => '#3F3F46',
			'accent'        => '#011638',
			'outline'       => '#011638',
			'solid_decline' => false,
			'radius'        => '10',
			'button_radius' => '10',
			'button_border' => '2',
			'min_width'     => array( 140, 140, 140, 140 ),
			'layouts'       => array(
				'c2' => array( 'justify' => 'start', 'direction' => 'row' ),
				'c4' => array( 'justify' => 'start', 'direction' => 'col' ),
				'c5' => array( 'justify' => 'center', 'direction' => 'row' ),
				'c6' => array( 'justify' => 'center', 'direction' => 'row' ),
			),
			'structure'     => array(
				'c5' => array( 'accept_all', 'accept' ),
				'c6' => array( 'decline', 'settings' ),
			),
		),
	);

	/**
	 * The banner's own style keys are named differently in its two A/B test variants (suffixes 1 and 2).
	 * Every other key is the same name plus the suffix. See wpl_set_default_ab_testing_banner().
	 */
	const AB_VARIANT_KEYS = array(
		'background'               => 'cookie_bar_color',
		'opacity'                  => 'cookie_bar_opacity',
		'background_border_style'  => 'border_style',
		'background_border_width'  => 'cookie_bar_border_width',
		'background_border_color'  => 'cookie_border_color',
		'background_border_radius' => 'cookie_bar_border_radius',
	);

	/**
	 * The plugin's admin object, for the settings helpers it owns (changeLanguage(), the MaxMind download).
	 *
	 * @var Gdpr_Cookie_Consent_Admin
	 */
	private $admin;

	/**
	 * Only needed for ajax_publish(); everything else is static.
	 *
	 * @param Gdpr_Cookie_Consent_Admin $admin The plugin's admin object.
	 */
	public function __construct( $admin ) {
		$this->admin = $admin;
	}

	/**
	 * Saved progress, with defaults for a fresh install and anything invalid.
	 *
	 * @return array { status, current_step, updated_at, existing once check_existing_site() has run, and banner_style once published }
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
	 * Finds out, once per site, whether the plugin was already in use before the wizard existed, and saves it
	 * as 'existing'. An existing site with a connected account is already set up, so its wizard is marked completed.
	 *
	 * Hooked to admin_init before priority 5, where Gdpr_Cookie_Consent_Admin::admin_init() overwrites
	 * gdpr_version_number. That happens on AJAX requests too, so this can't skip them.
	 *
	 * Once only: an existing site can connect its account in the wizard's first step, and must still get the
	 * other steps after the page reloads.
	 *
	 * @return void
	 */
	public static function check_existing_site() {
		$state = self::get_state();
		if ( 'completed' === $state['status'] || isset( $state['existing'] ) ) {
			return;
		}

		require_once GDPR_COOKIE_CONSENT_PLUGIN_PATH . 'includes/settings/class-gdpr-cookie-consent-settings.php';
		$is_connected = filter_var( ( new GDPR_Cookie_Consent_Settings() )->get( 'account', 'connected' ), FILTER_VALIDATE_BOOLEAN );

		// my_plugin_version is the first version from 4.3.5 on that the site ran, gdpr_version_number the last one.
		$last_version  = get_option( 'gdpr_version_number' );
		$first_version = get_option( 'my_plugin_version', $last_version );

		// Sites from before 4.3.5 lost both when they updated to 4.5.3. There, a connection without any wizard
		// progress is an older one, as connecting in the wizard saves progress.
		$state['existing'] = ( $first_version && version_compare( $first_version, self::FIRST_VERSION, '<' ) )
			|| ( self::FIRST_VERSION === $last_version && $is_connected && ! $state['updated_at'] );
		if ( $state['existing'] && $is_connected ) {
			$state['status']     = 'completed';
			$state['updated_at'] = time();
		}
		if ( ! update_option( self::OPTION, $state, false ) ) {
			// Another request saved the same answer first. WordPress then keeps the old value cached, and this
			// page would still show the wizard.
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	/**
	 * The steps' names, in order.
	 *
	 * @return array Step => label.
	 */
	public static function get_step_labels() {
		return array(
			'connect' => __( 'Connect', 'gdpr-cookie-consent' ),
			'scan'    => __( 'Scan Website', 'gdpr-cookie-consent' ),
			'banner'  => __( 'Set up banner', 'gdpr-cookie-consent' ),
		);
	}

	/**
	 * The step the wizard opens on.
	 *
	 * A connected site starts on Scan (step 1 is only for connecting). A site that isn't connected
	 * skips Scan, which needs a connection, so it can't be left there either.
	 *
	 * @param string $current_step The saved step.
	 * @param bool   $is_connected Whether the WPLP account is connected.
	 * @return string
	 */
	private static function get_current_step( $current_step, $is_connected ) {
		if ( $is_connected && 'connect' === $current_step ) {
			return 'scan';
		}
		if ( ! $is_connected && 'scan' === $current_step ) {
			return 'connect';
		}
		return $current_step;
	}

	/**
	 * Prints the setup card, which opens the wizard. Called from the Cookie Consent section's template,
	 * under its tabs (not on the dashboard). Needs render() first, for the styles and the JS. Not shown once the wizard is completed.
	 *
	 * @param mixed $is_connected See render().
	 */
	public static function render_card( $is_connected ) {
		$state = self::get_state();
		if ( 'completed' === $state['status'] ) {
			return;
		}
		$is_connected = filter_var( $is_connected, FILTER_VALIDATE_BOOLEAN );
		$current_step = self::get_current_step( $state['current_step'], $is_connected );

		include GDPR_COOKIE_CONSENT_PLUGIN_PATH . 'admin/partials/wplp-onboarding-wizard-card.php';
	}

	/**
	 * Prints the wizard. Called from the Cookie Consent section's template, before its navbar (not on the
	 * dashboard). Once completed it can't be run again, so nothing is printed or loaded.
	 *
	 * @param mixed $is_connected GDPR_Cookie_Consent_Settings::is_connected(). The connection is shared
	 * with WP Legal Pages, so connecting there also skips the Connect step here.
	 */
	public static function render( $is_connected ) {
		$state = self::get_state();
		if ( 'completed' === $state['status'] ) {
			return;
		}
		$is_connected = filter_var( $is_connected, FILTER_VALIDATE_BOOLEAN );
		$current_step = self::get_current_step( $state['current_step'], $is_connected );
		$is_scanning  = (bool) get_option( 'gdpr_scanning_action_hash' );
		$banner       = self::get_banner_fields();
		// get_email() returns an array when no email is stored.
		$account_email = $is_connected ? ( new GDPR_Cookie_Consent_Settings() )->get_email() : '';
		$account_email = is_string( $account_email ) ? sanitize_email( $account_email ) : '';

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only reads which screen this is.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// Set by the redirect after the plugin is activated: open it even if it was closed before.
		$after_activation = isset( $_GET['wplp_wizard'] );
		// phpcs:enable
		$auto_open = self::AUTO_OPEN_PAGE === $page && ( $after_activation || in_array( $state['status'], array( 'not_started', 'in_progress' ), true ) );

		// Screens enqueue from their render callback, after <head>, so WordPress would only print this
		// stylesheet in the footer and an auto-opened wizard would show unstyled until then.
		wp_enqueue_style( 'wplp-onboarding-wizard', GDPR_URL . 'admin/css/wplp-onboarding-wizard.css', array(), GDPR_COOKIE_CONSENT_VERSION );
		wp_print_styles( 'wplp-onboarding-wizard' );
		wp_enqueue_script( 'wplp-onboarding-wizard', GDPR_URL . 'admin/js/wplp-onboarding-wizard.js', array( 'jquery' ), GDPR_COOKIE_CONSENT_VERSION, true );
		global $wpdb;
		// The latest recorded scan: a scan the wizard watches has finished once a newer one appears.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table, read once per screen.
		$last_scan    = $wpdb->get_row( "SELECT id_wpl_cookie_scan, status FROM {$wpdb->prefix}wpl_cookie_scan ORDER BY id_wpl_cookie_scan DESC LIMIT 1", ARRAY_A );
		$scan_timeout = __( 'The scan did not finish. Please try again. If the problem persists, please raise a support ticket.', 'gdpr-cookie-consent' );
		// How the latest scan ended, if it did while the wizard was closed and the JS wasn't there to show it:
		// 1 is not completed (no results within an hour), 2 completed.
		$scan_status    = $is_connected && ! $is_scanning ? (int) ( $last_scan['status'] ?? 0 ) : 0;
		$scan_timed_out = 1 === $scan_status;
		$scan_completed = 2 === $scan_status;
		wp_localize_script(
			'wplp-onboarding-wizard',
			'wplp_wizard_data',
			array(
				'is_connected' => $is_connected,
				'scan_nonce'   => wp_create_nonce( 'wpl_cookie_scanner' ),
				'last_scan_id' => (int) ( $last_scan['id_wpl_cookie_scan'] ?? 0 ),
				'messages'     => array(
					'scan_failed'       => __( 'This can happen if your website was temporarily unreachable. Please try again. If the problem continues, you can skip this step for now and run the scan later from the Cookie Consent dashboard.', 'gdpr-cookie-consent' ),
					'no_plan'           => __( 'Your WPLP plan has no activations left for this site. Upgrade your plan, then try again.', 'gdpr-cookie-consent' ),
					'scan_timeout'      => $scan_timeout,
					'pages_limit'       => __( 'You have exhausted your pages limit. Please upgrade your plan to continue scanning.', 'gdpr-cookie-consent' ),
					'monthly_limit'     => __( 'You have exhausted your monthly scan limit. Either wait for a month or upgrade your plan to continue scanning.', 'gdpr-cookie-consent' ),
					'publish_failed'    => __( 'Your banner settings could not be saved. Please try again. If the problem persists, please raise a support ticket.', 'gdpr-cookie-consent' ),
					// The scanner's own reply when a scan is already running (same string, so the same translation).
					'already_scanning'  => __( 'Scanning already in progress.', 'gdpr-cookie-consent' ),
					'scan_check_failed' => __( 'We can\'t check on the scan right now. It keeps running on our servers, and we will email you the results.', 'gdpr-cookie-consent' ),
					'session_expired'   => __( 'Your session has expired. Please reload the page and try again.', 'gdpr-cookie-consent' ),
					'connect_failed'    => __( 'Your account could not be connected. Please try again. If the problem persists, please raise a support ticket.', 'gdpr-cookie-consent' ),
					'connect_refused'   => __( 'Your WPLP account could not be connected to this site. Your plan may have reached its limit: upgrade it, or connect another account.', 'gdpr-cookie-consent' ),
					/* translators: read by screen readers after a stepper step's name. */
					'step_done'         => __( 'completed', 'gdpr-cookie-consent' ),
					/* translators: read by screen readers after a stepper step's name. */
					'step_skipped'      => __( 'skipped', 'gdpr-cookie-consent' ),
				),
			)
		);

		include GDPR_COOKIE_CONSENT_PLUGIN_PATH . 'admin/partials/wplp-onboarding-wizard.php';
	}

	/**
	 * Step 3's choices, filled in from the current settings.
	 *
	 * Free plans (no account, or the free plan) get manual law selection and the laws that aren't
	 * Pro-only, like the settings page; the saved choice falls back to GDPR if it isn't one of those.
	 *
	 * @return array { is_connected, is_pro, laws: array of { code, label, pro }, languages, law_mode, law, language, style }
	 */
	private static function get_banner_fields() {
		require_once GDPR_COOKIE_CONSENT_PLUGIN_PATH . 'includes/settings/class-gdpr-cookie-consent-settings.php';
		$is_connected = filter_var( ( new GDPR_Cookie_Consent_Settings() )->is_connected(), FILTER_VALIDATE_BOOLEAN );
		$is_pro       = ! Gdpr_Cookie_Consent_Admin::gdpr_is_free_tier();
		$pro_only     = Gdpr_Cookie_Consent_Admin::gdpr_pro_only_law_codes();
		$settings     = Gdpr_Cookie_Consent::gdpr_get_settings();

		$laws = array();
		foreach ( Gdpr_Cookie_Consent_Admin::get_cookie_usage_for_options() as $label => $data ) {
			$laws[ $data['code'] ] = array(
				'label' => $label,
				'pro'   => in_array( $data['code'], $pro_only, true ),
			);
		}

		$law = Gdpr_Cookie_Consent_Admin::migrate_legacy_law_code( $settings['cookie_usage_for'] ?? 'gdpr' );
		if ( ! isset( $laws[ $law ] ) || ( $laws[ $law ]['pro'] && ! $is_pro ) ) {
			$law = 'gdpr';
		}
		$style = self::get_state()['banner_style'] ?? '';

		return array(
			'is_connected' => $is_connected,
			'is_pro'       => $is_pro,
			'laws'         => $laws,
			'languages'    => Gdpr_Cookie_Consent_Admin::get_banner_language_options(),
			'law_mode'     => ( $is_pro && 'auto' === get_option( 'gdpr_law_selection_mode', 'manual' ) ) ? 'auto' : 'manual',
			'law'          => $law,
			'language'     => $settings['lang_selected'] ?? 'en',
			// Without a connection only Light is available.
			'style'        => ( $is_connected && isset( self::BANNER_STYLES[ $style ] ) ) ? $style : 'light',
		);
	}

	/**
	 * A style's option values, for the banner's own keys (see AB_VARIANT_KEYS for its variants).
	 *
	 * Only the look changes: which buttons show and the font stay as they are, so a template that hides
	 * Reject doesn't remove it here.
	 *
	 * @param array $palette One of BANNER_STYLES.
	 * @return array Option key => value.
	 */
	private static function get_style_values( $palette ) {
		$filled  = array( $palette['accent'], '#FFFFFF', $palette['accent'] );
		$outline = array( $palette['background'], $palette['outline'], $palette['outline'] );
		$decline = $palette['solid_decline'] ? $filled : $outline;
		$revoke  = $palette['solid_decline'] ? $filled : array( $palette['background'], $palette['accent'] );

		$values = array(
			'background'                                  => $palette['background'],
			'opacity'                                     => '1',
			'background_border_style'                     => 'none',
			'background_border_width'                     => '1',
			'background_border_color'                     => $palette['accent'],
			'background_border_radius'                    => $palette['radius'],
			'cookie_text_color'                           => $palette['text'],
			'cookie_heading_color'                        => $palette['text'],
			'button_donotsell_link_color'                 => $palette['accent'],
			'button_revoke_consent_background_color'      => $revoke[0],
			'button_revoke_consent_text_color'            => $revoke[1],
			'ccpa_button_revoke_consent_background_color' => $revoke[0],
			'ccpa_button_revoke_consent_text_color'       => $revoke[1],
		);

		// Option prefix => look (background, text, border). Accept All spells "button" as "btn" in its border and opacity keys.
		$buttons = array(
			'button_accept_'     => $filled,
			'button_accept_all_' => $filled,
			'button_decline_'    => $decline,
			'button_confirm_'    => $filled,
			'button_settings_'   => $outline,
			'button_cancel_'     => $outline,
			'button_readmore_'   => $outline,
		);
		foreach ( $buttons as $prefix => $look ) {
			$part = 'button_accept_all_' === $prefix ? 'btn' : 'button';

			$values[ "{$prefix}button_color" ]          = $look[0];
			$values[ "{$prefix}link_color" ]            = $look[1];
			$values[ "{$prefix}{$part}_border_color" ]  = $look[2];
			$values[ "{$prefix}{$part}_border_style" ]  = 'solid';
			$values[ "{$prefix}{$part}_border_width" ]  = 'button_readmore_' === $prefix ? '1' : $palette['button_border'];
			$values[ "{$prefix}{$part}_border_radius" ] = $palette['button_radius'];
			$values[ "{$prefix}{$part}_opacity" ]       = '1';
		}

		return $values;
	}

	/**
	 * Applies a style to the banner and to its two A/B test variants, as picking a template on the
	 * settings page does.
	 *
	 * @param array  $options The plugin settings.
	 * @param string $style   A BANNER_STYLES key.
	 * @return array The settings with the style applied.
	 */
	private static function apply_banner_style( $options, $style ) {
		foreach ( self::get_style_values( self::BANNER_STYLES[ $style ] ) as $key => $value ) {
			$variant = self::AB_VARIANT_KEYS[ $key ] ?? $key;

			$options[ $key ]           = $value;
			$options[ $variant . '1' ] = $value;
			$options[ $variant . '2' ] = $value;
		}

		$palette = self::BANNER_STYLES[ $style ];
		if ( ( $options['template'] ?? '' ) === $palette['template'] ) {
			return $options; // Already this template: keep any layout changes made in the banner builder.
		}

		// For 'dark' and 'bold', gdpr_initialise() loads selected_template_json on the admin page that opens next.
		$options['template'] = $palette['template'];
		if ( 'new_default' === $palette['template'] ) {
			$options['selected_template_json'] = wp_json_encode( get_option( 'gdpr_default_template_object' ) );
		}

		$sizes = array_combine( array( 'button_accept_all_btn', 'button_accept_button', 'button_decline_button', 'button_settings_button' ), $palette['min_width'] );
		foreach ( array( '', '1', '2' ) as $suffix ) {
			foreach ( $sizes as $button => $min_width ) {
				$options[ "{$button}_min_width{$suffix}" ] = $min_width;
				$options[ "{$button}_width{$suffix}" ]     = 'fit';
			}
		}

		$layouts   = json_decode( $options['banner_layouts'] ?? '', true );
		$structure = json_decode( $options['banner_structure'] ?? '', true );

		$layouts   = array_merge( is_array( $layouts ) ? $layouts : array(), array( 'c1' => array( 'justify' => 'start', 'direction' => 'row' ) ), $palette['layouts'] );
		$structure = array_merge( is_array( $structure ) ? $structure : array(), array( 'c1' => array( 'logo', 'heading' ) ), $palette['structure'] );

		$options['banner_layouts']   = wp_json_encode( $layouts );
		$options['banner_structure'] = wp_json_encode( $structure );
		return $options;
	}

	/**
	 * AJAX (wplp_wizard_publish): saves step 3's choices, turns the banner on and marks the wizard completed.
	 *
	 * The same rules as the settings page: a free plan gets manual law selection and no Pro-only law.
	 * Dark and Minimal need a connected account: without one the banner gets Light.
	 * Uses the screens' gdpr_localize_data nonce.
	 */
	public function ajax_publish() {
		check_ajax_referer( 'gdpr-cookie-consent' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$fields = self::get_banner_fields();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$law_mode = isset( $_POST['law_mode'] ) ? sanitize_key( wp_unslash( $_POST['law_mode'] ) ) : '';
		$law      = isset( $_POST['law'] ) ? sanitize_key( wp_unslash( $_POST['law'] ) ) : '';
		$language = isset( $_POST['language'] ) ? sanitize_text_field( wp_unslash( $_POST['language'] ) ) : '';
		$style    = isset( $_POST['style'] ) ? sanitize_key( wp_unslash( $_POST['style'] ) ) : '';
		// phpcs:enable

		if ( ! $fields['is_connected'] ) {
			$style = 'light';
		}
		if ( ! in_array( $law_mode, array( 'auto', 'manual' ), true ) || ! isset( $fields['laws'][ $law ], self::BANNER_STYLES[ $style ] )
			|| ! in_array( $language, wp_list_pluck( $fields['languages'], 'code' ), true ) ) {
			wp_send_json_error( null, 400 );
		}
		if ( ! $fields['is_pro'] ) {
			$law_mode = 'manual';
			if ( $fields['laws'][ $law ]['pro'] ) {
				$law = 'gdpr';
			}
		}
		// Auto mode resolves the law per visitor. The stored one only applies if auto stops working
		// (account disconnected, plan lapsed), so keep it opt-in.
		if ( 'auto' === $law_mode ) {
			$law = 'gdpr';
		}

		$options  = Gdpr_Cookie_Consent::gdpr_get_settings();
		$old_mode = get_option( 'gdpr_law_selection_mode', 'manual' );
		// The banner texts depend on the law and the language: translate them again if either changed,
		// as the settings page does. Unchanged, any texts the user edited stay as they are.
		// In auto mode the stored law is only a fallback, so a change to it doesn't count.
		$translate = ( 'auto' !== $law_mode && $options['cookie_usage_for'] !== $law ) || ( $options['lang_selected'] ?? 'en' ) !== $language || $old_mode !== $law_mode;

		$options['cookie_usage_for'] = $law;
		$options['lang_selected']    = $language;
		$options['is_on']            = 'true';
		$options                     = self::apply_banner_style( $options, $style );
		if ( $translate ) {
			$options = $this->admin->changeLanguage( $options );
		}
		update_option( GDPR_COOKIE_CONSENT_SETTINGS_FIELD, $options );

		// Automatic detection looks visitors up in the MaxMind database.
		if ( 'auto' === $law_mode && 'auto' !== $old_mode ) {
			$this->admin->auto_update_maxminddb();
			$this->admin->download_maxminddb();
		}
		update_option( 'gdpr_law_selection_mode', $law_mode );
		// US state laws are opt-out: scripts run until the visitor objects.
		update_option( 'wpl_bypass_script_blocker', 'us_state_laws' === $law ? 1 : 0 );

		$state                 = self::get_state();
		$state['status']       = 'completed';
		$state['current_step'] = 'banner';
		$state['banner_style'] = $style;
		$state['updated_at']   = time();
		update_option( self::OPTION, $state, false );

		wp_send_json_success( array( 'redirect' => admin_url( 'admin.php?page=wplp-dashboard' ) ) );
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
		// Completed is final: a wizard still open in another tab can't bring it back.
		if ( 'completed' === $state['status'] ) {
			wp_send_json_success( $state );
		}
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
