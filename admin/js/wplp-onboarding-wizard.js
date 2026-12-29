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
	var main = wizard.querySelector('.wplp-wizard-main');
	var skipDialog = wizard.querySelector('.wplp-wizard-skip-dialog');
	var messages = wplp_wizard_data.messages;
	var saving = $.when();
	var reloadOnClose = false;
	// Without a connection there's no Scan step and only the Light style (wp_localize_script sends true as "1").
	var isConnected = !!wplp_wizard_data.is_connected;
	var publishing = false;
	var published = false;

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

	function isStepShown(step) {
		return !$wizard.find('.wplp-wizard-step[data-step="' + step + '"]').prop('hidden');
	}

	// The CSS shows which steps are done or skipped; this says it to screen readers.
	function updateStepper() {
		var reached = false;
		$wizard.find('.wplp-wizard-stepper-item').each(function () {
			var $item = $(this);
			var status = '';
			if ($item.is('[aria-current]')) {
				reached = true;
			} else if (!reached) {
				status = $item.is('[data-skipped]') ? messages.step_skipped : messages.step_done;
			}
			$item.find('.wplp-wizard-stepper-status').text(status ? ', ' + status : '');
		});
	}

	// The setup card under the tabs shows the same steps.
	function updateCard() {
		$('.wplp-setup-card-step').each(function () {
			var $item = $(this);
			var $source = $wizard.find('.wplp-wizard-stepper-item[data-step="' + this.getAttribute('data-step') + '"]');
			$item.attr({
				'aria-current': $source.attr('aria-current') || null,
				'data-skipped': $source.is('[data-skipped]') ? '' : null
			});
			$item.find('.wplp-setup-card-status').text($source.find('.wplp-wizard-stepper-status').text());
		});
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
		updateStepper();
		$publishError.prop('hidden', true);
		main.scrollTop = 0;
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

	// However it's closed (Exit Setup, Esc, ...), it stays closed until the setup card's button.
	wizard.addEventListener('close', function (e) {
		if (e.target !== wizard || published) {
			return;
		}
		save({ status: 'dismissed' });
		updateCard();
		clearTimeout(scanTimer);
		if (reloadOnClose) {
			// After the save, or the wizard would open again.
			saving.always(function () {
				window.location.reload();
			});
		}
	});

	// Esc. While Publish saves, the wizard stays open: it finishes, then the dashboard opens. Otherwise the
	// first Esc hides a tooltip that is showing (WCAG 1.4.13) and the next one closes the wizard. This is
	// done on keydown: the dialog's cancel event can't be stopped unless the user has clicked or typed
	// since the page loaded, and a hover alone doesn't count. On the document, as focus may be on <body>
	// (e.g. after a click on blank space in the dialog).
	document.addEventListener('keydown', function (e) {
		if ('Escape' !== e.key || !wizard.open || skipDialog.open) {
			return;
		}
		if (publishing) {
			e.preventDefault();
			return;
		}
		var $tip = $wizard.find('.wplp-wizard-chip-wrap, .wplp-wizard-style:has(.wplp-wizard-tip), .wplp-wizard-stepper-item:has(.wplp-wizard-tip)').not('.is-tip-hidden').filter(function () {
			var focused = this.contains(document.activeElement) && $(document.activeElement).is(':focus-visible');
			return focused || $(this).is(':hover');
		});
		if ($tip.length) {
			e.preventDefault();
			$tip.addClass('is-tip-hidden');
		}
	}, true);
	// Backstop for other close requests while Publish saves.
	wizard.addEventListener('cancel', function (e) {
		if (e.target === wizard && publishing) {
			e.preventDefault();
		}
	});
	$wizard.on('mouseleave focusout', '.wplp-wizard-chip-wrap, .wplp-wizard-style, .wplp-wizard-stepper-item', function () {
		$(this).removeClass('is-tip-hidden');
	});

	// A busy button (is-loading) ignores clicks and Enter, but keeps its focus (disabling it would drop
	// the focus to the page). Capturing at the dialog stops the click before admin-revamp.js's Connect
	// handler sees it too.
	wizard.addEventListener('click', function (e) {
		if ($(e.target).closest('.wplp-wizard-btn.is-loading').length) {
			e.preventDefault();
			e.stopPropagation();
		}
	}, true);

	function setBusy($button, busy) {
		$button.toggleClass('is-loading', busy).attr('aria-disabled', busy ? 'true' : null);
	}

	$wizard.on('click', '.wplp-wizard-exit, .wplp-wizard-close', function () {
		if (!publishing) {
			wizard.close();
		}
	});
	$wizard.on('click', '[data-goto]', function () {
		goTo(this.getAttribute('data-goto'));
	});
	// Step 3's Back: to Scan when connected, else to step 1 (Scan was skipped).
	$wizard.on('click', '.wplp-wizard-banner-back', function () {
		goTo(isConnected ? 'scan' : 'connect');
	});
	$wizard.on('click', '.wplp-wizard-skip', function () {
		skipDialog.showModal();
	});

	// "No", or a click on the dimmed area: pressed and released there, not a drag from the card. A click
	// over the header (its transparent backdrop) is ignored too.
	var pressedOnDim = false;
	function onDim(e) {
		return e.target === skipDialog && e.clientY >= skipDialog.getBoundingClientRect().top;
	}
	skipDialog.addEventListener('pointerdown', function (e) {
		pressedOnDim = onDim(e);
	});
	$(skipDialog).on('click', function (e) {
		if ($(e.target).closest('.wplp-wizard-skip-cancel').length || (pressedOnDim && onDim(e))) {
			skipDialog.close();
		}
		pressedOnDim = false;
	});

	// admin-revamp.js cancels Enter on the whole page; keep it working on the wizard's buttons and on
	// the setup card's button.
	$wizard.add('.wplp-wizard-start').on('keydown', function (e) {
		if (e.key === 'Enter') {
			e.stopPropagation();
		}
	});

	// Shows the parts for one state and hides those for the opposite one.
	function setState(on, off) {
		$wizard.find('[data-when="' + on + '"]').prop('hidden', false);
		$wizard.find('[data-when="' + off + '"]').prop('hidden', true);
	}

	// Step 1. The sign-in shows its spinners and messages on the screen behind the wizard, so the wizard
	// shows its own: a spinner on Connect while its requests run (opening the sign-in window, then saving
	// the account), and an error if the account can't be connected or saved.
	var $connect = $wizard.find('.wplp-wizard-connect');
	var $connectError = $wizard.find('.wplp-wizard-connect-error');

	function connectFailed(message) {
		$connectError.text(message).prop('hidden', false);
	}

	$(document).on('ajaxSend ajaxComplete', function (e, xhr, settings) {
		var match = /(?:^|&)action=gdpr_cookie_consent_app_(start|store)_auth(?:&|$)/.exec(settings.data);
		if (!match) {
			return;
		}
		setBusy($connect, 'ajaxSend' === e.type);
		if ('ajaxSend' === e.type) {
			$connectError.prop('hidden', true);
		} else if ('store' === match[1] && wizard.open && !(xhr.responseJSON && xhr.responseJSON.success)) {
			connectFailed(messages.connect_failed);
		}
	});

	// The sign-in window reports a refusal (e.g. the plan's limit) with success: false.
	window.addEventListener('message', function (e) {
		if (wizard.open && e.isTrusted && typeof gdpr_localize_data !== 'undefined' && e.origin === gdpr_localize_data.gdpr_app_url &&
			e.data && false === e.data.success) {
			connectFailed(messages.connect_refused);
		}
	});

	// Called by admin-revamp.js once the account is saved, with its plan. False if the wizard is closed,
	// so that script reloads the page as usual.
	function accountConnected(plan, email) {
		if (!wizard.open) {
			return false;
		}
		reloadOnClose = true;
		isConnected = true;
		setState('connected', 'disconnected');
		$connectError.prop('hidden', true);
		$wizard.find('.wplp-wizard-stepper-item').removeAttr('data-skipped');
		$scan.prop('disabled', false);
		if (email) {
			$wizard.find('.wplp-wizard-account-email').text(email);
		}
		// They came from step 1, so Scan gets a Back button. Dark and Minimal open up.
		$wizard.find('.wplp-wizard-scan-back').prop('hidden', false);
		$wizard.find('[data-connected-only]').prop('disabled', false).removeAttr('data-connected-only aria-describedby');
		$wizard.find('.wplp-wizard-tip-connect').remove();
		// The same test as the server's (gdpr_is_free_tier), which still checks the choices when they're saved.
		if (plan && plan !== 'free') {
			unlockPro();
		}
		goTo('scan');
		return true;
	}

	// Step 3's Pro choices, for a paid account connected after the page loaded. A Pro law's <option> goes
	// back to its plain name (dropping the crown and "(Pro)").
	function unlockPro() {
		$wizard.find('option[data-pro]').each(function () {
			this.text = this.getAttribute('data-name');
		});
		$wizard.find('[data-pro]').prop('disabled', false).removeAttr('data-pro data-name');
		$wizard.find('.wplp-wizard-pro, .wplp-wizard-tip-pro').remove();
	}

	// Step 2. Start Scan: the same request as "Scan Now" in the Cookie Manager. The scan runs on the WPLP server.
	var $scan = $wizard.find('.wplp-wizard-scan');
	var $scanError = $wizard.find('.wplp-wizard-scan-error');
	var $scanCheckFailed = $wizard.find('.wplp-wizard-scan-check-failed');
	// The latest recorded scan when the page loaded, then after each scan the wizard watched. A finished
	// scan has a newer one.
	var knownScanId = parseInt(wplp_wizard_data.last_scan_id, 10) || 0;
	var $scanFailedReason = $wizard.find('.wplp-wizard-scan-failed-reason');

	// Step 2 shows one card at a time: Start Scan, in progress, complete, or couldn't start.
	function showScanCard(card) {
		$.each(['not-scanning', 'scanning', 'scanned', 'scan-failed'], function (i, name) {
			$wizard.find('[data-when="' + name + '"]').prop('hidden', name !== card);
		});
	}

	function scanStarted() {
		reloadOnClose = true;
		$scanCheckFailed.prop('hidden', true);
		showScanCard('scanning');
		// Not if they've already moved on to step 3.
		if (isStepShown('scan')) {
			focusStep();
		}
		watchScan();
	}

	// While the wizard is open on a running scan, asks the server every 20s whether it has finished.
	// Opening the wizard again starts a new watch; scanWatch tells the older one's replies to stop.
	var scanTimer;
	var scanWatch = 0;

	function isScanning() {
		return !$wizard.find('[data-when="scanning"]').prop('hidden');
	}

	function watchScan() {
		var watch = ++scanWatch;
		var failures = 0;
		var savingChecks = 0;

		function next(delay) {
			if (watch !== scanWatch) {
				return;
			}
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
					next(20000);
				} else if (data.last_scan_id === knownScanId && savingChecks < 3) {
					// Another request may still be saving the results. Only wait a little: the scan is over.
					savingChecks++;
					next(5000);
				} else {
					// Finished only if a new scan was recorded as completed (2). 1 is not completed, 3 stopped,
					// and no new scan means this one was never recorded.
					var recorded = data.last_scan_id !== knownScanId;
					knownScanId = data.last_scan_id;
					scanEnded(recorded && 2 === data.last_scan_status);
				}
			}).fail(function (xhr) {
				// 403: the session has expired, so asking again won't help.
				if (403 === xhr.status) {
					checkFailed(messages.session_expired);
				} else {
					retry();
				}
			});
		}

		function retry() {
			failures++;
			if (failures < 5) {
				next(20000);
			} else {
				checkFailed(messages.scan_check_failed);
			}
		}

		// The wizard stops asking, but the scan goes on: say so instead of spinning forever.
		function checkFailed(message) {
			if (watch === scanWatch) {
				$scanCheckFailed.text(message).prop('hidden', false);
			}
		}

		next(5000);
	}

	function scanEnded(completed) {
		if (completed) {
			showScanCard('scanned');
		} else {
			showScanCard('not-scanning');
			$scanError.text(messages.scan_timeout).prop('hidden', false);
		}
		// Don't move the focus if they're already on the next step.
		if (isStepShown('scan')) {
			focusStep();
		}
	}

	// Start Scan was refused. data is the plugin's reply (start_cookie_scanning()), with the WPLP app's in
	// server_response: a free plan's limit ({status}), or a WP_Error ({code, message}) such as no_plan.
	// httpStatus is the AJAX request's.
	function scanFailed(data, httpStatus) {
		var server = (data && data.server_response) || {};
		// A scan started since the page loaded (scheduled, or from another tab): show and watch it.
		if (data && data.message === messages.already_scanning) {
			scanStarted();
			return;
		}
		var reason = messages.scan_failed;
		if ('Pages limit reached' === server.status) {
			reason = messages.pages_limit;
		} else if ('Monthly scan limit reached' === server.status) {
			reason = messages.monthly_limit;
		} else if ('no_plan' === server.code) {
			reason = messages.no_plan;
		} else if (403 === httpStatus && !data) {
			// check_ajax_referer() answers -1: the page's nonce has expired.
			reason = messages.session_expired;
		}
		$scanError.prop('hidden', true);
		$scanFailedReason.text(reason);
		showScanCard('scan-failed');
		if (isStepShown('scan')) {
			focusStep();
		}
	}

	$scan.on('click', function () {
		if ($(this).hasClass('is-loading')) {
			return;
		}
		$scanError.prop('hidden', true);
		setBusy($scan, true);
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
			scanFailed(xhr.responseJSON && xhr.responseJSON.data, xhr.status);
		}).always(function () {
			setBusy($scan, false);
		});
	});

	// Step 3: Set up banner. The law list only shows for manual selection.
	$wizard.on('change', '[name="wplp_wizard_law_mode"]', function () {
		if (this.value === 'auto') {
			setState('law-auto', 'law-manual');
		} else {
			setState('law-manual', 'law-auto');
		}
	});

	// Publish: the server saves the choices, turns the banner on and marks the wizard completed, then the
	// dashboard opens. It waits for any step save still on its way, so that can't land afterwards.
	var $publish = $wizard.find('.wplp-wizard-publish');
	var $publishError = $wizard.find('.wplp-wizard-publish-error');

	$publish.on('click', function () {
		var data = {
			action: 'wplp_wizard_publish',
			_ajax_nonce: gdpr_localize_data._ajax_nonce,
			law_mode: $wizard.find('[name="wplp_wizard_law_mode"]:checked').val(),
			law: $wizard.find('[name="wplp_wizard_law"]').val(),
			language: $wizard.find('[name="wplp_wizard_language"]').val(),
			style: $wizard.find('[name="wplp_wizard_style"]:checked').val()
		};
		var send = function () {
			return $.post(gdpr_localize_data.ajaxurl, data, null, 'json');
		};

		publishing = true;
		$publishError.prop('hidden', true);
		setBusy($publish, true);
		saving.then(send, send).done(function (response) {
			if (response && response.success && response.data && response.data.redirect) {
				published = true;
				clearTimeout(scanTimer);
				window.location.href = response.data.redirect;
				return;
			}
			publishFailed();
		}).fail(publishFailed);
	});

	function publishFailed(xhr) {
		// 403 (or -1): the session or its nonce has expired, so trying again can't work until a reload.
		var expired = xhr && (403 === xhr.status || '-1' === xhr.responseText);
		publishing = false;
		setBusy($publish, false);
		$publishError.text(expired ? messages.session_expired : messages.publish_failed).prop('hidden', false);
	}

	// "Resume Setup" on the setup card opens the wizard where it was left.
	$(document).on('click', '.wplp-wizard-start', function () {
		save({ status: 'in_progress' });
		open();
	});

	updateStepper();
	updateCard();
	// Opened on load by the inline script.
	if (wizard.open) {
		focusStep();
		watchScan();
	}

	// For admin-revamp.js and the later steps.
	window.wplpWizard = { open: open, goTo: goTo, accountConnected: accountConnected };
});
