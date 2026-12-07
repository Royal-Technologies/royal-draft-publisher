/* global Swal, rdpAdmin */
(function () {
	'use strict';

	if (typeof rdpAdmin === 'undefined') {
		return;
	}

	var i18n = rdpAdmin.i18n || {};
	var state = {
		hasKey: Boolean(rdpAdmin.hasKey)
	};

	var form = document.getElementById('rdp-settings-form');
	var enabledInput = document.getElementById('rdp-enabled');
	var authorSelect = document.getElementById('rdp-author');
	var authorWarn = document.getElementById('rdp-author-admin-warn');
	var maxImageInput = document.getElementById('rdp-max-image');
	var saveBtn = document.getElementById('rdp-save-btn');
	var generateBtn = document.getElementById('rdp-generate-btn');
	var revokeBtn = document.getElementById('rdp-revoke-btn');
	var copyBaseBtn = document.getElementById('rdp-copy-base-btn');
	var baseInput = document.getElementById('rdp-api-base-input');

	var heroPill = document.getElementById('rdp-hero-status-pill');
	var kpiMaxMb = document.getElementById('rdp-kpi-max-mb');
	var keyPanel = document.getElementById('rdp-key-panel');
	var logBody = document.getElementById('rdp-log-tbody');
	var logEmpty = document.getElementById('rdp-log-empty');
	var logTableWrap = document.getElementById('rdp-log-table-wrap');
	var clearLogBtn = document.getElementById('rdp-clear-log-btn');

	function hasSwal() {
		return typeof Swal !== 'undefined';
	}

	function showToast(icon, title) {
		if (!hasSwal()) {
			return;
		}
		Swal.fire({
			toast: true,
			position: 'top-end',
			icon: icon,
			title: title,
			showConfirmButton: false,
			timer: 2800,
			timerProgressBar: true
		});
	}

	function showError(message) {
		if (hasSwal()) {
			Swal.fire({
				icon: 'error',
				title: i18n.errorTitle || 'Error',
				text: message || i18n.requestFailed || 'Something went wrong.',
				confirmButtonColor: '#4f46e5',
				customClass: { popup: 'rdp-swal-popup' }
			});
		} else {
			window.alert(message || i18n.requestFailed || 'Something went wrong.');
		}
	}

	function copyText(text) {
		if (navigator.clipboard && window.isSecureContext) {
			return navigator.clipboard.writeText(text);
		}
		return new Promise(function (resolve, reject) {
			try {
				var el = document.createElement('textarea');
				el.value = text;
				el.setAttribute('readonly', '');
				el.style.position = 'fixed';
				el.style.opacity = '0';
				document.body.appendChild(el);
				el.select();
				var ok = document.execCommand('copy');
				document.body.removeChild(el);
				if (ok) {
					resolve();
				} else {
					reject(new Error('Copy command failed'));
				}
			} catch (err) {
				reject(err);
			}
		});
	}

	function postAjax(action, extraParams) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', rdpAdmin.nonce);
		if (extraParams) {
			Object.keys(extraParams).forEach(function (key) {
				body.append(key, extraParams[key]);
			});
		}
		return fetch(rdpAdmin.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
			},
			body: body.toString()
		}).then(function (resp) {
			return resp.json().then(function (json) {
				if (!resp.ok || !json || !json.success) {
					var msg = json && json.data && json.data.message ? json.data.message : (i18n.requestFailed || 'Request failed.');
					throw new Error(msg);
				}
				return json.data;
			});
		});
	}

	function setBtnLoading(btn, loading, loadingText, defaultHtml) {
		if (!btn) {
			return;
		}
		btn.disabled = loading;
		if (loading) {
			btn.dataset.originalHtml = btn.innerHTML;
			btn.textContent = loadingText;
		} else if (defaultHtml !== undefined) {
			btn.innerHTML = defaultHtml;
		} else if (btn.dataset.originalHtml) {
			btn.innerHTML = btn.dataset.originalHtml;
		}
	}

	function syncAuthorWarning() {
		if (!authorSelect || !authorWarn) {
			return;
		}
		var opt = authorSelect.options[authorSelect.selectedIndex];
		var isAdmin = opt && opt.dataset.isAdmin === '1';
		authorWarn.hidden = !isAdmin;
	}

	function updateHeroAndKeyUi(data) {
		if (!data) {
			return;
		}
		var isActive = Boolean(data.enabled && data.has_key);
		if (heroPill) {
			heroPill.classList.toggle('rdp-status-pill--active', isActive);
			heroPill.classList.toggle('rdp-status-pill--inactive', !isActive);
			heroPill.textContent = isActive ? (i18n.statusActive || 'API Active') : (i18n.statusInactive || 'API Inactive');
		}
		if (enabledInput && typeof data.enabled === 'boolean') {
			enabledInput.checked = data.enabled;
		}
		if (kpiMaxMb && data.max_image_mb) {
			kpiMaxMb.textContent = String(data.max_image_mb) + ' MB';
		}

		state.hasKey = Boolean(data.has_key);
		if (generateBtn) {
			var label = generateBtn.querySelector('.rdp-btn-label');
			if (label) {
				label.textContent = state.hasKey
					? (i18n.rotateKeyLabel || 'Rotate API key')
					: (i18n.generateKeyLabel || 'Generate API key');
			}
		}
		if (revokeBtn) {
			revokeBtn.hidden = !state.hasKey;
		}
		if (keyPanel) {
			keyPanel.classList.toggle('rdp-key-panel--active', state.hasKey);
			keyPanel.textContent = '';

			if (state.hasKey) {
				var top = document.createElement('div');
				top.className = 'rdp-key-panel-top';

				var badge = document.createElement('span');
				badge.className = 'rdp-badge rdp-badge--success';
				badge.textContent = i18n.activeKeyBadge || 'Active Key';

				var prefix = document.createElement('code');
				prefix.className = 'rdp-key-prefix';
				prefix.textContent = (data.key_prefix || '') + '…';

				top.appendChild(badge);
				top.appendChild(prefix);

				var meta = document.createElement('p');
				meta.className = 'rdp-key-meta';
				meta.textContent = (i18n.createdPrefix || 'Created:') + ' ' + (data.key_created || '') + ' · ' + (i18n.hashedNote || 'SHA-256 hashed');

				keyPanel.appendChild(top);
				keyPanel.appendChild(meta);
			} else {
				var emptyTop = document.createElement('div');
				emptyTop.className = 'rdp-key-panel-top';

				var emptyBadge = document.createElement('span');
				emptyBadge.className = 'rdp-badge rdp-badge--muted';
				emptyBadge.textContent = i18n.noKeyBadge || 'No Key';

				emptyTop.appendChild(emptyBadge);

				var emptyDesc = document.createElement('p');
				emptyDesc.className = 'rdp-key-meta';
				emptyDesc.textContent = i18n.noKeyText || 'No API key generated yet. Click Generate API key below to create one.';

				keyPanel.appendChild(emptyTop);
				keyPanel.appendChild(emptyDesc);
			}
		}

		if (Array.isArray(data.log)) {
			renderLogRows(data.log);
		}
	}

	function badgeClassForResult(result) {
		if (result === 'success') {
			return 'rdp-badge rdp-badge--success';
		}
		if (result === 'invalid_key') {
			return 'rdp-badge rdp-badge--danger';
		}
		return 'rdp-badge rdp-badge--warn';
	}

	function renderLogRows(entries) {
		if (!logBody) {
			return;
		}
		if (!entries.length) {
			if (logEmpty) {
				logEmpty.hidden = false;
			}
			if (logTableWrap) {
				logTableWrap.hidden = true;
			}
			if (clearLogBtn) {
				clearLogBtn.hidden = true;
			}
			logBody.textContent = '';
			return;
		}
		if (logEmpty) {
			logEmpty.hidden = true;
		}
		if (logTableWrap) {
			logTableWrap.hidden = false;
		}
		if (clearLogBtn) {
			clearLogBtn.hidden = false;
		}

		logBody.textContent = '';
		entries.slice(0, 20).forEach(function (entry) {
			var tr = document.createElement('tr');

			var tdTime = document.createElement('td');
			tdTime.className = 'rdp-mono';
			tdTime.textContent = entry.time || '';

			var tdAction = document.createElement('td');
			tdAction.textContent = entry.action || '';

			var tdResult = document.createElement('td');
			var span = document.createElement('span');
			span.className = badgeClassForResult(entry.result || '');
			span.textContent = entry.result || '';
			tdResult.appendChild(span);

			var tdObj = document.createElement('td');
			tdObj.className = 'rdp-mono';
			tdObj.textContent = entry.object_id ? '#' + String(entry.object_id) : '—';

			var tdSlug = document.createElement('td');
			tdSlug.className = 'rdp-mono';
			tdSlug.textContent = entry.slug || '—';

			tr.appendChild(tdTime);
			tr.appendChild(tdAction);
			tr.appendChild(tdResult);
			tr.appendChild(tdObj);
			tr.appendChild(tdSlug);
			logBody.appendChild(tr);
		});
	}

	function showGeneratedKeyModal(key, apiBase) {
		if (!hasSwal()) {
			window.prompt(i18n.keyModalNotice || 'Copy your API key now (shown once):', key);
			return;
		}

		var wrapper = document.createElement('div');

		var notice = document.createElement('p');
		notice.className = 'rdp-swal-key-notice';
		notice.textContent = i18n.keyModalNotice || 'Copy this API key now and paste it into the secure connect page. It will never be shown again, and only a SHA-256 hash is stored.';

		var box = document.createElement('div');
		box.className = 'rdp-swal-key-box';

		var input = document.createElement('input');
		input.type = 'text';
		input.readOnly = true;
		input.value = key;
		input.className = 'rdp-swal-key-input';
		input.addEventListener('click', function () {
			input.select();
		});

		var copyBtn = document.createElement('button');
		copyBtn.type = 'button';
		copyBtn.className = 'rdp-swal-copy-btn';
		copyBtn.textContent = i18n.copyKey || 'Copy Key';
		copyBtn.addEventListener('click', function () {
			copyText(key).then(function () {
				copyBtn.classList.add('rdp-swal-copy-btn--copied');
				copyBtn.textContent = i18n.copied || 'Copied!';
				input.select();
			}).catch(function () {
				input.select();
			});
		});

		box.appendChild(input);
		box.appendChild(copyBtn);

		var meta = document.createElement('div');
		meta.className = 'rdp-swal-meta';
		meta.appendChild(document.createTextNode((i18n.apiBaseLabel || 'API Base:') + ' '));
		var code = document.createElement('code');
		code.textContent = apiBase || '';
		meta.appendChild(code);

		wrapper.appendChild(notice);
		wrapper.appendChild(box);
		wrapper.appendChild(meta);

		Swal.fire({
			icon: 'success',
			title: i18n.keyModalTitle || 'Your API Key is Ready',
			html: wrapper,
			width: 560,
			allowOutsideClick: false,
			allowEscapeKey: false,
			confirmButtonText: i18n.keyModalConfirm || "I've copied and saved it",
			confirmButtonColor: '#4f46e5',
			customClass: { popup: 'rdp-swal-popup' },
			didOpen: function () {
				input.focus();
				input.select();
			}
		});
	}

	if (authorSelect) {
		authorSelect.addEventListener('change', syncAuthorWarning);
		syncAuthorWarning();
	}

	if (form) {
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var orig = saveBtn ? saveBtn.innerHTML : '';
			setBtnLoading(saveBtn, true, i18n.saving || 'Saving...');

			postAjax('rdp_save_settings', {
				enabled: enabledInput && enabledInput.checked ? '1' : '0',
				author_id: authorSelect ? authorSelect.value : '0',
				max_image_mb: maxImageInput ? maxImageInput.value : '5'
			}).then(function (data) {
				updateHeroAndKeyUi(data);
				showToast('success', data.message || i18n.saved || 'Settings saved.');
			}).catch(function (err) {
				showError(err.message);
			}).finally(function () {
				setBtnLoading(saveBtn, false, '', orig);
			});
		});
	}

	function runGenerateKey() {
		var orig = generateBtn ? generateBtn.innerHTML : '';
		setBtnLoading(generateBtn, true, i18n.generating || 'Generating...');

		postAjax('rdp_generate_key', {
			author_id: authorSelect ? authorSelect.value : '0'
		}).then(function (data) {
			updateHeroAndKeyUi(data);
			showGeneratedKeyModal(data.key, data.api_base);
		}).catch(function (err) {
			showError(err.message);
		}).finally(function () {
			setBtnLoading(generateBtn, false, '', orig);
		});
	}

	if (generateBtn) {
		generateBtn.addEventListener('click', function () {
			if (!state.hasKey || !hasSwal()) {
				runGenerateKey();
				return;
			}
			Swal.fire({
				icon: 'warning',
				title: i18n.rotateConfirmTitle || 'Rotate API Key?',
				text: i18n.rotateConfirmText || 'Generating a new key will immediately invalidate the current key. Any connected tool using the old key will stop working.',
				showCancelButton: true,
				confirmButtonText: i18n.rotateConfirmBtn || 'Yes, generate new key',
				cancelButtonText: i18n.cancel || 'Cancel',
				confirmButtonColor: '#4f46e5',
				cancelButtonColor: '#64748b',
				customClass: { popup: 'rdp-swal-popup' }
			}).then(function (res) {
				if (res.isConfirmed) {
					runGenerateKey();
				}
			});
		});
	}

	function runRevokeKey() {
		var orig = revokeBtn ? revokeBtn.innerHTML : '';
		setBtnLoading(revokeBtn, true, i18n.revoking || 'Revoking...');

		postAjax('rdp_revoke_key', {}).then(function (data) {
			updateHeroAndKeyUi(data);
			showToast('info', data.message || i18n.revoked || 'API key revoked.');
		}).catch(function (err) {
			showError(err.message);
		}).finally(function () {
			setBtnLoading(revokeBtn, false, '', orig);
		});
	}

	if (revokeBtn) {
		revokeBtn.addEventListener('click', function () {
			if (!hasSwal()) {
				if (window.confirm(i18n.revokeConfirmText || 'Delete the existing API key now?')) {
					runRevokeKey();
				}
				return;
			}
			Swal.fire({
				icon: 'warning',
				title: i18n.revokeConfirmTitle || 'Delete API Key?',
				text: i18n.revokeConfirmText || 'This permanently deletes the existing API key and stops all API access immediately.',
				showCancelButton: true,
				confirmButtonText: i18n.revokeConfirmBtn || 'Yes, delete key',
				cancelButtonText: i18n.cancel || 'Cancel',
				confirmButtonColor: '#dc2626',
				cancelButtonColor: '#64748b',
				customClass: { popup: 'rdp-swal-popup' }
			}).then(function (res) {
				if (res.isConfirmed) {
					runRevokeKey();
				}
			});
		});
	}

	function runClearLog() {
		var orig = clearLogBtn ? clearLogBtn.innerHTML : '';
		setBtnLoading(clearLogBtn, true, i18n.clearingLog || 'Clearing...');

		postAjax('rdp_clear_log', {}).then(function (data) {
			renderLogRows([]);
			showToast('success', data.message || i18n.logCleared || 'Activity log cleared.');
		}).catch(function (err) {
			showError(err.message);
		}).finally(function () {
			setBtnLoading(clearLogBtn, false, '', orig);
		});
	}

	if (clearLogBtn) {
		clearLogBtn.addEventListener('click', function () {
			if (!hasSwal()) {
				if (window.confirm(i18n.clearLogConfirmText || 'Clear recent API activity log?')) {
					runClearLog();
				}
				return;
			}
			Swal.fire({
				icon: 'warning',
				title: i18n.clearLogConfirmTitle || 'Clear Activity Log?',
				text: i18n.clearLogConfirmText || 'This removes the stored recent API activity history from this page.',
				showCancelButton: true,
				confirmButtonText: i18n.clearLogConfirmBtn || 'Yes, clear log',
				cancelButtonText: i18n.cancel || 'Cancel',
				confirmButtonColor: '#dc2626',
				cancelButtonColor: '#64748b',
				customClass: { popup: 'rdp-swal-popup' }
			}).then(function (res) {
				if (res.isConfirmed) {
					runClearLog();
				}
			});
		});
	}

	if (copyBaseBtn && baseInput) {
		copyBaseBtn.addEventListener('click', function () {
			copyText(baseInput.value).then(function () {
				showToast('success', i18n.baseCopied || 'API base URL copied.');
			}).catch(function () {
				baseInput.select();
			});
		});
	}
})();
