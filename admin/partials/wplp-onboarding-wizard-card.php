<?php
/**
 * Setup card under the tabs: shows how far the onboarding wizard got and opens it.
 *
 * Printed by Gdpr_Cookie_Consent_Onboarding_Wizard::render_card(). When the wizard closes without a page
 * reload, its JS updates the steps here.
 *
 * @package Gdpr_Cookie_Consent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Set by Gdpr_Cookie_Consent_Onboarding_Wizard::render_card().
 *
 * @var bool   $is_connected
 * @var string $current_step
 */
?>
<section class="wplp-setup-card" aria-labelledby="wplp-setup-card-title">
	<div class="wplp-setup-card-inner">
		<span class="wplp-setup-card-icon" aria-hidden="true">
			<svg width="32" height="32" viewBox="0 0 32 32" fill="none" focusable="false"><path d="M12.3 3.6A12.9 12.9 0 1 0 28.7 12.9C24.7 14.6 21 12.8 19.6 9.4 16 10.4 12.5 7.6 12.3 3.6Z" stroke="currentColor" stroke-width="3" stroke-linejoin="round"/><g fill="currentColor"><circle cx="9.8" cy="14" r="2.1"/><circle cx="13.9" cy="21.7" r="2.1"/><circle cx="20.7" cy="19.7" r="2.1"/></g></svg>
		</span>

		<div class="wplp-setup-card-body">
			<h2 id="wplp-setup-card-title" class="wplp-setup-card-title"><?php esc_html_e( 'Your WPLP Cookie Consent setup isn’t complete', 'gdpr-cookie-consent' ); ?></h2>
			<p class="wplp-setup-card-text"><?php esc_html_e( 'You left the setup before it was finished. Complete the remaining steps to get WPLP Cookie Consent fully set up on your site.', 'gdpr-cookie-consent' ); ?></p>

			<?php // The same markup rules as the wizard's stepper: aria-current is the current step, data-skipped the steps skipped without a connection. ?>
			<ol class="wplp-setup-card-steps">
				<?php foreach ( self::get_step_labels() as $wplp_wizard_step => $wplp_wizard_label ) : ?>
					<li class="wplp-setup-card-step" data-step="<?php echo esc_attr( $wplp_wizard_step ); ?>"<?php echo $wplp_wizard_step === $current_step ? ' aria-current="step"' : ''; ?><?php echo ( ! $is_connected && 'banner' !== $wplp_wizard_step ) ? ' data-skipped' : ''; ?>>
						<span class="wplp-setup-card-dot">
							<span class="wplp-setup-card-num"><?php echo esc_html( array_search( $wplp_wizard_step, self::STEPS, true ) + 1 ); ?></span>
							<svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="M2.5 6.2l2.2 2.2 4.8-4.8" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
						</span>
						<span class="wplp-setup-card-label"><?php echo esc_html( $wplp_wizard_label ); ?></span>
						<?php // ", completed" / ", skipped", for screen readers: filled in by the JS. ?>
						<span class="screen-reader-text wplp-setup-card-status"></span>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>

		<button type="button" class="wplp-setup-card-btn wplp-wizard-start">
			<?php esc_html_e( 'Resume Setup', 'gdpr-cookie-consent' ); ?>
			<svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M1.5 8h13M10 3.5L14.5 8 10 12.5"/></svg>
		</button>
	</div>
</section>
