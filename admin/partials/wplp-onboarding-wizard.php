<?php
/**
 * Onboarding wizard markup.
 *
 * Printed by Gdpr_Cookie_Consent_Onboarding_Wizard::render(), which sets $is_connected, $is_scanning,
 * $current_step and $auto_open. It must be in the page HTML before admin-revamp.js runs: that script binds the Connect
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
 * @var string $current_step
 * @var bool   $auto_open
 */

$wplp_wizard_labels = array(
	'connect' => __( 'Connect', 'gdpr-cookie-consent' ),
	'scan'    => __( 'Scan Website', 'gdpr-cookie-consent' ),
	'banner'  => __( 'Set up banner', 'gdpr-cookie-consent' ),
);
$wplp_wizard_domain = wp_parse_url( home_url(), PHP_URL_HOST );

// Inline icons, so the wizard needs no extra requests.
$wplp_wizard_icon_globe = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9.5"/><path d="M2.5 12h19M12 2.5c2.5 2.6 3.8 5.8 3.8 9.5s-1.3 6.9-3.8 9.5c-2.5-2.6-3.8-5.8-3.8-9.5s1.3-6.9 3.8-9.5z"/></svg>';
$wplp_wizard_icon_search = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="11.5" r="9.5"/><path d="M18.5 18.5l3 3.5"/></svg>';
$wplp_wizard_icon_arrow = '<svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M1.5 8h13M10 3.5L14.5 8 10 12.5"/></svg>';
$wplp_wizard_icon_check = '<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="M2.5 6.2l2.2 2.2 4.8-4.8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
?>
<dialog id="wplp-onboarding-wizard" class="wplp-wizard" aria-label="<?php esc_attr_e( 'Cookie Consent setup', 'gdpr-cookie-consent' ); ?>">
	<div class="wplp-wizard-header">
		<img class="wplp-wizard-logo" src="<?php echo esc_url( GDPR_URL . 'admin/images/WPLPCompliancePlatformWhite.png' ); ?>" alt="<?php esc_attr_e( 'WPLP Compliance Platform', 'gdpr-cookie-consent' ); ?>">
		<a class="wplp-wizard-help" href="https://wplegalpages.com/docs/wplp-docs/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Help', 'gdpr-cookie-consent' ); ?></a>
	</div>

	<div class="wplp-wizard-main">
		<div class="wplp-wizard-nav">
			<?php // The current step has aria-current; the CSS marks the steps before it as done. ?>
			<ol class="wplp-wizard-stepper">
				<?php foreach ( Gdpr_Cookie_Consent_Onboarding_Wizard::STEPS as $wplp_wizard_i => $wplp_wizard_step ) : ?>
					<li class="wplp-wizard-stepper-item" data-step="<?php echo esc_attr( $wplp_wizard_step ); ?>"<?php echo $wplp_wizard_step === $current_step ? ' aria-current="step"' : ''; ?>>
						<span class="wplp-wizard-stepper-dot">
							<span class="wplp-wizard-stepper-num"><?php echo esc_html( $wplp_wizard_i + 1 ); ?></span>
							<?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
						</span>
						<span class="wplp-wizard-stepper-label"><?php echo esc_html( $wplp_wizard_labels[ $wplp_wizard_step ] ); ?></span>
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

					<h1 class="wplp-wizard-title" tabindex="-1"><?php esc_html_e( 'Connect your account', 'gdpr-cookie-consent' ); ?></h1>
					<p class="wplp-wizard-lead"><?php esc_html_e( 'Connect your website to your WPLP account to finish setting up Cookie Consent.', 'gdpr-cookie-consent' ); ?></p>

					<div class="wplp-wizard-site">
						<span class="wplp-wizard-site-icon"><?php echo $wplp_wizard_icon_globe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						<span class="wplp-wizard-site-name"><?php echo esc_html( $wplp_wizard_domain ); ?></span>
						<?php if ( $is_connected ) : ?>
							<span class="wplp-wizard-badge is-connected"><?php esc_html_e( 'Connected', 'gdpr-cookie-consent' ); ?></span>
						<?php else : ?>
							<span class="wplp-wizard-badge"><?php esc_html_e( 'Not Connected', 'gdpr-cookie-consent' ); ?></span>
						<?php endif; ?>
					</div>

					<ul class="wplp-wizard-benefits">
						<li><span class="wplp-wizard-benefit-check"><?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span><?php esc_html_e( 'Cookie scans run in the WPLP cloud, so your site stays fast.', 'gdpr-cookie-consent' ); ?></li>
						<li><span class="wplp-wizard-benefit-check"><?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span><?php esc_html_e( 'Consent records stay in your WordPress database.', 'gdpr-cookie-consent' ); ?></li>
						<li><span class="wplp-wizard-benefit-check"><?php echo $wplp_wizard_icon_check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span><?php esc_html_e( 'Manage all your sites with one login.', 'gdpr-cookie-consent' ); ?></li>
					</ul>

					<div class="wplp-wizard-actions">
						<?php if ( $is_connected ) : ?>
							<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary" data-goto="scan"><?php esc_html_e( 'Continue', 'gdpr-cookie-consent' ); ?></button>
						<?php else : ?>
							<?php // .gdpr-dashboard-start-auth: admin-revamp.js runs the existing sign-in. ?>
							<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-connect gdpr-dashboard-start-auth"><?php esc_html_e( 'Connect your WPLP account', 'gdpr-cookie-consent' ); ?></button>
							<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link wplp-wizard-skip"><?php esc_html_e( 'Skip Connection', 'gdpr-cookie-consent' ); ?></button>
						<?php endif; ?>
					</div>
				</div>
			</section>

			<?php // Step 2: Scan Website. The JS switches the [data-when] parts when the account connects or the scan starts. ?>
			<section class="wplp-wizard-step" data-step="scan"<?php echo 'scan' === $current_step ? '' : ' hidden'; ?>>
				<div class="wplp-wizard-card" data-when="not-scanning"<?php echo $is_scanning ? ' hidden' : ''; ?>>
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

					<p class="wplp-wizard-lead"><?php esc_html_e( "WPLP will check your site's pages and list the cookies and third-party services it finds, so your banner can block them until visitors agree.", 'gdpr-cookie-consent' ); ?></p>

					<p class="wplp-wizard-note" data-when="disconnected"<?php echo $is_connected ? ' hidden' : ''; ?>>
						<?php esc_html_e( 'Cookie scanning needs a connected WPLP account.', 'gdpr-cookie-consent' ); ?>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link" data-goto="connect"><?php esc_html_e( 'Connect your account', 'gdpr-cookie-consent' ); ?></button>
					</p>

					<p class="wplp-wizard-scan-error" role="alert" hidden></p>

					<div class="wplp-wizard-actions wplp-wizard-actions-split">
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link" data-goto="banner"><?php esc_html_e( 'I’ll Do It Later', 'gdpr-cookie-consent' ); ?></button>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-scan"<?php disabled( ! $is_connected ); ?>>
							<?php echo $wplp_wizard_icon_search; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
							<?php esc_html_e( 'Start Scan', 'gdpr-cookie-consent' ); ?>
						</button>
					</div>
				</div>

				<?php // Shown instead once the scan has started. ?>
				<div class="wplp-wizard-card wplp-wizard-progress" data-when="scanning"<?php echo $is_scanning ? '' : ' hidden'; ?>>
					<div class="wplp-wizard-progress-head">
						<span class="wplp-wizard-progress-icon" aria-hidden="true"><?php echo $wplp_wizard_icon_search; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						<div>
							<h1 class="wplp-wizard-title" tabindex="-1"><?php esc_html_e( 'Scan in progress', 'gdpr-cookie-consent' ); ?></h1>
							<p class="wplp-wizard-progress-text">
								<?php
								/* translators: %s: the website's domain. */
								echo esc_html( sprintf( __( 'Checking %s for cookies and third-party services.', 'gdpr-cookie-consent' ), $wplp_wizard_domain ) );
								?>
							</p>
						</div>
					</div>
					<p class="wplp-wizard-progress-text"><?php esc_html_e( 'We run this on our servers, so you can continue the setup now. The scan will keep running in the background. We will send the results to your email.', 'gdpr-cookie-consent' ); ?></p>
					<div class="wplp-wizard-actions wplp-wizard-actions-split">
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-continue" data-goto="banner">
							<?php esc_html_e( 'Continue to Set up banner', 'gdpr-cookie-consent' ); ?>
							<?php echo $wplp_wizard_icon_arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
						</button>
					</div>
				</div>

				<?php // Shown instead once the scan has finished. ?>
				<div class="wplp-wizard-card wplp-wizard-progress is-complete" data-when="scanned" hidden>
					<div class="wplp-wizard-progress-head">
						<span class="wplp-wizard-progress-icon" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M3.5 15l7 7L24.5 7.5"/></svg></span>
						<div>
							<h1 class="wplp-wizard-title" tabindex="-1"><?php esc_html_e( 'Scan complete', 'gdpr-cookie-consent' ); ?></h1>
							<p class="wplp-wizard-progress-text"><?php esc_html_e( 'We have sent the results to your email. You can review them there.', 'gdpr-cookie-consent' ); ?></p>
						</div>
					</div>
					<div class="wplp-wizard-actions wplp-wizard-actions-split">
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-continue" data-goto="banner">
							<?php esc_html_e( 'Continue', 'gdpr-cookie-consent' ); ?>
							<?php echo $wplp_wizard_icon_arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
						</button>
					</div>
				</div>
			</section>

			<?php // Step 3: Set up banner. TEMP: placeholder until the real step is built. ?>
			<section class="wplp-wizard-step" data-step="banner"<?php echo 'banner' === $current_step ? '' : ' hidden'; ?>>
				<div class="wplp-wizard-card">
					<h1 class="wplp-wizard-title" tabindex="-1"><?php esc_html_e( 'Set up your banner', 'gdpr-cookie-consent' ); ?></h1>
					<p class="wplp-wizard-lead"><?php esc_html_e( 'You can set up your cookie banner from the plugin settings.', 'gdpr-cookie-consent' ); ?></p>
					<div class="wplp-wizard-actions wplp-wizard-actions-split">
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link" data-goto="scan"><?php esc_html_e( 'Back', 'gdpr-cookie-consent' ); ?></button>
						<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-close"><?php esc_html_e( 'Go to settings', 'gdpr-cookie-consent' ); ?></button>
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
			<h2 class="wplp-wizard-modal-title" id="wplp-wizard-skip-title"><?php esc_html_e( 'Skip setting up a connection?', 'gdpr-cookie-consent' ); ?></h2>
			<p class="wplp-wizard-modal-text" id="wplp-wizard-skip-desc"><?php esc_html_e( 'Without a connection, you will not be able to scan your website for cookies or use premium features. Are you sure you want to skip?', 'gdpr-cookie-consent' ); ?></p>
			<div class="wplp-wizard-modal-actions">
				<?php // The safe choice gets focus when the dialog opens. ?>
				<button type="button" class="wplp-wizard-btn wplp-wizard-btn-link wplp-wizard-btn-auto" data-goto="scan"><?php esc_html_e( 'Yes, skip connection', 'gdpr-cookie-consent' ); ?></button>
				<button type="button" class="wplp-wizard-btn wplp-wizard-btn-primary wplp-wizard-skip-cancel" autofocus><?php esc_html_e( 'No, go back and connect', 'gdpr-cookie-consent' ); ?></button>
            </div>
		</div>
	</dialog>
</dialog>
<?php
if ( $auto_open ) {
	// Open it as soon as it's parsed, so the screen behind never shows first.
	wp_print_inline_script_tag( 'document.getElementById("wplp-onboarding-wizard").showModal();' );
}
