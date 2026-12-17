/**
 * Onboarding wizard: steps, skip confirmation and saving progress.
 *
 * The wizard and the skip confirmation are native <dialog> elements opened with showModal(). The
 * browser keeps focus inside the top one, makes everything behind it inert, closes it on Esc and
 * puts focus back afterwards. When the wizard opens on page load, an inline script right after its
 * markup opens it, so the screen behind never shows first.
 *
 * Connect runs the existing sign-in: admin-revamp.js binds .gdpr-dashboard-start-auth on load and
 * reloads the page once the account is saved. The wizard then reopens connected, on step 2.
 *
 * Saves use the gdpr_localize_data global (ajaxurl, _ajax_nonce) from admin-revamp.js.
 */
jQuery(function ($) {
	'use strict';

	var wizard = document.getElementById('wplp-onboarding-wizard');
	if (!wizard) {
		return;
	}
	var $wizard = $(wizard);
	var skipDialog = wizard.querySelector('.wplp-wizard-skip-dialog');
	var saving = $.when();

	// Saves progress. One request at a time, so they reach the server in the order they were made.
	function save(data) {
		if (typeof gdpr_localize_data === 'undefined') {
			return;
		}
		data = $.extend({ action: 'wplp_wizard_save', _ajax_nonce: gdpr_localize_data._ajax_nonce }, data);
		var send = function () {
			return $.post(gdpr_localize_data.ajaxurl, data);
		};
		saving = saving.then(send, send);
	}

	// Focus the step's title, so screen readers read the new step.
	function focusStep() {
		$wizard.find('.wplp-wizard-step:not([hidden]) .wplp-wizard-title').trigger('focus');
	}

	function goTo(step) {
		var $step = $wizard.find('.wplp-wizard-step[data-step="' + step + '"]');
		if (!$step.length) {
			return;
		}
		if (skipDialog.open) {
			skipDialog.close();
		}
		$wizard.find('.wplp-wizard-step').not($step).prop('hidden', true);
		$step.prop('hidden', false);
		$wizard.find('.wplp-wizard-stepper-item').removeAttr('aria-current')
			.filter('[data-step="' + step + '"]').attr('aria-current', 'step');
		wizard.scrollTop = 0;
		focusStep();
		save({ current_step: step });
	}

	function open() {
		if (!wizard.open) {
			wizard.showModal();
		}
		focusStep();
	}

	// However it's closed (Exit Setup, Esc, ...), it stays closed until "Start Wizard".
	wizard.addEventListener('close', function (e) {
		if (e.target === wizard) {
			save({ status: 'dismissed' });
		}
	});

	$wizard.on('click', '.wplp-wizard-exit, .wplp-wizard-close', function () {
		wizard.close();
	});
	$wizard.on('click', '[data-goto]', function () {
		goTo(this.getAttribute('data-goto'));
	});
	$wizard.on('click', '.wplp-wizard-skip', function () {
		skipDialog.showModal();
	});
	// "No", or a click on the dimmed area around the card.
	$(skipDialog).on('click', function (e) {
		if (e.target === skipDialog || $(e.target).closest('.wplp-wizard-skip-cancel').length) {
			skipDialog.close();
		}
	});

	// admin-revamp.js cancels Enter on the whole page; keep it working on the wizard's buttons.
	$wizard.on('keydown', function (e) {
		if (e.key === 'Enter') {
			e.stopPropagation();
		}
	});

	// The sign-in shows its spinners on the screen behind the wizard, so show one on Connect while
	// its requests run (opening the sign-in window, then saving the account).
	var $connect = $wizard.find('.wplp-wizard-connect');
	$(document).on('ajaxSend ajaxComplete', function (e, xhr, settings) {
		if (/(^|&)action=gdpr_cookie_consent_app_(start|store)_auth(&|$)/.test(settings.data)) {
			$connect.toggleClass('is-loading', e.type === 'ajaxSend');
		}
	});

	// "Start Wizard" in the navbar.
	$(document).on('click', '.wplp-wizard-start', function () {
		save({ status: 'in_progress' });
		open();
	});

	// Opened on load by the inline script.
	if (wizard.open) {
		focusStep();
	}

	// For the later steps.
	window.wplpWizard = { open: open, goTo: goTo };
});
