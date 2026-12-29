/**
 * Speedex admin panel interaction: client-side tab switching (preserving all edits across tabs),
 * vertical sub-tabs, live score badge updates, and AJAX Save Settings.
 * Human-readable source; zero external dependencies.
 *
 * @package Speedex
 */
(function () {
	'use strict';

	function activateTab(tabKey) {
		var buttons = document.querySelectorAll('.speedex-tab-btn[data-tab]');
		var panels = document.querySelectorAll('.speedex-panel[data-tab]');

		for (var i = 0; i < buttons.length; i++) {
			var active = buttons[i].getAttribute('data-tab') === tabKey;
			buttons[i].classList.toggle('is-active', active);
			buttons[i].setAttribute('aria-selected', active ? 'true' : 'false');
		}

		for (var j = 0; j < panels.length; j++) {
			var show = panels[j].getAttribute('data-tab') === tabKey;
			panels[j].classList.toggle('is-active', show);
			panels[j].hidden = !show;
		}

		if (window.history && window.history.replaceState) {
			window.history.replaceState(null, '', '#tab=' + encodeURIComponent(tabKey));
		}
	}

	function activateSubtab(container, subKey) {
		var buttons = container.querySelectorAll('.speedex-subtab-btn[data-subtab]');
		var panels = container.querySelectorAll('.speedex-subpanel[data-subtab]');

		for (var i = 0; i < buttons.length; i++) {
			var active = buttons[i].getAttribute('data-subtab') === subKey;
			buttons[i].classList.toggle('is-active', active);
			buttons[i].setAttribute('aria-selected', active ? 'true' : 'false');
		}

		for (var j = 0; j < panels.length; j++) {
			var show = panels[j].getAttribute('data-subtab') === subKey;
			panels[j].classList.toggle('is-active', show);
			panels[j].hidden = !show;
		}
	}

	function bindBackupConfirmToggles() {
		var checks = document.querySelectorAll('.speedex-backup-confirm-check');
		for (var i = 0; i < checks.length; i++) {
			checks[i].addEventListener('change', function () {
				var targetId = this.getAttribute('data-controls-btn');
				var btn = targetId ? document.getElementById(targetId) : null;
				if (btn) {
					btn.disabled = !this.checked;
				}
			});
		}
	}

	function updateScoreBadge(score, statusText) {
		var badge = document.getElementById('speedex-score-badge');
		var status = document.getElementById('speedex-status-pill');

		if (badge) {
			var scoreValue = badge.querySelector('[data-score-value]');
			if (scoreValue) {
				scoreValue.textContent = String(score) + '/100';
			}
			badge.classList.remove('is-medium', 'is-low');
			if (score < 40) {
				badge.classList.add('is-low');
			} else if (score < 75) {
				badge.classList.add('is-medium');
			}
		}

		if (status && statusText) {
			status.textContent = statusText;
		}
	}

	function initAjaxSave(form) {
		if (!form || !window.speedexAdmin || !window.speedexAdmin.ajaxUrl) {
			return;
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();

			var saveBtn = document.getElementById('speedex-save-btn');
			var statusEl = document.getElementById('speedex-save-status');
			var formData = new window.FormData(form);

			formData.append('action', 'speedex_save_settings');
			formData.append('nonce', window.speedexAdmin.nonce || '');

			if (saveBtn) {
				saveBtn.disabled = true;
			}
			if (statusEl) {
				statusEl.classList.remove('is-error');
				statusEl.textContent = window.speedexAdmin.savingText || '';
			}

			window.fetch(window.speedexAdmin.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData
			})
				.then(function (resp) {
					return resp.json();
				})
				.then(function (payload) {
					if (payload && payload.success) {
						if (statusEl) {
							statusEl.textContent = (payload.data && payload.data.message) ? payload.data.message : (window.speedexAdmin.savedText || '');
						}
						if (payload.data && typeof payload.data.score === 'number') {
							updateScoreBadge(payload.data.score, payload.data.statusLabel || '');
						}
					} else if (statusEl) {
						statusEl.classList.add('is-error');
						statusEl.textContent = (payload && payload.data && payload.data.message) ? payload.data.message : (window.speedexAdmin.errorText || '');
					}
				})
				.catch(function () {
					if (statusEl) {
						statusEl.classList.add('is-error');
						statusEl.textContent = window.speedexAdmin.errorText || '';
					}
				})
				.finally(function () {
					if (saveBtn) {
						saveBtn.disabled = false;
					}
				});
		});
	}

	function init() {
		var tabButtons = document.querySelectorAll('.speedex-tab-btn[data-tab]');
		for (var i = 0; i < tabButtons.length; i++) {
			tabButtons[i].addEventListener('click', function () {
				activateTab(this.getAttribute('data-tab'));
			});
		}

		var subLayouts = document.querySelectorAll('.speedex-subtabs-layout');
		for (var s = 0; s < subLayouts.length; s++) {
			(function (layout) {
				var subBtns = layout.querySelectorAll('.speedex-subtab-btn[data-subtab]');
				for (var b = 0; b < subBtns.length; b++) {
					subBtns[b].addEventListener('click', function () {
						activateSubtab(layout, this.getAttribute('data-subtab'));
					});
				}
			})(subLayouts[s]);
		}

		var hashMatch = window.location.hash.match(/^#tab=([a-z0-9\-]+)$/i);
		if (hashMatch) {
			activateTab(hashMatch[1]);
		}

		bindBackupConfirmToggles();
		initAjaxSave(document.getElementById('speedex-settings-form'));
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
