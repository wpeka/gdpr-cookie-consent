/**
 * Onboarding wizard: steps, skip confirmation and saving progress.
 *
 * The wizard and the skip confirmation are native <dialog> elements opened with showModal(). The
 * browser keeps focus inside the top one, makes everything behind it inert, closes it on Esc and
 * puts focus back afterwards. When the wizard opens on page load, an inline script right after its
 * markup opens it, so the screen behind never shows first.
 *
 * Connect runs the existing sign-in: admin-revamp.js binds .gdpr-dashboard-start-auth on load and calls
 * wplpWizard.accountConnected() once the account is saved. The wizard then moves to step 2, and the
 * screen behind, still in its old state, reloads when the wizard closes.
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
	var reloadOnClose = false;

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

	// Focus the title on screen, so screen readers read the new step.
	function focusStep() {
		$wizard.find('.wplp-wizard-title:visible').trigger('focus');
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
		watchScan();
	}

	// However it's closed (Exit Setup, Esc, ...), it stays closed until "Start Wizard".
	wizard.addEventListener('close', function (e) {
		if (e.target === wizard) {
			save({ status: 'dismissed' });
			clearTimeout(scanTimer);
			if (reloadOnClose) {
				// After the save, or the wizard would open again.
				saving.always(function () {
					window.location.reload();
				});
			}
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

	// Shows the parts for one state and hides those for the opposite one.
	function setState(on, off) {
		$wizard.find('[data-when="' + on + '"]').prop('hidden', false);
		$wizard.find('[data-when="' + off + '"]').prop('hidden', true);
	}

	// Called by admin-revamp.js once the account is saved. False if the wizard is closed, so that script
	// reloads the page as usual.
	function accountConnected() {
		if (!wizard.open) {
			return false;
		}
		reloadOnClose = true;
		setState('connected', 'disconnected');
		$scan.prop('disabled', false);
		goTo('scan');
		return true;
	}

	// Start Scan: the same request as "Scan Now" in the Cookie Manager. The scan runs on the WPLP server.
	var $scan = $wizard.find('.wplp-wizard-scan');
	var $scanError = $wizard.find('.wplp-wizard-scan-error');

	function scanStarted() {
		reloadOnClose = true;
		setState('scanning', 'not-scanning');
		focusStep();
		watchScan();
	}

	// While the wizard is open on a running scan, asks the server every 20s whether it has finished.
	var scanTimer;

	function isScanning() {
		return !$wizard.find('[data-when="scanning"]').prop('hidden');
	}

	function watchScan() {
		var failures = 0;
		var previousScanId = null;
		var savingChecks = 0;

		function next(delay) {
			clearTimeout(scanTimer);
			if (wizard.open && isScanning()) {
				scanTimer = setTimeout(check, delay);
			}
		}

		function check() {
			// The Cookie Manager behind also watches the scan and reloads the page when it ends, which would
			// lose the "Scan complete" card. The wizard reloads it on close instead.
			if (window.gen && window.gen.stopScanStatusPolling) {
				window.gen.stopScanStatusPolling();
			}
			reloadOnClose = true;

			$.ajax({
				url: gdpr_localize_data.ajaxurl,
				type: 'POST',
				dataType: 'json',
				data: { action: 'wpl_cookie_check_scan_status', security: wplp_wizard_data.scan_nonce }
			}).done(function (response) {
				var data = response && response.data;
				if (!response || !response.success || !data) {
					retry();
					return;
				}
				failures = 0;
				if (data.in_progress) {
					if (previousScanId === null) {
						previousScanId = data.last_scan_id;
					}
					next(20000);
				} else if (data.last_scan_id === previousScanId && savingChecks < 3) {
					// Another request may still be saving the results. Only wait a little: the scan is over.
					savingChecks++;
					next(5000);
				} else {
					// 1: recorded as not completed.
					scanEnded(data.last_scan_status !== 1);
				}
			}).fail(function (xhr) {
				// 403: the session has expired, so asking again won't help.
				if (xhr.status !== 403) {
					retry();
				}
			});
		}

		function retry() {
			failures++;
			if (failures < 5) {
				next(20000);
			}
		}

		next(5000);
	}

	function scanEnded(completed) {
		if (completed) {
			setState('scanned', 'scanning');
		} else {
			setState('not-scanning', 'scanning');
			$scanError.text(wplp_wizard_data.messages.scan_timeout).prop('hidden', false);
		}
		// Don't move the focus if they're already on the next step.
		if (!$wizard.find('.wplp-wizard-step[data-step="scan"]').prop('hidden')) {
			focusStep();
		}
	}

	function scanFailed(data) {
		var messages = wplp_wizard_data.messages;
		var status = data && data.server_response && data.server_response.status;
		var message = (data && data.message) || messages.scan_failed;
		if (status === 'Pages limit reached') {
			message = messages.pages_limit;
		} else if (status === 'Monthly scan limit reached') {
			message = messages.monthly_limit;
		}
		$scanError.text(message).prop('hidden', false);
	}

	$scan.on('click', function () {
		$scanError.prop('hidden', true);
		$scan.prop('disabled', true).addClass('is-loading');
		$.ajax({
			url: gdpr_localize_data.ajaxurl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'wpl_cookie_start_scanning',
				security: wplp_wizard_data.scan_nonce,
				hash: Math.random().toString(36).replace('0.', '')
			}
		}).done(function (response) {
			if (response && response.success) {
				scanStarted();
			} else {
				scanFailed(response && response.data);
			}
		}).fail(function (xhr) {
			// The server answers 400 when the scan can't start, with the reason in the body.
			scanFailed(xhr.responseJSON && xhr.responseJSON.data);
		}).always(function () {
			$scan.prop('disabled', false).removeClass('is-loading');
		});
	});

	// "Start Wizard" in the navbar.
	$(document).on('click', '.wplp-wizard-start', function () {
		save({ status: 'in_progress' });
		open();
	});

	// Opened on load by the inline script.
	if (wizard.open) {
		focusStep();
		watchScan();
	}

	// For admin-revamp.js and the later steps.
	window.wplpWizard = { open: open, goTo: goTo, accountConnected: accountConnected };
});
