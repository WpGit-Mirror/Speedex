/**
 * Speedex admin panel interaction: client-side tab switching (preserving all edits across tabs),
 * vertical sub-tabs, live dashboard feature pills, circular gauge ring, site check, and AJAX save.
 * Human-readable source; zero external dependencies.
 *
 * @package Speedex
 */
(function () {
	'use strict';

	var RING_CIRCUMFERENCE = 2 * Math.PI * 54;

	function updateUrlHash(tabKey, subtabKey) {
		if (!window.history || !window.history.replaceState || !tabKey) {
			return;
		}
		var hash = '#tab=' + encodeURIComponent(tabKey);
		if (subtabKey) {
			hash += '&subtab=' + encodeURIComponent(subtabKey);
		}
		window.history.replaceState(null, '', hash);
	}

	function highlightTargetField(fieldKey) {
		if (!fieldKey) {
			return;
		}
		var el = document.getElementById('speedex-field-' + fieldKey);
		if (!el) {
			return;
		}
		var row = el.closest('.speedex-field') || el;
		row.classList.remove('speedex-field-highlight');
		window.requestAnimationFrame(function () {
			row.scrollIntoView({ behavior: 'smooth', block: 'center' });
			row.classList.add('speedex-field-highlight');
			window.setTimeout(function () {
				row.classList.remove('speedex-field-highlight');
			}, 2200);
		});
	}

	function activateTab(tabKey, subtabKey, fieldKey) {
		var buttons = document.querySelectorAll('.speedex-tab-btn[data-tab]');
		var panels = document.querySelectorAll('.speedex-panel[data-tab]');
		var activePanel = null;

		for (var i = 0; i < buttons.length; i++) {
			var active = buttons[i].getAttribute('data-tab') === tabKey;
			buttons[i].classList.toggle('is-active', active);
			buttons[i].setAttribute('aria-selected', active ? 'true' : 'false');
		}

		for (var j = 0; j < panels.length; j++) {
			var show = panels[j].getAttribute('data-tab') === tabKey;
			panels[j].classList.toggle('is-active', show);
			panels[j].hidden = !show;
			if (show) {
				activePanel = panels[j];
			}
		}

		var resolvedSubtab = subtabKey || '';
		if (activePanel) {
			var subLayout = activePanel.querySelector('.speedex-subtabs-layout');
			if (subLayout) {
				if (resolvedSubtab) {
					activateSubtab(subLayout, resolvedSubtab, false);
				} else {
					var currentSubBtn = subLayout.querySelector('.speedex-subtab-btn.is-active[data-subtab]');
					if (currentSubBtn) {
						resolvedSubtab = currentSubBtn.getAttribute('data-subtab') || '';
					}
				}
			}
		}

		updateUrlHash(tabKey, resolvedSubtab);

		if (fieldKey) {
			highlightTargetField(fieldKey);
		}
	}

	function activateSubtab(container, subKey, syncHash) {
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

		if (syncHash !== false) {
			var parentPanel = container.closest('.speedex-panel[data-tab]');
			var tabKey = parentPanel ? parentPanel.getAttribute('data-tab') : '';
			updateUrlHash(tabKey, subKey);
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

	function updateRingAndPills(score, activeCount, totalCount, statusText) {
		var ring = document.getElementById('speedex-ring-fg');
		var countEl = document.getElementById('speedex-ring-count');
		var statusBox = document.getElementById('speedex-sidebar-status');
		var statusLabel = document.getElementById('speedex-status-label');

		if (ring) {
			var clamped = Math.max(0, Math.min(100, Number(score) || 0));
			var offset = RING_CIRCUMFERENCE * (1 - clamped / 100);
			ring.setAttribute('stroke-dasharray', String(RING_CIRCUMFERENCE.toFixed(2)));
			ring.setAttribute('stroke-dashoffset', String(offset.toFixed(2)));
			ring.classList.remove('is-medium', 'is-low');
			if (clamped < 40) {
				ring.classList.add('is-low');
			} else if (clamped < 75) {
				ring.classList.add('is-medium');
			}
		}

		if (countEl && typeof activeCount === 'number' && typeof totalCount === 'number') {
			countEl.textContent = String(activeCount) + ' / ' + String(totalCount);
		}

		if (statusBox) {
			statusBox.classList.remove('is-medium', 'is-low');
			if (score < 40) {
				statusBox.classList.add('is-low');
			} else if (score < 75) {
				statusBox.classList.add('is-medium');
			}
		}

		if (statusLabel && statusText) {
			statusLabel.textContent = statusText;
		}
	}

	function syncFeaturePills() {
		var pills = document.querySelectorAll('.speedex-feature-pill[data-setting]');
		var onLabel = (window.speedexAdmin && window.speedexAdmin.activeText) ? window.speedexAdmin.activeText : 'Active';
		var offLabel = (window.speedexAdmin && window.speedexAdmin.offText) ? window.speedexAdmin.offText : 'Off';
		var activeCount = 0;

		for (var i = 0; i < pills.length; i++) {
			var key = pills[i].getAttribute('data-setting');
			var input = document.getElementById('speedex-field-' + key);
			var isOn = !!(input && input.checked);
			if (key === 'serve_webp_avif' && !isOn) {
				var autoConvert = document.getElementById('speedex-field-image_convert_auto');
				isOn = !!(autoConvert && autoConvert.checked);
			}
			pills[i].classList.toggle('is-on', isOn);
			var state = pills[i].querySelector('.speedex-feature-state');
			if (state) {
				state.textContent = isOn ? onLabel : offLabel;
			}
			if (isOn) {
				activeCount++;
			}
		}

		return { active: activeCount, total: pills.length };
	}

	function bindFeaturePillsAndSwitches() {
		var pills = document.querySelectorAll('.speedex-feature-pill[data-target-tab]');
		for (var i = 0; i < pills.length; i++) {
			pills[i].addEventListener('click', function () {
				var targetTab = this.getAttribute('data-target-tab');
				var targetSubtab = this.getAttribute('data-target-subtab') || '';
				var targetField = this.getAttribute('data-target-field') || '';
				if (targetTab) {
					activateTab(targetTab, targetSubtab, targetField);
				}
			});
		}

		var checkboxes = document.querySelectorAll('.speedex-switch input[type="checkbox"]');
		for (var j = 0; j < checkboxes.length; j++) {
			checkboxes[j].addEventListener('change', function () {
				var stats = syncFeaturePills();
				var pct = stats.total > 0 ? Math.round((stats.active / stats.total) * 100) : 0;
				updateRingAndPills(pct, stats.active, stats.total, '');
			});
		}
	}

	function initSiteCheck() {
		var btn = document.getElementById('speedex-check-site-btn');
		var resultBox = document.getElementById('speedex-check-result');
		if (!btn || !resultBox || !window.speedexAdmin || !window.speedexAdmin.ajaxUrl) {
			return;
		}

		btn.addEventListener('click', function () {
			var advancedEl = document.getElementById('speedex-check-advanced');
			var formData = new window.FormData();
			formData.append('action', 'speedex_site_check');
			formData.append('nonce', window.speedexAdmin.nonce || '');
			formData.append('advanced', (advancedEl && advancedEl.checked) ? '1' : '0');

			btn.disabled = true;
			resultBox.hidden = false;
			resultBox.textContent = window.speedexAdmin.checkingText || '...';

			window.fetch(window.speedexAdmin.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData
			})
				.then(function (resp) {
					return resp.json();
				})
				.then(function (payload) {
					if (payload && payload.success && payload.data) {
						resultBox.textContent = '';
						if (Array.isArray(payload.data.findings) && payload.data.findings.length > 0) {
							var ul = document.createElement('ul');
							ul.style.margin = '0 0 12px';
							ul.style.paddingInlineStart = '18px';
							for (var i = 0; i < payload.data.findings.length; i++) {
								var li = document.createElement('li');
								li.textContent = String(payload.data.findings[i]);
								ul.appendChild(li);
							}
							resultBox.appendChild(ul);
						} else if (payload.data.summary) {
							var p = document.createElement('p');
							p.textContent = String(payload.data.summary);
							resultBox.appendChild(p);
						}
						if (payload.data.applyUrl && payload.data.applyLabel) {
							var link = document.createElement('a');
							link.className = 'speedex-btn speedex-btn-primary';
							link.href = String(payload.data.applyUrl);
							link.textContent = String(payload.data.applyLabel);
							resultBox.appendChild(link);
						}
					} else {
						resultBox.textContent = window.speedexAdmin.errorText || '';
					}
				})
				.catch(function () {
					resultBox.textContent = window.speedexAdmin.errorText || '';
				})
				.finally(function () {
					btn.disabled = false;
				});
		});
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
						var stats = syncFeaturePills();
						var activePct = stats.total > 0 ? Math.round((stats.active / stats.total) * 100) : 0;
						if (payload.data) {
							updateRingAndPills(
								activePct,
								stats.active,
								stats.total,
								payload.data.statusLabel || ''
							);
						}
						window.setTimeout(function () {
							window.location.reload();
						}, 350);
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

	function syncConditionalFields() {
		var dependents = document.querySelectorAll('[data-show-when]');
		for (var i = 0; i < dependents.length; i++) {
			var parentKey = dependents[i].getAttribute('data-show-when');
			var parentInput = document.getElementById('speedex-field-' + parentKey);
			var shouldShow = !!(parentInput && (parentInput.type === 'checkbox' ? parentInput.checked : Boolean(parentInput.value)));
			dependents[i].hidden = !shouldShow;
		}
	}

	function bindCopyJson() {
		var copyBtn = document.getElementById('speedex-copy-json-btn');
		var area = document.getElementById('speedex-export-json');
		if (!copyBtn || !area) {
			return;
		}
		var defaultText = copyBtn.textContent;
		var copiedText = (window.speedexAdmin && window.speedexAdmin.copiedText) ? window.speedexAdmin.copiedText : 'Copied!';
		copyBtn.addEventListener('click', function () {
			area.focus();
			area.select();
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(area.value).catch(function () {});
			}
			copyBtn.textContent = copiedText;
			window.setTimeout(function () {
				copyBtn.textContent = defaultText;
			}, 2000);
		});
	}

	function syncPageCacheBullet() {
		var input = document.getElementById('speedex-field-page_cache');
		var dot = document.getElementById('speedex-dot-page-cache');
		var label = document.getElementById('speedex-label-page-cache');
		if (!input || !dot || !label) {
			return;
		}
		var active = !!input.checked;
		dot.classList.toggle('is-off', !active);
		var onText = label.getAttribute('data-on-text');
		var offText = label.getAttribute('data-off-text');
		if (onText && offText) {
			label.textContent = active ? onText : offText;
		}
	}

	function bindPurgeByPlaceholder() {
		var group = document.querySelector('.speedex-segmented[data-target-input="speedex-purge-by-type"]');
		var area = document.getElementById('speedex-purge-items');
		if (!group || !area) {
			return;
		}
		var placeholders = {
			url: 'https://example.com/sample-page/',
			tag: 'news-tag',
			id: '123',
			category: 'uncategorized'
		};
		var btns = group.querySelectorAll('.speedex-seg-btn[data-value]');
		for (var i = 0; i < btns.length; i++) {
			btns[i].addEventListener('click', function () {
				var val = this.getAttribute('data-value');
				if (placeholders[val]) {
					area.setAttribute('placeholder', placeholders[val]);
				}
			});
		}
	}

	function bindSegmentedControls() {
		var groups = document.querySelectorAll('.speedex-segmented[data-target-input]');
		for (var i = 0; i < groups.length; i++) {
			(function (group) {
				var inputId = group.getAttribute('data-target-input');
				var hiddenInput = inputId ? document.getElementById(inputId) : null;
				var btns = group.querySelectorAll('.speedex-seg-btn[data-value]');
				for (var b = 0; b < btns.length; b++) {
					btns[b].addEventListener('click', function () {
						var val = this.getAttribute('data-value');
						if (hiddenInput) {
							hiddenInput.value = val;
						}
						for (var k = 0; k < btns.length; k++) {
							var active = btns[k] === this;
							btns[k].classList.toggle('is-active', active);
							btns[k].setAttribute('aria-pressed', active ? 'true' : 'false');
						}
					});
				}
			})(groups[i]);
		}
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

		var hashRaw = window.location.hash ? window.location.hash.replace(/^#/, '') : '';
		if (hashRaw) {
			var params = new window.URLSearchParams(hashRaw);
			var initTab = params.get('tab') || '';
			var initSubtab = params.get('subtab') || '';
			var initField = params.get('field') || '';
			if (initTab && /^[a-z0-9\-]+$/i.test(initTab)) {
				activateTab(initTab, initSubtab, initField);
			}
		}

		bindBackupConfirmToggles();
		bindSegmentedControls();
		bindFeaturePillsAndSwitches();
		bindCopyJson();
		bindPurgeByPlaceholder();
		syncConditionalFields();
		syncPageCacheBullet();

		var toggles = document.querySelectorAll('.speedex-switch input[type="checkbox"]');
		for (var t = 0; t < toggles.length; t++) {
			toggles[t].addEventListener('change', function () {
				syncConditionalFields();
				syncPageCacheBullet();
			});
		}

		initSiteCheck();
		initAjaxSave(document.getElementById('speedex-settings-form'));
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
