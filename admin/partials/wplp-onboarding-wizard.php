<?php
/**
 * Onboarding wizard markup.
 *
 * Printed by Gdpr_Cookie_Consent_Onboarding_Wizard::render(), which sets $is_connected, $is_scanning,
 * $current_step, $auto_open and $banner. It must be in the page HTML before admin-revamp.js runs: that script binds the Connect
 * button (.gdpr-dashboard-start-auth) on load.
 *
 * @package Gdpr_Cookie_Consent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Set by Gdpr_Cookie_Consent_Onboarding_Wizard::render().
 *
 * @var bool   $is_connected
 * @var bool   $is_scanning
 * @var bool   $scan_timed_out The latest scan got no results within an hour.
 * @var string $scan_timeout   The message for that.
 * @var bool   $scan_completed The latest scan completed.
 * @var string $account_email The connected WPLP account's email, or '' if there is none.
 * @var string $current_step
 * @var bool   $auto_open
 * @var array  $banner Step 3's choices, see get_banner_fields().
 */

$wplp_wizard_labels = Gdpr_Cookie_Consent_Onboarding_Wizard::get_step_labels();
$wplp_wizard_domain = wp_parse_url( home_url(), PHP_URL_HOST );

// Inline icons, so the wizard needs no extra requests.
$wplp_wizard_icon_globe = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9.5"/><path d="M2.5 12h19M12 2.5c2.5 2.6 3.8 5.8 3.8 9.5s-1.3 6.9-3.8 9.5c-2.5-2.6-3.8-5.8-3.8-9.5s1.3-6.9 3.8-9.5z"/></svg>';
$wplp_wizard_icon_search = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="11.5" r="9.5"/><path d="M18.5 18.5l3 3.5"/></svg>';
$wplp_wizard_icon_arrow = '<svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M1.5 8h13M10 3.5L14.5 8 10 12.5"/></svg>';
$wplp_wizard_icon_check = '<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="M2.5 6.2l2.2 2.2 4.8-4.8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
// The Pro crown used across the plugin's settings, in a darker gold for 3:1 contrast (WCAG 1.4.11).
$wplp_wizard_icon_crown = '<svg width="16" height="16" viewBox="0 0 640 640" fill="#B7791F" aria-hidden="true" focusable="false"><path d="M345 151.2C354.2 143.9 360 132.6 360 120C360 97.9 342.1 80 320 80C297.9 80 280 97.9 280 120C280 132.6 285.9 143.9 295 151.2L226.6 258.8C216.6 274.5 195.3 278.4 180.4 267.2L120.9 222.7C125.4 216.3 128 208.4 128 200C128 177.9 110.1 160 88 160C65.9 160 48 177.9 48 200C48 221.8 65.5 239.6 87.2 240L119.8 457.5C124.5 488.8 151.4 512 183.1 512L456.9 512C488.6 512 515.5 488.8 520.2 457.5L552.8 240C574.5 239.6 592 221.8 592 200C592 177.9 574.1 160 552 160C529.9 160 512 177.9 512 200C512 208.4 514.6 216.3 519.1 222.7L459.7 267.3C444.8 278.5 423.5 274.6 413.5 258.9L345 151.2z"/><path d="M180 550H460" fill="none" stroke="#B7791F" stroke-width="28" stroke-linecap="round"/></svg>';
?>
<dialog id="wplp-onboarding-wizard" class="wplp-wizard" aria-label="<?php esc_attr_e( 'Cookie Consent setup', 'gdpr-cookie-consent' ); ?>">
	<div class="wplp-wizard-header">
		<img class="wplp-wizard-logo" src="<?php echo esc_url( GDPR_URL . 'admin/images/WPLPCompliancePlatformWhite.png' ); ?>" alt="<?php esc_attr_e( 'WPLP Compliance Platform', 'gdpr-cookie-consent' ); ?>">
		<a class="wplp-wizard-help" href="https://wplegalpages.com/docs/wplp-docs/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Help', 'gdpr-cookie-consent' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'gdpr-cookie-consent' ); ?></span></a>
	</div>

	<div class="wplp-wizard-main">
		<div class="wplp-wizard-nav">
			<?php // The current step has aria-current; the CSS marks the steps before it as done, except skipped ones (data-skipped): without a connection, Connect and Scan. ?>
			<ol class="wplp-wizard-stepper">
				<?php foreach ( Gdpr_Cookie_Consent_Onboarding_Wizard::STEPS as $wplp_wizard_i => $wplp_wizard_step ) : ?>
					<li class="wplp-wizard-stepper-item" data-step="<?php echo esc_attr( $wplp_wizard_step ); ?>"<?php echo $wplp_wizard_step === $current_step ? ' aria-current="step"' : ''; ?><?php echo ( ! $is_connected && in_array( $wplp_wizard_step, array( 'connect', 'scan' ), true ) ) ? ' data-skipped' : ''; ?>>
						<span class="wplp-wizard-stepper-dot">
							<span class="wplp-wizard-stepper-num"><?php echo esc_html( $wplp_wizard_i + 1 ); ?></span>
							<?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
							<?php if ( 'scan' === $wplp_wizard_step && ! $is_connected ) : ?>
								<?php // Why Scan is skipped, on hover. Screen readers hear "skipped" from the status below. ?>
								<span class="wplp-wizard-tip wplp-wizard-tip-connect" role="tooltip" aria-hidden="true"><?php esc_html_e( 'Connect your WPLP account to scan your website.', 'gdpr-cookie-consent' ); ?></span>
							<?php endif; ?>
						</span>
						<span class="wplp-wizard-stepper-label"><?php echo esc_html( $wplp_wizard_labels[ $wplp_wizard_step ] ); ?></span>
						<?php // ", completed" / ", skipped", for screen readers: filled in by the JS. ?>
						<span class="screen-reader-text wplp-wizard-stepper-status"></span>
					</li>
				<?php endforeach; ?>
			</ol>
			<button type="button" class="wplp-wizard-exit">
				<?php esc_html_e( 'Exit Setup', 'gdpr-cookie-consent' ); ?>
				<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="M9 3L3 9M3 3l6 6" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
			</button>
		</div>

		<?php // Step outlet: a later Vue bundle can mount here. ?>
		<div class="wplp-wizard-outlet">

			<?php // Step 1: Connect. ?>
			<section class="wplp-wizard-step" data-step="connect"<?php echo 'connect' === $current_step ? '' : ' hidden'; ?>>
				<div class="wplp-wizard-card">
					<div class="wplp-wizard-art" aria-hidden="true">
						<span class="wplp-wizard-tile"><?php echo $wplp_wizard_icon_globe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						<span class="wplp-wizard-dots"><i></i><i></i><i></i></span>
						<span class="wplp-wizard-link-badge">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M10 13a5 5 0 007.5.5l3-3a5 5 0 00-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 00-7.5-.5l-3 3a5 5 0 007 7l1.7-1.7"/></svg>
						</span>
						<span class="wplp-wizard-dots"><i></i><i></i><i></i></span>
						<span class="wplp-wizard-tile wplp-wizard-tile-wplp"><span class="wplp-wizard-tile-mark"></span></span>
					</div>

					<h1 class="wplp-wizard-title" tabindex="-1" data-when="disconnected"<?php echo $is_connected ? ' hidden' : ''; ?>><?php esc_html_e( 'Connect your WPLP account', 'gdpr-cookie-consent' ); ?></h1>
					<h1 class="wplp-wizard-title" tabindex="-1" data-when="connected"<?php echo $is_connected ? '' : ' hidden'; ?>><?php esc_html_e( 'Your WPLP account is connected', 'gdpr-cookie-consent' ); ?></h1>
					<p class="wplp-wizard-lead" data-when="disconnected"<?php echo $is_connected ? ' hidden' : ''; ?>><?php esc_html_e( 'Connect this site to scan it for cookies and manage your banner from one place.', 'gdpr-cookie-consent' ); ?></p>
					<p class="wplp-wizard-lead" data-when="connected"<?php echo $is_connected ? '' : ' hidden'; ?>><?php esc_html_e( 'Next: scan your website for cookies.', 'gdpr-cookie-consent' ); ?></p>

					<div class="wplp-wizard-site">
						<span class="wplp-wizard-site-icon"><?php echo $wplp_wizard_icon_globe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						<span class="wplp-wizard-site-name"><?php echo esc_html( $wplp_wizard_domain ); ?></span>
						<span class="wplp-wizard-badge is-connected" data-when="connected"<?php echo $is_connected ? '' : ' hidden'; ?>><?php esc_html_e( 'Connected', 'gdpr-cookie-consent' ); ?></span>
						<span class="wplp-wizard-badge" data-when="disconnected"<?php echo $is_connected ? ' hidden' : ''; ?>><?php esc_html_e( 'Not Connected', 'gdpr-cookie-consent' ); ?></span>
					</div>

					<ul class="wplp-wizard-benefits">
						<li><span class="wplp-wizard-benefit-check"><?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span><?php esc_html_e( 'Scan your site for cookies. The scan runs on our servers.', 'gdpr-cookie-consent' ); ?></li>
						<li><span class="wplp-wizard-benefit-check"><?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span><?php esc_html_e( 'Consent records are saved in your WordPress database.', 'gdpr-cookie-consent' ); ?></li>
						<li><span class="wplp-wizard-benefit-check"><?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span><?php esc_html_e( 'Manage your site from one login. Paid plans cover 3 to 100 sites.', 'gdpr-cookie-consent' ); ?></li>
					</ul>

					<p class="wplp-wizard-error wplp-wizard-connect-error" role="alert" hidden></p>

					<?php // Both sets are printed: the account can connect without a reload, and Back can return here. ?>
					<div class="wplp-wizard-actions">
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary" data-goto="scan" data-when="connected"<?php echo $is_connected ? '' : ' hidden'; ?>><?php esc_html_e( 'Continue', 'gdpr-cookie-consent' ); ?></button>
						<?php // .gdpr-dashboard-start-auth: admin-revamp.js runs the existing sign-in. .gdpr-signup makes it open the signup page, which links to login; the login page doesn't link to signup. ?>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-connect gdpr-dashboard-start-auth gdpr-signup" data-when="disconnected"<?php echo $is_connected ? ' hidden' : ''; ?>><?php esc_html_e( 'Connect your WPLP account', 'gdpr-cookie-consent' ); ?></button>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link wplp-wizard-skip" data-when="disconnected"<?php echo $is_connected ? ' hidden' : ''; ?>><?php esc_html_e( 'Skip for now', 'gdpr-cookie-consent' ); ?></button>
					</div>
				</div>
			</section>

			<?php // Step 2: Scan Website. The JS switches the [data-when] parts when the account connects or the scan starts. ?>
			<section class="wplp-wizard-step" data-step="scan"<?php echo 'scan' === $current_step ? '' : ' hidden'; ?>>
				<div class="wplp-wizard-card" data-when="not-scanning"<?php echo ( $is_scanning || $scan_completed ) ? ' hidden' : ''; ?>>
					<div class="wplp-wizard-art" aria-hidden="true">
						<span class="wplp-wizard-tile"><?php echo $wplp_wizard_icon_search; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
					</div>

					<h1 class="wplp-wizard-title" tabindex="-1"><?php esc_html_e( 'Scan your website for cookies', 'gdpr-cookie-consent' ); ?></h1>

					<div class="wplp-wizard-site">
						<span class="wplp-wizard-site-icon"><?php echo $wplp_wizard_icon_globe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						<span class="wplp-wizard-site-name"><?php echo esc_html( $wplp_wizard_domain ); ?></span>
						<span class="wplp-wizard-badge is-connected" data-when="connected"<?php echo $is_connected ? '' : ' hidden'; ?>><?php esc_html_e( 'Connected', 'gdpr-cookie-consent' ); ?></span>
						<span class="wplp-wizard-badge" data-when="disconnected"<?php echo $is_connected ? ' hidden' : ''; ?>><?php esc_html_e( 'Not Connected', 'gdpr-cookie-consent' ); ?></span>
					</div>

					<p class="wplp-wizard-lead"><?php esc_html_e( "WPLP checks your pages and lists the cookies and third-party services it finds. Your banner can then block them until visitors agree.", 'gdpr-cookie-consent' ); ?></p>

					<p class="wplp-wizard-note" data-when="disconnected"<?php echo $is_connected ? ' hidden' : ''; ?>>
						<?php esc_html_e( 'Cookie scanning needs a connected WPLP account.', 'gdpr-cookie-consent' ); ?>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link" data-goto="connect"><?php esc_html_e( 'Connect your account', 'gdpr-cookie-consent' ); ?></button>
					</p>

					<?php // Also filled in by the JS, when a scan it is watching doesn't finish. ?>
					<p class="wplp-wizard-scan-error" role="alert"<?php echo $scan_timed_out ? '' : ' hidden'; ?>><?php echo $scan_timed_out ? esc_html( $scan_timeout ) : ''; ?></p>

					<div class="wplp-wizard-actions wplp-wizard-actions-split">
						<?php // Only after connecting in the wizard (accountConnected()): a site that was already connected starts here. ?>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link wplp-wizard-scan-back" data-goto="connect" hidden><?php esc_html_e( 'Back', 'gdpr-cookie-consent' ); ?></button>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link" data-goto="banner"><?php esc_html_e( 'Skip for now', 'gdpr-cookie-consent' ); ?></button>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-scan"<?php disabled( ! $is_connected ); ?>>
							<?php echo $wplp_wizard_icon_search; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
							<?php esc_html_e( 'Start scan', 'gdpr-cookie-consent' ); ?>
						</button>
					</div>
				</div>

				<?php // Shown instead once the scan has started. ?>
				<div class="wplp-wizard-card wplp-wizard-progress" data-when="scanning"<?php echo $is_scanning ? '' : ' hidden'; ?>>
					<div class="wplp-wizard-progress-head">
						<span class="wplp-wizard-progress-icon" aria-hidden="true"><?php echo $wplp_wizard_icon_search; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						<div>
							<h1 class="wplp-wizard-title" tabindex="-1"><?php esc_html_e( 'Scanning your website', 'gdpr-cookie-consent' ); ?></h1>
							<p class="wplp-wizard-progress-text">
								<?php
								/* translators: %s: the website's domain. */
								echo esc_html( sprintf( __( 'Checking %s for cookies and third-party services.', 'gdpr-cookie-consent' ), $wplp_wizard_domain ) );
								?>
							</p>
						</div>
					</div>
					<p class="wplp-wizard-progress-text">
						<?php
						// The span is filled in by accountConnected() when the account is connected in the wizard.
						printf(
							/* translators: %s: the connected WPLP account's email address, or "your email" if it isn't known. */
							esc_html__( 'You don’t have to wait. Set up your banner now, and we’ll email the results to %s when the scan is done.', 'gdpr-cookie-consent' ),
							'<span class="wplp-wizard-account-email">' . esc_html( $account_email ? $account_email : __( 'your email', 'gdpr-cookie-consent' ) ) . '</span>'
						);
						?>
					</p>
					<?php // Shown if the wizard stops checking on the scan (the session expired, or the checks keep failing). ?>
					<p class="wplp-wizard-note wplp-wizard-scan-check-failed" role="status" hidden></p>
					<div class="wplp-wizard-actions wplp-wizard-actions-split">
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-continue" data-goto="banner">
							<?php esc_html_e( 'Continue to Set up banner', 'gdpr-cookie-consent' ); ?>
							<?php echo $wplp_wizard_icon_arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
						</button>
					</div>
				</div>

				<?php // Shown instead once the scan has finished. ?>
				<div class="wplp-wizard-card wplp-wizard-progress is-complete" data-when="scanned"<?php echo $scan_completed ? '' : ' hidden'; ?>>
					<div class="wplp-wizard-progress-head">
						<span class="wplp-wizard-progress-icon" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M3.5 15l7 7L24.5 7.5"/></svg></span>
						<div>
							<h1 class="wplp-wizard-title" tabindex="-1"><?php esc_html_e( 'Scan complete', 'gdpr-cookie-consent' ); ?></h1>
							<p class="wplp-wizard-progress-text">
								<?php
								printf(
									/* translators: %s: the connected WPLP account's email address, or "your email" if it isn't known. */
									esc_html__( 'We have sent the results to %s. You can review them there.', 'gdpr-cookie-consent' ),
									'<span class="wplp-wizard-account-email">' . esc_html( $account_email ? $account_email : __( 'your email', 'gdpr-cookie-consent' ) ) . '</span>'
								);
								?>
							</p>
						</div>
					</div>
					<div class="wplp-wizard-actions wplp-wizard-actions-split">
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-continue" data-goto="banner">
							<?php esc_html_e( 'Set up my banner', 'gdpr-cookie-consent' ); ?>
							<?php echo $wplp_wizard_icon_arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
						</button>
					</div>
				</div>

				<?php // Shown instead if Start Scan fails. The JS puts the reason in the paragraph. ?>
				<div class="wplp-wizard-card wplp-wizard-progress is-failed" data-when="scan-failed" hidden>
					<div class="wplp-wizard-progress-head">
						<span class="wplp-wizard-progress-icon" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M12.2 4.6L2.9 20.8a2.1 2.1 0 0 0 1.8 3.1h18.6a2.1 2.1 0 0 0 1.8-3.1L15.8 4.6a2.1 2.1 0 0 0-3.6 0z"/><path d="M14 10.5v5.5M14 19.8v.1"/></svg></span>
						<div>
							<h1 class="wplp-wizard-title" tabindex="-1"><?php esc_html_e( 'We couldn’t start the scan', 'gdpr-cookie-consent' ); ?></h1>
							<p class="wplp-wizard-progress-text">
								<?php
								/* translators: %s: the website's domain. */
								echo esc_html( sprintf( __( 'We weren’t able to start scanning %s.', 'gdpr-cookie-consent' ), $wplp_wizard_domain ) );
								?>
							</p>
						</div>
					</div>
					<p class="wplp-wizard-progress-text wplp-wizard-scan-failed-reason" role="alert"></p>
					<div class="wplp-wizard-actions wplp-wizard-actions-split">
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link" data-goto="banner"><?php esc_html_e( 'Skip for now', 'gdpr-cookie-consent' ); ?></button>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-scan wplp-wizard-scan-retry">
							<svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M16.5 10a6.5 6.5 0 1 1-2.1-4.8"/><path d="M15 2.5v3.2h-3.2"/></svg>
							<?php esc_html_e( 'Try again', 'gdpr-cookie-consent' ); ?>
						</button>
					</div>
				</div>
			</section>

			<?php // Step 3: Set up banner. Publish saves the choices and completes the wizard (ajax_publish()). ?>
			<section class="wplp-wizard-step" data-step="banner"<?php echo 'banner' === $current_step ? '' : ' hidden'; ?>>
				<?php // No <form>: Enter on a radio would submit it. The wplp_wizard_ names keep the radio groups apart from the screen behind. ?>
				<div class="wplp-wizard-card wplp-wizard-banner">
					<h1 class="wplp-wizard-title" tabindex="-1"><?php esc_html_e( 'Set up your cookie banner', 'gdpr-cookie-consent' ); ?></h1>

					<fieldset class="wplp-wizard-field">
						<legend class="wplp-wizard-label"><?php esc_html_e( 'Which privacy law should your banner follow?', 'gdpr-cookie-consent' ); ?></legend>
						<?php // Each chip has a tooltip (hover or keyboard focus), also read out through aria-describedby. ?>
						<div class="wplp-wizard-chips">
							<span class="wplp-wizard-chip-wrap">
								<label class="wplp-wizard-chip">
									<input type="radio" name="wplp_wizard_law_mode" value="manual" aria-describedby="wplp-wizard-manual-tip"<?php checked( 'manual', $banner['law_mode'] ); ?>>
									<?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
									<?php esc_html_e( 'Choose Manually', 'gdpr-cookie-consent' ); ?>
								</label>
								<span class="wplp-wizard-tip" role="tooltip" id="wplp-wizard-manual-tip"><?php esc_html_e( 'Pick one law from the list. Every visitor sees the banner for that law, wherever they are.', 'gdpr-cookie-consent' ); ?></span>
							</span>
							<?php // Free plans: [data-pro] stays disabled until a paid account connects (see unlockPro() in the JS). ?>
							<span class="wplp-wizard-chip-wrap">
								<label class="wplp-wizard-chip">
									<input type="radio" name="wplp_wizard_law_mode" value="auto" aria-describedby="wplp-wizard-auto-tip"<?php checked( 'auto', $banner['law_mode'] ); ?><?php echo $banner['is_pro'] ? '' : ' data-pro disabled'; ?>>
									<?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
									<?php esc_html_e( 'Detect Automatically', 'gdpr-cookie-consent' ); ?>
								</label>
								<?php if ( ! $banner['is_pro'] ) : ?>
									<a class="wplp-wizard-pro" href="https://wplegalpages.com/pricing?utm_source=wp_cookie_consent&amp;utm_medium=law_detector&amp;utm_campaign=plugin_upgrade" target="_blank" rel="noopener noreferrer" aria-describedby="wplp-wizard-auto-tip">
										<?php echo $wplp_wizard_icon_crown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
										<span class="screen-reader-text"><?php esc_html_e( 'Upgrade to Pro (opens in a new tab)', 'gdpr-cookie-consent' ); ?></span>
									</a>
								<?php endif; ?>
								<span class="wplp-wizard-tip" role="tooltip" id="wplp-wizard-auto-tip">
									<?php esc_html_e( "Each visitor sees the banner for their own region's law, detected from their location.", 'gdpr-cookie-consent' ); ?>
									<?php if ( ! $banner['is_pro'] ) : ?>
										<?php // For the mouse. Not a second Tab stop: the crown next to it is the same link. ?>
										<a class="wplp-wizard-tip-pro" href="https://wplegalpages.com/pricing?utm_source=wp_cookie_consent&amp;utm_medium=law_detector&amp;utm_campaign=plugin_upgrade" target="_blank" rel="noopener noreferrer" tabindex="-1"><?php esc_html_e( 'Upgrade to Pro to use it.', 'gdpr-cookie-consent' ); ?></a>
									<?php endif; ?>
								</span>
							</span>
						</div>

						<div data-when="law-manual"<?php echo 'manual' === $banner['law_mode'] ? '' : ' hidden'; ?>>
							<label class="screen-reader-text" for="wplp-wizard-law"><?php esc_html_e( 'Law', 'gdpr-cookie-consent' ); ?></label>
							<select class="wplp-wizard-select" id="wplp-wizard-law" name="wplp_wizard_law">
								<?php foreach ( $banner['laws'] as $wplp_wizard_code => $wplp_wizard_law ) : ?>
									<?php if ( $wplp_wizard_law['pro'] && ! $banner['is_pro'] ) : ?>
										<?php
										// The crown shows where the browser draws the list itself (appearance: base-select, see the CSS); there
										// '(Pro)' is only for screen readers. Other browsers drop the markup and show '(Pro)' as text.
										// unlockPro() puts back the plain name from data-name.
										?>
										<option value="<?php echo esc_attr( $wplp_wizard_code ); ?>" data-name="<?php echo esc_attr( $wplp_wizard_law['label'] ); ?>" data-pro disabled><?php echo esc_html( $wplp_wizard_law['label'] ); ?><?php echo $wplp_wizard_icon_crown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><span class="wplp-wizard-option-pro"> <?php esc_html_e( '(Pro)', 'gdpr-cookie-consent' ); ?></span></option>
									<?php else : ?>
										<option value="<?php echo esc_attr( $wplp_wizard_code ); ?>"<?php selected( $wplp_wizard_code, $banner['law'] ); ?>><?php echo esc_html( $wplp_wizard_law['label'] ); ?></option>
									<?php endif; ?>
								<?php endforeach; ?>
							</select>
						</div>
						<p class="wplp-wizard-hint" data-when="law-auto"<?php echo 'auto' === $banner['law_mode'] ? '' : ' hidden'; ?>><?php esc_html_e( "You can still edit each law's banner text later in the plugin settings.", 'gdpr-cookie-consent' ); ?></p>
					</fieldset>

					<div class="wplp-wizard-field">
						<label class="wplp-wizard-label" for="wplp-wizard-language"><?php esc_html_e( 'Banner Language', 'gdpr-cookie-consent' ); ?></label>
						<select class="wplp-wizard-select" id="wplp-wizard-language" name="wplp_wizard_language">
							<?php foreach ( $banner['languages'] as $wplp_wizard_language ) : ?>
								<option value="<?php echo esc_attr( $wplp_wizard_language['code'] ); ?>"<?php selected( $wplp_wizard_language['code'], $banner['language'] ); ?>><?php echo esc_html( $wplp_wizard_language['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>

					<fieldset class="wplp-wizard-field">
						<legend class="wplp-wizard-label"><?php esc_html_e( 'Banner Style', 'gdpr-cookie-consent' ); ?></legend>
						<div class="wplp-wizard-styles">
							<?php
							$wplp_wizard_styles = array(
								'light'   => __( 'Light', 'gdpr-cookie-consent' ),
								'dark'    => __( 'Dark', 'gdpr-cookie-consent' ),
								'minimal' => __( 'Minimal', 'gdpr-cookie-consent' ),
							);
							foreach ( $wplp_wizard_styles as $wplp_wizard_style => $wplp_wizard_style_name ) :
								?>
								<?php
								// Without a connection only Light can be picked; the others get a tooltip saying why
								// (aria-hidden in the label, so it isn't part of the name; aria-describedby reads it).
								$wplp_wizard_locked = ! $banner['is_connected'] && 'light' !== $wplp_wizard_style;
								?>
								<label class="wplp-wizard-style is-<?php echo esc_attr( $wplp_wizard_style ); ?>">
									<input type="radio" name="wplp_wizard_style" value="<?php echo esc_attr( $wplp_wizard_style ); ?>"<?php checked( $wplp_wizard_style, $banner['style'] ); ?><?php echo $wplp_wizard_locked ? ' data-connected-only disabled aria-describedby="wplp-wizard-style-tip-' . esc_attr( $wplp_wizard_style ) . '"' : ''; ?>>
									<?php // A drawing of the banner: two lines of text and two buttons. ?>
									<span class="wplp-wizard-style-preview" aria-hidden="true"><i></i><i></i><b></b><b></b></span>
									<span class="wplp-wizard-style-name"><?php echo esc_html( $wplp_wizard_style_name ); ?></span>
									<?php if ( $wplp_wizard_locked ) : ?>
										<span class="wplp-wizard-tip wplp-wizard-tip-connect" role="tooltip" id="wplp-wizard-style-tip-<?php echo esc_attr( $wplp_wizard_style ); ?>" aria-hidden="true"><?php esc_html_e( 'Connect your WPLP account to use this style.', 'gdpr-cookie-consent' ); ?></span>
									<?php endif; ?>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>

					<p class="wplp-wizard-error wplp-wizard-publish-error" role="alert" hidden></p>

					<div class="wplp-wizard-actions wplp-wizard-actions-split">
						<?php // To Scan when connected, else to step 1 (Scan was skipped): see the JS. ?>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link wplp-wizard-banner-back"><?php esc_html_e( 'Back', 'gdpr-cookie-consent' ); ?></button>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-continue wplp-wizard-publish">
							<?php esc_html_e( 'Publish & Go to Dashboard', 'gdpr-cookie-consent' ); ?>
							<?php echo $wplp_wizard_icon_arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
						</button>
					</div>
				</div>
			</section>

		</div>
	</div>

	<?php // "Skip connection?" confirmation. It dims everything below the header. ?>
	<dialog class="wplp-wizard-skip-dialog" role="alertdialog" aria-labelledby="wplp-wizard-skip-title" aria-describedby="wplp-wizard-skip-desc">
		<div class="wplp-wizard-modal">
			<span class="wplp-wizard-modal-icon" aria-hidden="true">
				<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M10.3 3.9L2.4 17.6A2 2 0 004.1 20.6h15.8a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/><path d="M12 9v4.5M12 17h.01"/></svg>
			</span>
			<h2 class="wplp-wizard-modal-title" id="wplp-wizard-skip-title"><?php esc_html_e( 'Skip connecting for now?', 'gdpr-cookie-consent' ); ?></h2>
			<p class="wplp-wizard-modal-text" id="wplp-wizard-skip-desc"><?php esc_html_e( 'You can still set up your cookie banner. To scan for cookies or use premium features, connect a WPLP account. You can do this later from the plugin.', 'gdpr-cookie-consent' ); ?></p>
			<div class="wplp-wizard-modal-actions">
				<?php // The safe choice gets focus when the dialog opens. ?>
				<?php // Scanning needs a connection, so skipping it skips Scan too. ?>
				<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link wplp-wizard-btn-auto" data-goto="banner"><?php esc_html_e( 'Skip for now', 'gdpr-cookie-consent' ); ?></button>
				<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-skip-cancel" autofocus><?php esc_html_e( 'Connect my account', 'gdpr-cookie-consent' ); ?></button>
            </div>
		</div>
	</dialog>
</dialog>
<?php
if ( $auto_open ) {
	// Open it as soon as it's parsed, so the screen behind never shows first. Drop the after-activation
	// flag from the address, so a reload doesn't reopen a wizard they've just closed.
	wp_print_inline_script_tag(
		'document.getElementById("wplp-onboarding-wizard").showModal();' .
		'var u = new URL(location.href); if (u.searchParams.has("wplp_wizard")) { u.searchParams.delete("wplp_wizard"); history.replaceState(history.state, "", u); }'
	);
}
