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
				var selector = this.getAttribute('data-controls-selector');
				if (selector) {
					var list = document.querySelectorAll(selector);
					for (var k = 0; k < list.length; k++) {
						list[k].disabled = !this.checked;
					}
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

		var labelSpan = btn.querySelector('span');
		var idleText = btn.getAttribute('data-idle-text') || (labelSpan ? labelSpan.textContent : '');
		var loadingText = btn.getAttribute('data-loading-text') || window.speedexAdmin.checkingText || '...';
		var doneText = btn.getAttribute('data-done-text') || idleText;

		function setBtnText(text) {
			if (labelSpan) {
				labelSpan.textContent = text;
			}
		}

		function makeCheckSection(title, items, variant) {
			var box = document.createElement('div');
			box.className = 'speedex-check-section is-' + variant;

			var heading = document.createElement('h3');
			heading.className = 'speedex-check-section-title';
			heading.textContent = title + ' (' + items.length + ')';
			box.appendChild(heading);

			var list = document.createElement('ul');
			list.className = 'speedex-check-list';
			for (var i = 0; i < items.length; i++) {
				var item = items[i];
				var li = document.createElement('li');
				li.className = 'speedex-check-item';

				var row = document.createElement('div');
				row.className = 'speedex-check-item-row';

				var name = document.createElement('span');
				name.className = 'speedex-check-item-label';
				name.textContent = typeof item === 'string' ? item : String(item.label || item.key || '');
				row.appendChild(name);

				if (item && typeof item === 'object' && item.value) {
					var badge = document.createElement('span');
					badge.className = 'speedex-check-badge';
					badge.textContent = String(item.value);
					row.appendChild(badge);
				}

				li.appendChild(row);

				if (item && typeof item === 'object' && item.reason) {
					var reason = document.createElement('div');
					reason.className = 'speedex-check-item-reason';
					reason.textContent = String(item.reason);
					li.appendChild(reason);
				}

				list.appendChild(li);
			}
			box.appendChild(list);
			return box;
		}

		btn.addEventListener('click', function () {
			var advancedEl = document.getElementById('speedex-check-advanced');
			var formData = new window.FormData();
			formData.append('action', 'speedex_site_check');
			formData.append('nonce', window.speedexAdmin.nonce || '');
			formData.append('advanced', (advancedEl && advancedEl.checked) ? '1' : '0');

			var isAdv = !!(advancedEl && advancedEl.checked);
			var waitMsg = (isAdv && window.speedexAdmin.checkingAdvancedText)
				? window.speedexAdmin.checkingAdvancedText
				: (window.speedexAdmin.checkingText || loadingText);

			btn.disabled = true;
			btn.classList.add('is-loading');
			setBtnText(loadingText);
			resultBox.hidden = false;
			resultBox.textContent = waitMsg;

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
						var data = payload.data;
						var labels = data.labels || {};
						var stats = data.stats || {};
						var activeItems = Array.isArray(data.activeItems) ? data.activeItems : [];
						var missingItems = Array.isArray(data.recommendedItems) ? data.recommendedItems : [];
						var findings = Array.isArray(data.findings) ? data.findings : [];

						resultBox.textContent = '';

						// Summary stats strip
						var statsGrid = document.createElement('div');
						statsGrid.className = 'speedex-check-stats';
						var statDefs = [
							{ label: labels.checked || 'Checked', value: stats.total != null ? stats.total : (activeItems.length + missingItems.length), cls: '' },
							{ label: labels.active || 'Active', value: stats.active != null ? stats.active : activeItems.length, cls: 'is-active' },
							{ label: labels.missing || 'Needs Enabling', value: stats.missing != null ? stats.missing : missingItems.length, cls: missingItems.length > 0 ? 'is-missing' : 'is-active' }
						];
						for (var s = 0; s < statDefs.length; s++) {
							var tile = document.createElement('div');
							tile.className = 'speedex-check-stat-tile ' + statDefs[s].cls;
							var sv = document.createElement('span');
							sv.className = 'speedex-check-stat-val';
							sv.textContent = String(statDefs[s].value);
							var sl = document.createElement('span');
							sl.className = 'speedex-check-stat-lbl';
							sl.textContent = String(statDefs[s].label);
							tile.appendChild(sv);
							tile.appendChild(sl);
							statsGrid.appendChild(tile);
						}
						resultBox.appendChild(statsGrid);

						if (missingItems.length > 0) {
							resultBox.appendChild(makeCheckSection(labels.missingHeading || 'Recommended to Enable', missingItems, 'missing'));
						} else if (labels.allGood) {
							var ok = document.createElement('div');
							ok.className = 'speedex-check-all-good';
							ok.textContent = String(labels.allGood);
							resultBox.appendChild(ok);
						}

						if (activeItems.length > 0) {
							resultBox.appendChild(makeCheckSection(labels.activeHeading || 'Active Features', activeItems, 'active'));
						}

						if (findings.length > 0) {
							resultBox.appendChild(makeCheckSection(labels.findingsHeading || 'Environment & Scan Details', findings, 'info'));
						}

						if (missingItems.length > 0 && data.applyUrl && data.applyLabel) {
							var actions = document.createElement('div');
							actions.className = 'speedex-check-actions';
							var link = document.createElement('a');
							link.className = 'speedex-btn speedex-btn-primary';
							link.href = String(data.applyUrl);
							link.textContent = String(data.applyLabel);
							actions.appendChild(link);
							resultBox.appendChild(actions);
						}
						setBtnText(doneText);
					} else {
						resultBox.textContent = window.speedexAdmin.errorText || '';
						setBtnText(idleText);
					}
				})
				.catch(function () {
					resultBox.textContent = window.speedexAdmin.errorText || '';
					setBtnText(idleText);
				})
				.finally(function () {
					btn.disabled = false;
					btn.classList.remove('is-loading');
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
							if (payload.data.cacheStats) {
								updateCacheStatsUI(payload.data.cacheStats);
							}
						}
						showSpeedexToast((payload.data && payload.data.message) ? payload.data.message : (window.speedexAdmin.savedText || ''), false);
					} else {
						var errMsg = (payload && payload.data && payload.data.message) ? payload.data.message : (window.speedexAdmin.errorText || '');
						if (statusEl) {
							statusEl.classList.add('is-error');
							statusEl.textContent = errMsg;
						}
						showSpeedexToast(errMsg, true);
					}
				})
				.catch(function () {
					var netErr = window.speedexAdmin.errorText || '';
					if (statusEl) {
						statusEl.classList.add('is-error');
						statusEl.textContent = netErr;
					}
					showSpeedexToast(netErr, true);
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
			url: 'https://example.com/sample-page/\nhttps://example.com/sample-page/*',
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

	function updateCacheStatsUI(stats) {
		if (!stats) {
			return;
		}
		var map = {
			'speedex-stat-files': stats.files,
			'speedex-stat-size': stats.size,
			'speedex-stat-modified': stats.last_modified,
			'speedex-stat-last-preload': stats.last_preload,
			'speedex-stat-queue': stats.queue_count,
			'speedex-stat-needs-convert': stats.needs_convert,
			'speedex-stat-modern-format': stats.modern_format,
			'speedex-stat-myisam': stats.myisam_count,
			'speedex-stat-orphans': stats.orphan_count,
			'speedex-media-stat-needs': stats.needs_convert,
			'speedex-media-stat-modern': stats.modern_format,
			'speedex-innodb-stat-count': stats.myisam_count,
			'speedex-orphan-stat-count': stats.orphan_count,
			'speedex-purge-stat-all': stats.files,
			'speedex-purge-stat-pages': stats.files
		};
		Object.keys(map).forEach(function (id) {
			var el = document.getElementById(id);
			if (el && typeof map[id] !== 'undefined') {
				el.textContent = String(map[id]);
			}
		});
	}

	function sendSpeedexAjax(ajaxAction, extraData, triggerEl, onSuccess, startMessage) {
		if (!window.speedexAdmin || !window.speedexAdmin.ajaxUrl) {
			return;
		}
		if (triggerEl) {
			if (triggerEl.classList.contains('is-loading')) {
				return;
			}
			triggerEl.classList.add('is-loading');
			triggerEl.setAttribute('aria-busy', 'true');
		}

		if (startMessage) {
			showSpeedexToast(startMessage, false);
		}

		var formData = extraData instanceof window.FormData ? extraData : new window.FormData();
		formData.set('action', ajaxAction);
		formData.set('nonce', window.speedexAdmin.nonce || '');

		var fallbackErr = window.speedexAdmin.actionErrorText || window.speedexAdmin.errorText || '';

		window.fetch(window.speedexAdmin.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		})
			.then(function (resp) {
				return resp.text().then(function (text) {
					var payload = null;
					try {
						payload = JSON.parse(text);
					} catch (e) {
						payload = null;
					}
					return { ok: resp.ok, status: resp.status, payload: payload };
				});
			})
			.then(function (result) {
				var payload = result.payload;
				if (result.ok && payload && payload.success && payload.data) {
					if (payload.data.cacheStats) {
						updateCacheStatsUI(payload.data.cacheStats);
					}
					if (typeof onSuccess === 'function') {
						try {
							onSuccess(payload.data);
						} catch (e) {}
					}
					showSpeedexToast(payload.data.message || window.speedexAdmin.savedText || '', false);
				} else {
					if (payload && payload.data && payload.data.cacheStats) {
						updateCacheStatsUI(payload.data.cacheStats);
					}
					var msg = (payload && payload.data && payload.data.message)
						? payload.data.message
						: (fallbackErr + (result.status && !result.ok ? ' (HTTP ' + result.status + ')' : ''));
					showSpeedexToast(msg, true);
				}
			})
			.catch(function () {
				showSpeedexToast(fallbackErr, true);
			})
			.finally(function () {
				if (triggerEl) {
					triggerEl.classList.remove('is-loading');
					triggerEl.removeAttribute('aria-busy');
				}
			});
	}

	function bindAjaxActionButton(btnId, ajaxAction, extraDataFn, startMessage) {
		var btn = document.getElementById(btnId);
		if (!btn || !window.speedexAdmin || !window.speedexAdmin.ajaxUrl) {
			return;
		}
		btn.addEventListener('click', function (event) {
			event.preventDefault();
			var data = typeof extraDataFn === 'function' ? extraDataFn() : new window.FormData();
			sendSpeedexAjax(ajaxAction, data, btn, null, startMessage);
		});
	}

	function updateDbCleanPills(dbCounts) {
		if (!dbCounts) {
			return;
		}
		var cleanKeys = ['revisions', 'auto_drafts', 'trashed_posts', 'orphan_postmeta', 'spam_comments', 'trashed_comments', 'trackbacks', 'expired_transients', 'all_transients'];
		var total = 0;
		for (var c = 0; c < cleanKeys.length; c++) {
			total += parseInt(dbCounts[cleanKeys[c]], 10) || 0;
		}
		var links = document.querySelectorAll('a.speedex-cleanup-card[href*="action=speedex_db_clean"]');
		for (var i = 0; i < links.length; i++) {
			var pill = links[i].querySelector('.speedex-count-pill');
			if (!pill) {
				continue;
			}
			try {
				var url = new window.URL(links[i].href, window.location.origin);
				var task = url.searchParams.get('task') || 'all';
				var val = task === 'all' ? total : (parseInt(dbCounts[task], 10) || 0);
				pill.textContent = String(val);
				pill.classList.toggle('has-items', val > 0);
			} catch (e) {}
		}
	}

	function removeTableRows(formId, removedNames) {
		if (!removedNames || !removedNames.length) {
			return;
		}
		var nameSet = {};
		for (var r = 0; r < removedNames.length; r++) {
			nameSet[removedNames[r]] = true;
		}
		var btns = document.querySelectorAll('button[form="' + formId + '"]');
		for (var i = 0; i < btns.length; i++) {
			var val = btns[i].value || '';
			if (nameSet[val]) {
				var row = btns[i].closest('tr');
				if (row && row.parentNode) {
					row.parentNode.removeChild(row);
				}
			}
		}
	}

	function bindAjaxActionLinks() {
		document.addEventListener('click', function (event) {
			var link = event.target && event.target.closest ? event.target.closest('a[href*="admin-post.php?action=speedex_"]') : null;
			if (!link || !window.speedexAdmin || !window.speedexAdmin.ajaxUrl) {
				return;
			}
			var href = link.getAttribute('href') || '';
			var url;
			try {
				url = new window.URL(href, window.location.origin);
			} catch (e) {
				return;
			}
			var action = url.searchParams.get('action') || '';
			if (action === 'speedex_export_json' || action === 'speedex_db_backup' || action === 'speedex_purge_cache') {
				// Downloads stay normal navigation; top admin-bar purge is handled separately.
				return;
			}

			var fd = new window.FormData();
			var runningMsg = window.speedexAdmin.runningText || '';
			if (action === 'speedex_db_clean') {
				event.preventDefault();
				fd.append('task', url.searchParams.get('task') || 'all');
				sendSpeedexAjax('speedex_ajax_db_clean', fd, link, function (data) {
					updateDbCleanPills(data.dbCounts);
				}, runningMsg);
			} else if (action === 'speedex_selective_purge') {
				event.preventDefault();
				fd.append('scope', url.searchParams.get('scope') || 'all');
				sendSpeedexAjax('speedex_ajax_selective_purge', fd, link, null, runningMsg);
			} else if (action === 'speedex_migrate_plugin') {
				event.preventDefault();
				fd.append('source', url.searchParams.get('source') || '');
				sendSpeedexAjax('speedex_ajax_migrate_plugin', fd, link);
			} else if (action === 'speedex_apply_preset') {
				event.preventDefault();
				fd.append('preset', url.searchParams.get('preset') || '');
				sendSpeedexAjax('speedex_ajax_apply_preset', fd, link);
			} else if (action === 'speedex_apply_recommended_profile') {
				event.preventDefault();
				fd.append('preset', 'recommended');
				sendSpeedexAjax('speedex_ajax_apply_preset', fd, link);
			} else if (action === 'speedex_apply_recommendations') {
				event.preventDefault();
				sendSpeedexAjax('speedex_ajax_apply_recommendations', fd, link);
			}
		});
	}

	function bindAjaxDetachedForms() {
		var formMap = {
			'speedex-db-innodb-form': {
				ajaxAction: 'speedex_ajax_db_innodb',
				onSuccess: function (data) {
					removeTableRows('speedex-db-innodb-form', data.removed);
				}
			},
			'speedex-db-orphans-form': {
				ajaxAction: 'speedex_ajax_db_orphans',
				onSuccess: function (data) {
					removeTableRows('speedex-db-orphans-form', data.removed);
				}
			},
			'speedex-purge-list-form': {
				ajaxAction: 'speedex_ajax_selective_purge',
				onSuccess: function () {
					var ta = document.getElementById('speedex-purge-items');
					if (ta) {
						ta.value = '';
					}
				}
			},
			'speedex-import-json-form': {
				ajaxAction: 'speedex_ajax_import_json'
			},
			'speedex-reset-settings-form': {
				ajaxAction: 'speedex_ajax_reset_settings'
			}
		};

		Object.keys(formMap).forEach(function (formId) {
			var form = document.getElementById(formId);
			if (!form) {
				return;
			}
			var cfg = formMap[formId];
			form.addEventListener('submit', function (event) {
				event.preventDefault();
				var fd = new window.FormData(form);
				var submitter = event.submitter || null;
				if (submitter && submitter.name) {
					fd.set(submitter.name, submitter.value);
				}
				sendSpeedexAjax(cfg.ajaxAction, fd, submitter, cfg.onSuccess);
			});
		});
	}

	function stripStatusQueryParams() {
		if (!window.history || !window.history.replaceState || !window.URL) {
			return;
		}
		try {
			var url = new window.URL(window.location.href);
			var keys = [
				'speedex_purged',
				'speedex_preloaded',
				'speedex_preset',
				'speedex_migrated',
				'speedex_imported',
				'speedex_db_clean',
				'speedex_innodb',
				'speedex_orphans',
				'speedex_img_action',
				'speedex_img_count',
				'speedex_reset'
			];
			var changed = false;
			for (var i = 0; i < keys.length; i++) {
				if (url.searchParams.has(keys[i])) {
					url.searchParams.delete(keys[i]);
					changed = true;
				}
			}
			if (changed) {
				window.history.replaceState(null, '', url.pathname + url.search + url.hash);
			}
		} catch (e) {}
	}

	function getOrCreateToastContainer() {
		var container = document.getElementById('speedex-toast-container');
		if (!container) {
			container = document.createElement('div');
			container.id = 'speedex-toast-container';
			container.className = 'speedex-toast-container';
			container.setAttribute('aria-live', 'polite');
			document.body.appendChild(container);
		}
		return container;
	}

	function attachToastLifecycle(toast) {
		var timerId = window.setTimeout(function () {
			if (toast.parentNode) {
				toast.parentNode.removeChild(toast);
			}
		}, 5000);

		var closeBtn = toast.querySelector('.speedex-toast-close');
		if (closeBtn) {
			closeBtn.addEventListener('click', function () {
				window.clearTimeout(timerId);
				if (toast.parentNode) {
					toast.parentNode.removeChild(toast);
				}
			});
		}
	}

	function showSpeedexToast(message, isError) {
		if (!message) {
			return;
		}
		var container = getOrCreateToastContainer();
		var existingTexts = container.querySelectorAll('.speedex-toast-text');
		for (var e = 0; e < existingTexts.length; e++) {
			if (existingTexts[e].textContent === String(message)) {
				return;
			}
		}

		var toast = document.createElement('div');
		toast.className = 'speedex-toast' + (isError ? ' is-error' : '');
		toast.setAttribute('role', 'status');

		var body = document.createElement('div');
		body.className = 'speedex-toast-body';

		var icon = document.createElement('span');
		icon.className = 'speedex-toast-icon';
		icon.textContent = isError ? '!' : '✓';

		var text = document.createElement('span');
		text.className = 'speedex-toast-text';
		text.textContent = String(message);

		var closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'speedex-toast-close';
		closeBtn.setAttribute('aria-label', 'Close');
		closeBtn.textContent = '×';

		var bar = document.createElement('div');
		bar.className = 'speedex-toast-progress';

		body.appendChild(icon);
		body.appendChild(text);
		body.appendChild(closeBtn);
		toast.appendChild(body);
		toast.appendChild(bar);
		// Append so the newest toast always sits at the bottom of the stack.
		container.appendChild(toast);

		attachToastLifecycle(toast);
	}

	window.speedexShowToast = showSpeedexToast;

	function initToasts() {
		stripStatusQueryParams();
		var container = document.getElementById('speedex-toast-container');
		if (container && container.parentNode !== document.body) {
			document.body.appendChild(container);
		}
		var existingToasts = document.querySelectorAll('.speedex-toast');
		for (var i = 0; i < existingToasts.length; i++) {
			attachToastLifecycle(existingToasts[i]);
		}

		try {
			var pending = window.sessionStorage.getItem('speedex_pending_toast');
			if (pending) {
				window.sessionStorage.removeItem('speedex_pending_toast');
				showSpeedexToast(pending, false);
			}
		} catch (e) {}
	}

	function initLiveCacheStatsPolling() {
		if (!window.speedexAdmin || !window.speedexAdmin.ajaxUrl || !document.getElementById('speedex-stat-files')) {
			return;
		}
		var inFlight = false;
		window.setInterval(function () {
			if (inFlight || document.hidden) {
				return;
			}
			var overviewPanel = document.querySelector('.speedex-panel[data-tab="overview"]');
			if (!overviewPanel || !overviewPanel.classList.contains('is-active') || overviewPanel.hidden) {
				return;
			}
			inFlight = true;
			var formData = new window.FormData();
			formData.append('action', 'speedex_cache_stats');
			formData.append('nonce', window.speedexAdmin.nonce || '');

			window.fetch(window.speedexAdmin.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData
			})
				.then(function (resp) {
					return resp.json();
				})
				.then(function (payload) {
					if (payload && payload.success && payload.data && payload.data.cacheStats) {
						updateCacheStatsUI(payload.data.cacheStats);
					}
				})
				.catch(function () {})
				.finally(function () {
					inFlight = false;
				});
		}, 30000);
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
		bindAjaxActionButton('speedex-purge-btn', 'speedex_ajax_purge_cache');
		bindAjaxActionButton('speedex-preload-btn', 'speedex_ajax_preload_cache');
		bindAjaxActionButton('speedex-convert-images-btn', 'speedex_ajax_bulk_convert_images', function () {
			var fd = new window.FormData();
			var formatEl = document.getElementById('speedex-field-image_convert_format');
			var qualityEl = document.getElementById('speedex-field-image_convert_quality');
			var skipEl = document.getElementById('speedex-field-image_convert_skip_larger');
			if (formatEl && formatEl.value) {
				fd.append('format', formatEl.value);
			}
			if (qualityEl && qualityEl.value) {
				fd.append('quality', qualityEl.value);
			}
			if (skipEl) {
				fd.append('skip_larger', skipEl.checked ? '1' : '0');
			}
			return fd;
		});
		bindAjaxActionButton('speedex-delete-images-btn', 'speedex_ajax_bulk_delete_images');
		bindAjaxActionButton('speedex-purge-list-btn', 'speedex_ajax_selective_purge', function () {
			var fd = new window.FormData();
			var typeEl = document.getElementById('speedex-purge-by-type');
			var itemsEl = document.getElementById('speedex-purge-items');
			fd.append('scope', 'list');
			fd.append('purge_by_type', typeEl && typeEl.value ? typeEl.value : 'url');
			fd.append('purge_items', itemsEl ? itemsEl.value : '');
			return fd;
		}, window.speedexAdmin ? window.speedexAdmin.runningText : '');
		bindAjaxActionLinks();
		bindAjaxDetachedForms();
		initToasts();
		initLiveCacheStatsPolling();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
