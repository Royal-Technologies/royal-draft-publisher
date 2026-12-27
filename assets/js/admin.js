/* global Swal, rpubAdmin */
(function () {
	'use strict';

	if (typeof rpubAdmin === 'undefined') {
		return;
	}

	var i18n = rpubAdmin.i18n || {};
	var postTypesMeta = rpubAdmin.postTypes || {};
	var state = {
		hasKey: Boolean(rpubAdmin.hasKey)
	};

	// Instant client-side tab switching with URL sync and no-JS fallback.
	var tabLinks = Array.prototype.slice.call(document.querySelectorAll('.rpub-tabs .rpub-tab[data-tab]'));
	var tabPanels = Array.prototype.slice.call(document.querySelectorAll('.rpub-tab-panel[data-tab-panel]'));
	var validTabs = ['dashboard', 'settings', 'activity', 'api', 'about'];

	function tabFromLocation() {
		try {
			var params = new URLSearchParams(window.location.search);
			var tab = params.get('tab') || 'dashboard';
			return validTabs.indexOf(tab) !== -1 ? tab : 'dashboard';
		} catch (err) {
			return 'dashboard';
		}
	}

	function activateTab(tabKey, pushUrl) {
		if (!tabLinks.length || !tabPanels.length) {
			return;
		}
		var target = validTabs.indexOf(tabKey) !== -1 ? tabKey : 'dashboard';
		var targetHref = '';

		tabLinks.forEach(function (link) {
			var isActive = link.dataset.tab === target;
			link.classList.toggle('rpub-tab--active', isActive);
			link.setAttribute('aria-selected', isActive ? 'true' : 'false');
			if (isActive) {
				link.setAttribute('aria-current', 'page');
				targetHref = link.getAttribute('href') || '';
			} else {
				link.removeAttribute('aria-current');
			}
		});

		tabPanels.forEach(function (panel) {
			panel.hidden = panel.dataset.tabPanel !== target;
		});

		if (pushUrl && targetHref && window.history && typeof window.history.pushState === 'function') {
			window.history.pushState({ rpubTab: target }, '', targetHref);
		}
	}

	function isPlainClick(e) {
		return e.button === 0 && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey;
	}

	if (tabLinks.length && tabPanels.length) {
		tabLinks.forEach(function (link) {
			link.addEventListener('click', function (e) {
				if (!isPlainClick(e)) {
					return;
				}
				e.preventDefault();
				var tabKey = link.dataset.tab || 'dashboard';
				if (tabFromLocation() !== tabKey) {
					activateTab(tabKey, true);
				} else {
					activateTab(tabKey, false);
				}
			});
		});

		document.querySelectorAll('[data-switch-tab]').forEach(function (trigger) {
			trigger.addEventListener('click', function (e) {
				if (!isPlainClick(e)) {
					return;
				}
				var tabKey = trigger.dataset.switchTab || '';
				if (validTabs.indexOf(tabKey) !== -1) {
					e.preventDefault();
					activateTab(tabKey, true);
					window.scrollTo({ top: 0, behavior: 'smooth' });
				}
			});
		});

		window.addEventListener('popstate', function () {
			activateTab(tabFromLocation(), false);
		});
	}

	var form = document.getElementById('rpub-settings-form');
	var enabledInput = document.getElementById('rpub-enabled');
	var authorSelect = document.getElementById('rpub-author');
	var authorWarn = document.getElementById('rpub-author-admin-warn');
	var authorEditWarn = document.getElementById('rpub-author-edit-warn');
	var authorEditWarnText = document.getElementById('rpub-author-edit-warn-text');
	var authorPublishWarn = document.getElementById('rpub-author-publish-warn');
	var authorPublishWarnText = document.getElementById('rpub-author-publish-warn-text');
	var postTypeBox = document.getElementById('rpub-post-type-box');
	var postTypeCount = document.getElementById('rpub-pt-count');
	var postTypeSearch = document.getElementById('rpub-pt-search');
	var postTypeSelectAllBtn = document.getElementById('rpub-pt-select-all');
	var postTypeOnlyPostBtn = document.getElementById('rpub-pt-only-post');
	var postTypeFilterEmpty = document.getElementById('rpub-pt-filter-empty');
	var postTypeSelect = document.getElementById('rpub-post-type');
	var postTypeMissingWarn = document.getElementById('rpub-post-type-missing-warn');
	var summaryPostTypes = document.getElementById('rpub-summary-post-types');
	var summaryStatuses = document.getElementById('rpub-summary-statuses');
	var summaryPerms = document.getElementById('rpub-summary-perms');
	var statusBox = document.getElementById('rpub-status-box');
	var defaultStatusSelect = document.getElementById('rpub-default-status');
	var publishWarn = document.getElementById('rpub-publish-warn');
	var allowCreateInput = document.getElementById('rpub-allow-create');
	var allowEditInput = document.getElementById('rpub-allow-edit');
	var allowEditPubLabel = document.getElementById('rpub-allow-edit-pub-label');
	var allowEditPubInput = document.getElementById('rpub-allow-edit-published');
	var editPublishedWarn = document.getElementById('rpub-edit-published-warn');
	var taxonomyBox = document.getElementById('rpub-taxonomy-box');
	var taxonomyDesc = document.getElementById('rpub-taxonomy-desc');
	var readMetaKeysInput = document.getElementById('rpub-read-meta-keys');
	var writeMetaKeysInput = document.getElementById('rpub-write-meta-keys');
	var writeMetaWarn = document.getElementById('rpub-write-meta-warn');
	var rejectedMetaWarn = document.getElementById('rpub-rejected-meta-warn');
	var rejectedMetaText = document.getElementById('rpub-rejected-meta-text');
	var metaMaxLengthInput = document.getElementById('rpub-meta-max-length');
	var autoCreateTermsInput = document.getElementById('rpub-auto-create-terms');
	var relaxFeaturedFilenameInput = document.getElementById('rpub-relax-featured-filename');
	var allowPageTemplateInput = document.getElementById('rpub-allow-page-template');
	var allowMenuManagementInput = document.getElementById('rpub-allow-menu-management');
	var allowTaxonomyManagementInput = document.getElementById('rpub-allow-taxonomy-management');
	var managedTaxWrap = document.getElementById('rpub-managed-tax-wrap');
	var allowElementorDiscoveryInput = document.getElementById('rpub-allow-elementor-discovery');
	var allowPublicDocsInput = document.getElementById('rpub-allow-public-docs');
	var publicDocsBar = document.getElementById('rpub-public-docs-bar');
	var publicDocsBadge = document.getElementById('rpub-public-docs-badge');
	var publicDocsEnableLink = document.getElementById('rpub-public-docs-enable-link');
	var publicDocsControls = document.getElementById('rpub-public-docs-controls');
	var publicDocsUrlInput = document.getElementById('rpub-public-docs-url-input');
	var publicDocsOpenLink = document.getElementById('rpub-public-docs-open-link');
	var allowRawHtmlInput = document.getElementById('rpub-allow-raw-html');
	var rawHtmlWarn = document.getElementById('rpub-raw-html-warn');
	var scheduleEnabledInput = document.getElementById('rpub-schedule-enabled');
	var scheduleFields = document.getElementById('rpub-schedule-fields');
	var scheduleStartInput = document.getElementById('rpub-schedule-start');
	var scheduleTimeInput = document.getElementById('rpub-schedule-time');
	var scheduleIntervalInput = document.getElementById('rpub-schedule-interval');
	var scheduleNextPreview = document.getElementById('rpub-schedule-next-preview');
	var schedulePastWarn = document.getElementById('rpub-schedule-past-warn');
	var scheduleResetWrap = document.getElementById('rpub-schedule-reset-wrap');
	var scheduleResetInput = document.getElementById('rpub-schedule-reset');
	var maxImageInput = document.getElementById('rpub-max-image');
	var hourlyLimitInput = document.getElementById('rpub-hourly-limit');
	var hourlyLimitWarn = document.getElementById('rpub-hourly-limit-warn');
	var rateUsageRow = document.getElementById('rpub-rate-usage-row');
	var rateUsageText = document.getElementById('rpub-rate-usage-text');
	var resetLimitBtn = document.getElementById('rpub-reset-limit-btn');
	var resetLimitForm = document.getElementById('rpub-reset-limit-form');
	var rateLimitChip = document.getElementById('rpub-chip-rate-limit');
	var saveBtn = document.getElementById('rpub-save-btn');
	var generateBtn = document.getElementById('rpub-generate-btn');
	var revokeBtn = document.getElementById('rpub-revoke-btn');
	var copyBaseBtn = document.getElementById('rpub-copy-base-btn');
	var baseInput = document.getElementById('rpub-api-base-input');

	var heroPill = document.getElementById('rpub-hero-status-pill');
	var kpiPostType = document.getElementById('rpub-kpi-post-type');
	var kpiMode = document.getElementById('rpub-kpi-mode');
	var kpiMaxMb = document.getElementById('rpub-kpi-max-mb');
	var keyPanel = document.getElementById('rpub-key-panel');
	var logBody = document.getElementById('rpub-log-tbody');
	var logEmpty = document.getElementById('rpub-log-empty');
	var logFilterEmpty = document.getElementById('rpub-log-filter-empty');
	var logTableWrap = document.getElementById('rpub-log-table-wrap');
	var logToolbar = document.getElementById('rpub-activity-toolbar');
	var logSearch = document.getElementById('rpub-log-search');
	var logCountAll = document.getElementById('rpub-log-count-all');
	var logCountSuccess = document.getElementById('rpub-log-count-success');
	var logCountWarning = document.getElementById('rpub-log-count-warning');
	var logCountError = document.getElementById('rpub-log-count-error');
	var tabActivityCount = document.getElementById('rpub-tab-activity-count');
	var clearLogBtn = document.getElementById('rpub-clear-log-btn');
	var activeLogFilter = 'all';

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
				customClass: { popup: 'rpub-swal-popup' }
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
		body.append('nonce', rpubAdmin.nonce);
		if (extraParams) {
			Object.keys(extraParams).forEach(function (key) {
				var value = extraParams[key];
				if (Array.isArray(value)) {
					value.forEach(function (item) {
						body.append(key, item);
					});
				} else {
					body.append(key, value);
				}
			});
		}
		return fetch(rpubAdmin.ajaxUrl, {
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

	function parseSlugList(value) {
		if (!value) {
			return [];
		}
		return String(value).split(',').filter(Boolean);
	}

	function getCheckedPostTypes() {
		var selected = [];
		if (!form) {
			return selected;
		}
		form.querySelectorAll('input[name="allowed_post_types[]"]:checked').forEach(function (input) {
			selected.push(input.value);
		});
		return selected;
	}

	function selectedPostType() {
		if (!postTypeSelect) {
			return 'post';
		}
		return postTypeSelect.value || 'post';
	}

	function syncDefaultPostTypeOptions(allowedTypes, preferredDefault) {
		if (!postTypeSelect) {
			return;
		}
		var list = Array.isArray(allowedTypes) ? allowedTypes : getCheckedPostTypes();
		var target = preferredDefault || postTypeSelect.value || '';
		postTypeSelect.textContent = '';
		list.forEach(function (slug) {
			var meta = postTypesMeta && postTypesMeta[slug] ? postTypesMeta[slug] : null;
			var label = meta && meta.label ? meta.label : slug;
			var opt = document.createElement('option');
			opt.value = slug;
			opt.textContent = label + ' (' + slug + ')';
			postTypeSelect.appendChild(opt);
		});
		if (list.indexOf(target) !== -1) {
			postTypeSelect.value = target;
		} else if (list.length) {
			postTypeSelect.value = list[0];
		}
		postTypeSelect.disabled = !list.length;
	}

	function getCheckedStatuses() {
		var order = ['draft', 'future', 'publish'];
		var selected = [];
		if (!form) {
			return selected;
		}
		form.querySelectorAll('input[name="allowed_statuses[]"]:checked').forEach(function (input) {
			selected.push(input.value);
		});
		return order.filter(function (st) {
			return selected.indexOf(st) !== -1;
		});
	}

	function statusLabelFor(status) {
		if (status === 'future') {
			return i18n.statusFutureLabel || 'Schedule';
		}
		if (status === 'publish') {
			return i18n.statusPublishLabel || 'Publish';
		}
		return i18n.statusDraftLabel || 'Draft';
	}

	function requiresPublishCap() {
		var statuses = getCheckedStatuses();
		var editPub = allowEditInput && allowEditInput.checked && allowEditPubInput && allowEditPubInput.checked;
		return editPub || statuses.indexOf('future') !== -1 || statuses.indexOf('publish') !== -1;
	}

	function syncDefaultStatusOptions(allowedStatuses, preferredDefault) {
		if (!defaultStatusSelect) {
			return;
		}
		var list = Array.isArray(allowedStatuses) ? allowedStatuses : getCheckedStatuses();
		var target = preferredDefault || defaultStatusSelect.value || '';
		defaultStatusSelect.textContent = '';
		list.forEach(function (slug) {
			var opt = document.createElement('option');
			opt.value = slug;
			opt.textContent = statusLabelFor(slug) + ' (' + slug + ')';
			defaultStatusSelect.appendChild(opt);
		});
		if (list.indexOf(target) !== -1) {
			defaultStatusSelect.value = target;
		} else if (list.indexOf('draft') !== -1) {
			defaultStatusSelect.value = 'draft';
		} else if (list.length) {
			defaultStatusSelect.value = list[0];
		}
		defaultStatusSelect.disabled = !list.length;
	}

	function syncPermissionsUi() {
		var statuses = getCheckedStatuses();
		var hasPublish = statuses.indexOf('publish') !== -1;
		if (publishWarn) {
			publishWarn.hidden = !hasPublish;
		}
		var canEdit = allowEditInput ? allowEditInput.checked : true;
		if (allowEditPubInput) {
			allowEditPubInput.disabled = !canEdit;
			if (!canEdit) {
				allowEditPubInput.checked = false;
			}
		}
		if (allowEditPubLabel) {
			allowEditPubLabel.classList.toggle('rpub-is-disabled', !canEdit);
		}
		if (editPublishedWarn) {
			editPublishedWarn.hidden = !(canEdit && allowEditPubInput && allowEditPubInput.checked);
		}
	}

	function syncAuthorWarning() {
		if (!authorSelect) {
			return;
		}
		var opt = authorSelect.options[authorSelect.selectedIndex];
		var allowedTypes = getCheckedPostTypes();
		if (authorWarn) {
			var isAdmin = opt && opt.dataset.isAdmin === '1';
			authorWarn.hidden = !isAdmin;
		}
		if (authorEditWarn) {
			var missingEdit = [];
			if (opt && allowedTypes.length && typeof opt.dataset.editTypes === 'string') {
				var editList = parseSlugList(opt.dataset.editTypes);
				allowedTypes.forEach(function (pt) {
					if (editList.indexOf(pt) === -1) {
						missingEdit.push(pt);
					}
				});
			}
			authorEditWarn.hidden = !missingEdit.length;
			if (missingEdit.length && authorEditWarnText) {
				var editTpl = i18n.authorEditWarnFormat || 'This user lacks permission to edit/create items for: %s.';
				authorEditWarnText.textContent = editTpl.replace('%s', missingEdit.join(', '));
			}
		}
		if (authorPublishWarn) {
			var needsPub = requiresPublishCap();
			var missingPub = [];
			if (opt && needsPub) {
				if (allowedTypes.length && typeof opt.dataset.publishTypes === 'string') {
					var pubList = parseSlugList(opt.dataset.publishTypes);
					allowedTypes.forEach(function (pt) {
						if (pubList.indexOf(pt) === -1) {
							missingPub.push(pt);
						}
					});
				} else if (opt.dataset.canPublish !== '1') {
					missingPub.push(selectedPostType());
				}
			}
			authorPublishWarn.hidden = !(needsPub && missingPub.length);
			if (missingPub.length && authorPublishWarnText) {
				var pubTpl = i18n.authorPubWarnFormat || 'This user lacks permission to publish/schedule items for: %s.';
				authorPublishWarnText.textContent = pubTpl.replace('%s', missingPub.join(', '));
			}
		}
	}

	function getCheckedTaxonomySlugs() {
		var selected = [];
		if (!form) {
			return selected;
		}
		form.querySelectorAll('input[name="allowed_taxonomies[]"]:checked').forEach(function (input) {
			selected.push(input.value);
		});
		return selected;
	}

	function formatTermCount(count) {
		var tpl = count === 1 ? (i18n.termSingular || '%d term') : (i18n.termPlural || '%d terms');
		return tpl.replace('%d', String(count));
	}

	function renderTaxonomiesForPostTypes(postTypes, checkedSlugs) {
		var types = Array.isArray(postTypes) ? postTypes : (postTypes ? [postTypes] : []);
		var catCount = 0;
		var tagCount = 0;
		var merged = {};
		var taxTypesMap = {};

		types.forEach(function (pt) {
			var meta = postTypesMeta && postTypesMeta[pt] ? postTypesMeta[pt] : null;
			if (!meta) {
				return;
			}
			if (meta.supports_categories) {
				catCount += 1;
			}
			if (meta.supports_tags) {
				tagCount += 1;
			}
			if (Array.isArray(meta.taxonomies)) {
				meta.taxonomies.forEach(function (tax) {
					var slug = String(tax.slug || '');
					if (!slug) {
						return;
					}
					if (!merged[slug]) {
						merged[slug] = tax;
						taxTypesMap[slug] = [];
					}
					if (taxTypesMap[slug].indexOf(pt) === -1) {
						taxTypesMap[slug].push(pt);
					}
				});
			}
		});

		if (taxonomyDesc) {
			var total = types.length;
			if (total > 0 && catCount === 0 && tagCount === 0) {
				taxonomyDesc.textContent = i18n.taxDescNoCatTags || taxonomyDesc.textContent;
			} else if (total > 0 && catCount === 0 && tagCount === total) {
				taxonomyDesc.textContent = i18n.taxDescNoCat || taxonomyDesc.textContent;
			} else if (total > 0 && tagCount === 0 && catCount === total) {
				taxonomyDesc.textContent = i18n.taxDescNoTags || taxonomyDesc.textContent;
			} else if (total > 0 && catCount === total && tagCount === total) {
				taxonomyDesc.textContent = i18n.taxDescDefault || taxonomyDesc.textContent;
			} else if (total > 0) {
				taxonomyDesc.textContent = i18n.taxDescMixed || taxonomyDesc.textContent;
			}
		}
		if (!taxonomyBox) {
			return;
		}
		var slugs = Object.keys(merged).sort();
		var checked = Array.isArray(checkedSlugs) ? checkedSlugs : getCheckedTaxonomySlugs();

		taxonomyBox.textContent = '';
		if (!slugs.length) {
			var emptyP = document.createElement('p');
			emptyP.className = 'rpub-taxonomy-empty';
			emptyP.textContent = i18n.noCustomTaxonomies || 'No additional taxonomies are registered for the selected post type(s) on this site.';
			taxonomyBox.appendChild(emptyP);
			return;
		}

		var listWrap = document.createElement('div');
		listWrap.className = 'rpub-taxonomy-list rpub-taxonomy-list--grid';

		slugs.forEach(function (slug) {
			var tax = merged[slug];
			var labelText = String(tax.label || slug);
			var termCount = typeof tax.term_count === 'number' ? tax.term_count : parseInt(tax.term_count, 10) || 0;
			var inputId = 'rpub-tax-' + slug.replace(/[^a-zA-Z0-9_-]/g, '');

			var item = document.createElement('label');
			item.className = 'rpub-taxonomy-item';
			item.htmlFor = inputId;

			var checkbox = document.createElement('input');
			checkbox.id = inputId;
			checkbox.type = 'checkbox';
			checkbox.name = 'allowed_taxonomies[]';
			checkbox.value = slug;
			checkbox.checked = checked.indexOf(slug) !== -1;

			var metaWrap = document.createElement('span');
			metaWrap.className = 'rpub-taxonomy-meta';

			var nameEl = document.createElement('span');
			nameEl.className = 'rpub-taxonomy-name';
			nameEl.textContent = labelText;

			var subEl = document.createElement('span');
			subEl.className = 'rpub-taxonomy-sub';

			var codeSlug = document.createElement('code');
			codeSlug.textContent = slug;

			var codeParam = document.createElement('code');
			codeParam.textContent = slug + '_slugs';

			subEl.appendChild(codeSlug);
			subEl.appendChild(document.createTextNode(' \u00B7 '));
			subEl.appendChild(codeParam);
			subEl.appendChild(document.createTextNode(' \u00B7 ' + formatTermCount(termCount)));
			if (types.length > 1 && taxTypesMap[slug] && taxTypesMap[slug].length) {
				subEl.appendChild(document.createTextNode(' \u00B7 ' + taxTypesMap[slug].join(', ')));
			}

			metaWrap.appendChild(nameEl);
			metaWrap.appendChild(subEl);

			item.appendChild(checkbox);
			item.appendChild(metaWrap);
			listWrap.appendChild(item);
		});

		taxonomyBox.appendChild(listWrap);
	}

	function updateNextSlotPreview(nextDate, timeVal) {
		if (!scheduleNextPreview) {
			return;
		}
		scheduleNextPreview.textContent = '';
		var span = document.createElement('span');
		if (nextDate) {
			span.textContent = (i18n.nextSlotPrefix || 'Next post will get:') + ' ' + nextDate + ' ' + (timeVal || '09:00');
		} else {
			span.textContent = i18n.noScheduleDate || 'Set a first schedule date to preview the next slot.';
		}
		scheduleNextPreview.appendChild(span);
	}

	function syncScheduleFields() {
		if (scheduleFields && scheduleEnabledInput) {
			scheduleFields.hidden = !scheduleEnabledInput.checked;
		}
		if (schedulePastWarn) {
			var statuses = getCheckedStatuses();
			var allowsFuture = statuses.indexOf('future') !== -1;
			var enabled = scheduleEnabledInput && scheduleEnabledInput.checked;
			var dateVal = scheduleStartInput ? scheduleStartInput.value : '';
			var timeVal = scheduleTimeInput && scheduleTimeInput.value ? scheduleTimeInput.value : '09:00';
			var showPast = false;
			if (enabled && allowsFuture && dateVal) {
				var dt = new Date(dateVal + 'T' + timeVal + ':00');
				if (!isNaN(dt.getTime()) && dt.getTime() <= Date.now() + 120000) {
					showPast = true;
				}
			}
			schedulePastWarn.hidden = !showPast;
		}
	}

	function syncWriteMetaWarning() {
		if (!writeMetaWarn || !writeMetaKeysInput) {
			return;
		}
		var hasKeys = writeMetaKeysInput.value.trim().length > 0;
		writeMetaWarn.hidden = !hasKeys;
	}

	function syncRawHtmlWarning() {
		if (!rawHtmlWarn || !allowRawHtmlInput) {
			return;
		}
		rawHtmlWarn.hidden = !allowRawHtmlInput.checked;
	}

	function syncManagedTaxVisibility() {
		if (!managedTaxWrap || !allowTaxonomyManagementInput) {
			return;
		}
		managedTaxWrap.hidden = !allowTaxonomyManagementInput.checked;
	}

	function getCheckedManagedTaxonomySlugs() {
		var selected = [];
		if (!form) {
			return selected;
		}
		form.querySelectorAll('input[name="allowed_managed_taxonomies[]"]:checked').forEach(function (input) {
			selected.push(input.value);
		});
		return selected;
	}

	function syncHourlyLimitWarning() {
		if (!hourlyLimitWarn || !hourlyLimitInput) {
			return;
		}
		var val = parseInt(hourlyLimitInput.value, 10);
		hourlyLimitWarn.hidden = !(!isNaN(val) && val > 600);
	}

	function formatRateChip(limit) {
		var tpl = i18n.rateLimitChipFormat || '%d req / hour';
		return tpl.replace('%d', String(limit));
	}

	function formatRateUsage(used, limit, minutes, reached) {
		var tpl = reached
			? (i18n.rateUsageReachedFormat || 'Used this hour: %1$d / %2$d — Limit reached (resets in %3$d min)')
			: (i18n.rateUsageFormat || 'Used this hour: %1$d / %2$d (resets in %3$d min)');
		return tpl
			.replace('%1$d', String(used))
			.replace('%2$d', String(limit))
			.replace('%3$d', String(minutes));
	}

	function updateRateLimitUi(data) {
		if (!data) {
			return;
		}
		if (hourlyLimitInput && typeof data.hourly_limit === 'number') {
			hourlyLimitInput.value = String(data.hourly_limit);
		}
		syncHourlyLimitWarning();

		if (rateLimitChip && typeof data.hourly_limit === 'number') {
			rateLimitChip.textContent = formatRateChip(data.hourly_limit);
		}

		if (rateUsageRow) {
			rateUsageRow.hidden = !state.hasKey;
			if (typeof data.hourly_limit === 'number' && typeof data.rate_limit_used === 'number') {
				var reached = data.rate_limit_used >= data.hourly_limit;
				rateUsageRow.classList.toggle('rpub-usage-bar--reached', reached);
				if (rateUsageText) {
					var mins = typeof data.reset_in_minutes === 'number' ? data.reset_in_minutes : 60;
					rateUsageText.textContent = formatRateUsage(data.rate_limit_used, data.hourly_limit, mins, reached);
				}
			}
		}
	}

	function modeLabelFor(mode, statuses) {
		var key = Array.isArray(statuses) ? statuses.join(',') : '';
		if (key === 'draft') {
			return i18n.modeDraft || 'Draft-Only';
		}
		if (key === 'future') {
			return i18n.modeFuture || 'Schedule-Only';
		}
		if (key === 'publish') {
			return i18n.modePublish || 'Publish-Only';
		}
		if (key === 'draft,future') {
			return i18n.modeBoth || 'Draft & Schedule';
		}
		if (key === 'draft,publish') {
			return i18n.modeDraftPublish || 'Draft & Publish';
		}
		if (key === 'future,publish') {
			return i18n.modeSchedulePublish || 'Schedule & Publish';
		}
		if (key === 'draft,future,publish') {
			return i18n.modeAll || 'Draft, Schedule & Publish';
		}
		if (mode === 'future') {
			return i18n.modeFuture || 'Schedule-Only';
		}
		if (mode === 'publish') {
			return i18n.modePublish || 'Publish-Only';
		}
		if (mode === 'both') {
			return i18n.modeBoth || 'Draft & Schedule';
		}
		if (mode === 'all') {
			return i18n.modeAll || 'Draft, Schedule & Publish';
		}
		return i18n.modeDraft || 'Draft-Only';
	}

	function updateHeroAndKeyUi(data) {
		if (!data) {
			return;
		}
		var isActive = Boolean(data.enabled && data.has_key);
		if (heroPill) {
			heroPill.classList.toggle('rpub-status-pill--active', isActive);
			heroPill.classList.toggle('rpub-status-pill--inactive', !isActive);
			heroPill.textContent = isActive ? (i18n.statusActive || 'API Active') : (i18n.statusInactive || 'API Inactive');
		}
		if (enabledInput && typeof data.enabled === 'boolean') {
			enabledInput.checked = data.enabled;
		}
		if (kpiPostType && (data.post_types_kpi_label || data.post_type)) {
			kpiPostType.textContent = data.post_types_kpi_label || data.post_type_label || data.post_type;
		}
		if (form && Array.isArray(data.allowed_post_types)) {
			form.querySelectorAll('input[name="allowed_post_types[]"]').forEach(function (input) {
				input.checked = data.allowed_post_types.indexOf(input.value) !== -1;
			});
			syncDefaultPostTypeOptions(data.allowed_post_types, data.post_type || '');
		} else if (postTypeSelect && data.post_type) {
			postTypeSelect.value = data.post_type;
		}
		if (postTypeMissingWarn && typeof data.post_type_available === 'boolean') {
			postTypeMissingWarn.hidden = data.post_type_available;
		}
		if (kpiMode && (data.mode_label || data.post_mode || Array.isArray(data.allowed_statuses))) {
			kpiMode.textContent = data.mode_label || modeLabelFor(data.post_mode, data.allowed_statuses);
		}
		if (form && Array.isArray(data.allowed_statuses)) {
			form.querySelectorAll('input[name="allowed_statuses[]"]').forEach(function (input) {
				input.checked = data.allowed_statuses.indexOf(input.value) !== -1;
			});
			syncDefaultStatusOptions(data.allowed_statuses, data.default_status || '');
		}
		if (allowCreateInput && typeof data.allow_create === 'boolean') {
			allowCreateInput.checked = data.allow_create;
		}
		if (allowEditInput && typeof data.allow_edit === 'boolean') {
			allowEditInput.checked = data.allow_edit;
		}
		if (allowEditPubInput && typeof data.allow_edit_published === 'boolean') {
			allowEditPubInput.checked = data.allow_edit_published;
		}
		syncPermissionsUi();
		if (scheduleEnabledInput && typeof data.schedule_enabled === 'boolean') {
			scheduleEnabledInput.checked = data.schedule_enabled;
		}
		if (scheduleStartInput && typeof data.schedule_start_date === 'string') {
			scheduleStartInput.value = data.schedule_start_date;
		}
		if (scheduleTimeInput && typeof data.schedule_time === 'string') {
			scheduleTimeInput.value = data.schedule_time;
		}
		if (scheduleIntervalInput && data.schedule_interval_days) {
			scheduleIntervalInput.value = String(data.schedule_interval_days);
		}
		if (typeof data.schedule_next_date === 'string') {
			var previewDate = data.schedule_next_date || data.schedule_start_date || '';
			updateNextSlotPreview(previewDate, data.schedule_time || '09:00');
			if (scheduleResetWrap) {
				scheduleResetWrap.hidden = !(data.schedule_next_date && data.schedule_start_date && data.schedule_next_date !== data.schedule_start_date);
			}
		}
		if (scheduleResetInput) {
			scheduleResetInput.checked = false;
		}
		if (Array.isArray(data.allowed_taxonomies)) {
			var taxTypes = Array.isArray(data.allowed_post_types) && data.allowed_post_types.length
				? data.allowed_post_types
				: (data.post_type ? [data.post_type] : getCheckedPostTypes());
			if (taxTypes.length && postTypesMeta) {
				renderTaxonomiesForPostTypes(taxTypes, data.allowed_taxonomies);
			} else if (form) {
				var taxInputs = form.querySelectorAll('input[name="allowed_taxonomies[]"]');
				taxInputs.forEach(function (input) {
					input.checked = data.allowed_taxonomies.indexOf(input.value) !== -1;
				});
			}
		}
		if (readMetaKeysInput && Array.isArray(data.allowed_read_meta_keys)) {
			readMetaKeysInput.value = data.allowed_read_meta_keys.join('\n');
		}
		if (writeMetaKeysInput && Array.isArray(data.allowed_write_meta_keys)) {
			writeMetaKeysInput.value = data.allowed_write_meta_keys.join('\n');
		}
		if (metaMaxLengthInput && typeof data.meta_max_length === 'number') {
			metaMaxLengthInput.value = String(data.meta_max_length);
		}
		if (autoCreateTermsInput && typeof data.auto_create_terms === 'boolean') {
			autoCreateTermsInput.checked = data.auto_create_terms;
		}
		if (relaxFeaturedFilenameInput && typeof data.relax_featured_filename === 'boolean') {
			relaxFeaturedFilenameInput.checked = data.relax_featured_filename;
		}
		if (allowPageTemplateInput && typeof data.allow_page_template === 'boolean') {
			allowPageTemplateInput.checked = data.allow_page_template;
		}
		if (allowMenuManagementInput && typeof data.allow_menu_management === 'boolean') {
			allowMenuManagementInput.checked = data.allow_menu_management;
		}
		if (allowTaxonomyManagementInput && typeof data.allow_taxonomy_management === 'boolean') {
			allowTaxonomyManagementInput.checked = data.allow_taxonomy_management;
		}
		if (form && Array.isArray(data.allowed_managed_taxonomies)) {
			form.querySelectorAll('input[name="allowed_managed_taxonomies[]"]').forEach(function (input) {
				input.checked = data.allowed_managed_taxonomies.indexOf(input.value) !== -1;
			});
		}
		if (allowElementorDiscoveryInput && typeof data.allow_elementor_discovery === 'boolean') {
			allowElementorDiscoveryInput.checked = data.allow_elementor_discovery;
		}
		if (allowPublicDocsInput && typeof data.allow_public_docs === 'boolean') {
			allowPublicDocsInput.checked = data.allow_public_docs;
		}
		if (typeof data.allow_public_docs === 'boolean') {
			var pubOn = data.allow_public_docs;
			if (publicDocsBar) {
				publicDocsBar.classList.toggle('rpub-public-docs-bar--on', pubOn);
			}
			if (publicDocsBadge) {
				publicDocsBadge.classList.toggle('rpub-badge--success', pubOn);
				publicDocsBadge.classList.toggle('rpub-badge--muted', !pubOn);
				publicDocsBadge.textContent = pubOn ? (i18n.publicLinkActive || 'Public Link Active') : (i18n.publicLinkOff || 'Public Link Off');
			}
			if (publicDocsEnableLink) {
				publicDocsEnableLink.hidden = pubOn;
			}
			if (publicDocsControls) {
				publicDocsControls.hidden = !pubOn;
			}
			if (data.public_docs_url) {
				if (publicDocsUrlInput) {
					publicDocsUrlInput.value = data.public_docs_url;
				}
				if (publicDocsOpenLink) {
					publicDocsOpenLink.href = data.public_docs_url;
				}
			}
		}
		syncManagedTaxVisibility();
		if (allowRawHtmlInput && typeof data.allow_raw_html === 'boolean') {
			allowRawHtmlInput.checked = data.allow_raw_html;
		}
		syncRawHtmlWarning();
		syncWriteMetaWarning();
		syncAuthorWarning();
		syncScheduleFields();
		syncScopeSummary();

		if (kpiMaxMb && data.max_image_mb) {
			kpiMaxMb.textContent = String(data.max_image_mb) + ' MB';
		}

		state.hasKey = Boolean(data.has_key);
		updateRateLimitUi(data);
		if (generateBtn) {
			var label = generateBtn.querySelector('.rpub-btn-label');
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
			keyPanel.classList.toggle('rpub-key-panel--active', state.hasKey);
			keyPanel.textContent = '';

			if (state.hasKey) {
				var top = document.createElement('div');
				top.className = 'rpub-key-panel-top';

				var badge = document.createElement('span');
				badge.className = 'rpub-badge rpub-badge--success';
				badge.textContent = i18n.activeKeyBadge || 'Active Key';

				var prefix = document.createElement('code');
				prefix.className = 'rpub-key-prefix';
				prefix.textContent = (data.key_prefix || '') + '…';

				top.appendChild(badge);
				top.appendChild(prefix);

				var meta = document.createElement('p');
				meta.className = 'rpub-key-meta';
				meta.textContent = (i18n.createdPrefix || 'Created:') + ' ' + (data.key_created || '') + ' · ' + (i18n.hashedNote || 'SHA-256 hashed');

				keyPanel.appendChild(top);
				keyPanel.appendChild(meta);
			} else {
				var emptyTop = document.createElement('div');
				emptyTop.className = 'rpub-key-panel-top';

				var emptyBadge = document.createElement('span');
				emptyBadge.className = 'rpub-badge rpub-badge--muted';
				emptyBadge.textContent = i18n.noKeyBadge || 'No Key';

				emptyTop.appendChild(emptyBadge);

				var emptyDesc = document.createElement('p');
				emptyDesc.className = 'rpub-key-meta';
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
			return 'rpub-badge rpub-badge--success';
		}
		if (result === 'invalid_key') {
			return 'rpub-badge rpub-badge--danger';
		}
		return 'rpub-badge rpub-badge--warn';
	}

	function resultGroupFor(result) {
		if (result === 'success') {
			return 'success';
		}
		if (result === 'invalid_key') {
			return 'invalid_key';
		}
		return 'warning';
	}

	function applyLogFilters() {
		if (!logBody) {
			return;
		}
		var rows = logBody.querySelectorAll('tr');
		if (!rows.length) {
			if (logFilterEmpty) {
				logFilterEmpty.hidden = true;
			}
			return;
		}
		var q = logSearch ? logSearch.value.trim().toLowerCase() : '';
		var visible = 0;
		rows.forEach(function (tr) {
			var grp = tr.dataset.resultGroup || 'warning';
			var hay = (tr.dataset.search || tr.textContent || '').toLowerCase();
			var matchGroup = activeLogFilter === 'all' || grp === activeLogFilter;
			var matchQuery = !q || hay.indexOf(q) !== -1;
			var show = matchGroup && matchQuery;
			tr.hidden = !show;
			if (show) {
				visible += 1;
			}
		});
		if (logFilterEmpty) {
			logFilterEmpty.hidden = visible > 0;
		}
		if (logTableWrap) {
			logTableWrap.hidden = visible === 0;
		}
	}

	function renderLogRows(entries) {
		if (tabActivityCount) {
			if (entries.length) {
				tabActivityCount.textContent = String(entries.length);
				tabActivityCount.hidden = false;
			} else {
				tabActivityCount.textContent = '0';
				tabActivityCount.hidden = true;
			}
		}
		if (!logBody) {
			return;
		}
		var countAll = entries.length;
		var countOk = 0;
		var countWarn = 0;
		var countErr = 0;
		entries.slice(0, 50).forEach(function (entry) {
			var g = resultGroupFor(entry.result || '');
			if (g === 'success') {
				countOk += 1;
			} else if (g === 'invalid_key') {
				countErr += 1;
			} else {
				countWarn += 1;
			}
		});
		if (logCountAll) {
			logCountAll.textContent = String(countAll);
		}
		if (logCountSuccess) {
			logCountSuccess.textContent = String(countOk);
		}
		if (logCountWarning) {
			logCountWarning.textContent = String(countWarn);
		}
		if (logCountError) {
			logCountError.textContent = String(countErr);
		}
		if (!entries.length) {
			if (logEmpty) {
				logEmpty.hidden = false;
			}
			if (logFilterEmpty) {
				logFilterEmpty.hidden = true;
			}
			if (logTableWrap) {
				logTableWrap.hidden = true;
			}
			if (logToolbar) {
				logToolbar.hidden = true;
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
		if (logToolbar) {
			logToolbar.hidden = false;
		}
		if (logTableWrap) {
			logTableWrap.hidden = false;
		}
		if (clearLogBtn) {
			clearLogBtn.hidden = false;
		}

		logBody.textContent = '';
		entries.slice(0, 50).forEach(function (entry) {
			var tr = document.createElement('tr');
			var resVal = entry.result || '';
			var actVal = entry.action || '';
			var objVal = entry.object_id ? '#' + String(entry.object_id) : '';
			var slugVal = entry.slug || '';
			tr.dataset.resultGroup = resultGroupFor(resVal);
			tr.dataset.search = (actVal + ' ' + resVal + ' ' + slugVal + ' ' + objVal).toLowerCase();

			var tdTime = document.createElement('td');
			tdTime.className = 'rpub-mono';
			tdTime.textContent = entry.time || '';

			var tdAction = document.createElement('td');
			tdAction.textContent = actVal;

			var tdResult = document.createElement('td');
			var span = document.createElement('span');
			span.className = badgeClassForResult(resVal);
			span.textContent = resVal;
			tdResult.appendChild(span);

			var tdObj = document.createElement('td');
			tdObj.className = 'rpub-mono';
			tdObj.textContent = objVal || '—';

			var tdSlug = document.createElement('td');
			tdSlug.className = 'rpub-mono';
			tdSlug.textContent = slugVal || '—';

			tr.appendChild(tdTime);
			tr.appendChild(tdAction);
			tr.appendChild(tdResult);
			tr.appendChild(tdObj);
			tr.appendChild(tdSlug);
			logBody.appendChild(tr);
		});
		applyLogFilters();
	}

	function showGeneratedKeyModal(key, apiBase) {
		if (!hasSwal()) {
			window.prompt(i18n.keyModalNotice || 'Copy your API key now (shown once):', key);
			return;
		}

		var wrapper = document.createElement('div');

		var notice = document.createElement('p');
		notice.className = 'rpub-swal-key-notice';
		notice.textContent = i18n.keyModalNotice || 'Copy this API key now and paste it into the secure connect page. It will never be shown again, and only a SHA-256 hash is stored.';

		var box = document.createElement('div');
		box.className = 'rpub-swal-key-box';

		var input = document.createElement('input');
		input.type = 'text';
		input.readOnly = true;
		input.value = key;
		input.className = 'rpub-swal-key-input';
		input.addEventListener('click', function () {
			input.select();
		});

		var copyBtn = document.createElement('button');
		copyBtn.type = 'button';
		copyBtn.className = 'rpub-swal-copy-btn';
		copyBtn.textContent = i18n.copyKey || 'Copy Key';
		copyBtn.addEventListener('click', function () {
			copyText(key).then(function () {
				copyBtn.classList.add('rpub-swal-copy-btn--copied');
				copyBtn.textContent = i18n.copied || 'Copied!';
				input.select();
			}).catch(function () {
				input.select();
			});
		});

		box.appendChild(input);
		box.appendChild(copyBtn);

		var meta = document.createElement('div');
		meta.className = 'rpub-swal-meta';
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
			customClass: { popup: 'rpub-swal-popup' },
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

	function updatePostTypeCount(count) {
		if (!postTypeCount) {
			return;
		}
		var tpl = i18n.selectedCountFormat || '%d selected';
		postTypeCount.textContent = tpl.replace('%d', String(count));
	}

	function createSummaryPill(text, cls, isDefault) {
		var pill = document.createElement('span');
		pill.className = 'rpub-summary-pill' + (cls ? ' ' + cls : '');
		pill.appendChild(document.createTextNode(text));
		if (isDefault) {
			pill.appendChild(document.createTextNode(' '));
			var sm = document.createElement('small');
			sm.textContent = '(' + (i18n.defaultTag || 'default') + ')';
			pill.appendChild(sm);
		}
		return pill;
	}

	function syncScopeSummary() {
		var allowedTypes = getCheckedPostTypes();
		var defType = postTypeSelect ? postTypeSelect.value : (allowedTypes[0] || '');
		updatePostTypeCount(allowedTypes.length);

		if (summaryPostTypes) {
			summaryPostTypes.textContent = '';
			if (!allowedTypes.length) {
				summaryPostTypes.appendChild(createSummaryPill(i18n.permNone || 'None', '', false));
			} else {
				allowedTypes.forEach(function (slug) {
					var meta = postTypesMeta && postTypesMeta[slug] ? postTypesMeta[slug] : null;
					var label = meta && meta.label ? meta.label : slug;
					var isDef = slug === defType;
					summaryPostTypes.appendChild(createSummaryPill(label, isDef ? 'rpub-summary-pill--default' : '', isDef));
				});
			}
		}

		var statuses = getCheckedStatuses();
		var defStatus = defaultStatusSelect ? defaultStatusSelect.value : (statuses[0] || '');
		if (summaryStatuses) {
			summaryStatuses.textContent = '';
			if (!statuses.length) {
				summaryStatuses.appendChild(createSummaryPill(i18n.permNone || 'None', '', false));
			} else {
				statuses.forEach(function (slug) {
					var isDef = slug === defStatus;
					var cls = slug === 'publish' ? 'rpub-summary-pill--warn' : (isDef ? 'rpub-summary-pill--default' : '');
					summaryStatuses.appendChild(createSummaryPill(statusLabelFor(slug), cls, isDef));
				});
			}
		}

		if (summaryPerms) {
			summaryPerms.textContent = '';
			var canCreate = allowCreateInput ? allowCreateInput.checked : true;
			var canEdit = allowEditInput ? allowEditInput.checked : true;
			var canEditPub = canEdit && allowEditPubInput && allowEditPubInput.checked;
			if (canCreate) {
				summaryPerms.appendChild(createSummaryPill(i18n.permCreate || 'Create', 'rpub-summary-pill--ok', false));
			}
			if (canEdit) {
				summaryPerms.appendChild(createSummaryPill(i18n.permEdit || 'Edit', 'rpub-summary-pill--ok', false));
			}
			if (canEditPub) {
				summaryPerms.appendChild(createSummaryPill(i18n.permEditPublished || 'Edit Live', 'rpub-summary-pill--warn', false));
			}
			if (!canCreate && !canEdit) {
				summaryPerms.appendChild(createSummaryPill(i18n.permNone || 'None', '', false));
			}
		}
	}

	function applyPostTypeFilter() {
		if (!postTypeBox || !postTypeSearch) {
			return;
		}
		var q = postTypeSearch.value.trim().toLowerCase();
		var items = postTypeBox.querySelectorAll('.rpub-taxonomy-item');
		var visible = 0;
		items.forEach(function (item) {
			var hay = (item.dataset.search || item.textContent || '').toLowerCase();
			var match = !q || hay.indexOf(q) !== -1;
			item.hidden = !match;
			if (match) {
				visible += 1;
			}
		});
		if (postTypeFilterEmpty) {
			postTypeFilterEmpty.hidden = visible > 0;
		}
	}

	function handlePostTypesChanged() {
		var checkedTypes = getCheckedPostTypes();
		syncDefaultPostTypeOptions(checkedTypes);
		renderTaxonomiesForPostTypes(checkedTypes);
		syncAuthorWarning();
		syncScopeSummary();
	}

	if (postTypeBox) {
		postTypeBox.addEventListener('change', function (e) {
			if (!e.target || e.target.name !== 'allowed_post_types[]') {
				return;
			}
			handlePostTypesChanged();
		});
	}

	if (postTypeSearch) {
		postTypeSearch.addEventListener('input', applyPostTypeFilter);
	}

	if (postTypeSelectAllBtn && postTypeBox) {
		postTypeSelectAllBtn.addEventListener('click', function () {
			postTypeBox.querySelectorAll('input[name="allowed_post_types[]"]').forEach(function (input) {
				if (!input.closest('.rpub-taxonomy-item') || !input.closest('.rpub-taxonomy-item').hidden) {
					input.checked = true;
				}
			});
			handlePostTypesChanged();
		});
	}

	if (postTypeOnlyPostBtn && postTypeBox) {
		postTypeOnlyPostBtn.addEventListener('click', function () {
			postTypeBox.querySelectorAll('input[name="allowed_post_types[]"]').forEach(function (input) {
				input.checked = input.value === 'post';
			});
			handlePostTypesChanged();
		});
	}

	if (postTypeSelect) {
		postTypeSelect.addEventListener('change', function () {
			syncAuthorWarning();
			syncScopeSummary();
		});
	}

	if (defaultStatusSelect) {
		defaultStatusSelect.addEventListener('change', syncScopeSummary);
	}

	if (statusBox) {
		statusBox.addEventListener('change', function (e) {
			if (!e.target || e.target.name !== 'allowed_statuses[]') {
				return;
			}
			syncDefaultStatusOptions(getCheckedStatuses());
			syncPermissionsUi();
			syncAuthorWarning();
			syncScheduleFields();
			syncScopeSummary();
		});
	}

	if (allowCreateInput) {
		allowCreateInput.addEventListener('change', syncScopeSummary);
	}

	if (allowEditInput) {
		allowEditInput.addEventListener('change', function () {
			syncPermissionsUi();
			syncAuthorWarning();
			syncScopeSummary();
		});
	}

	if (allowEditPubInput) {
		allowEditPubInput.addEventListener('change', function () {
			syncPermissionsUi();
			syncAuthorWarning();
			syncScopeSummary();
		});
	}
	syncPermissionsUi();
	syncAuthorWarning();
	syncScopeSummary();

	if (scheduleEnabledInput) {
		scheduleEnabledInput.addEventListener('change', syncScheduleFields);
	}
	if (scheduleStartInput) {
		scheduleStartInput.addEventListener('change', function () {
			updateNextSlotPreview(scheduleStartInput.value, scheduleTimeInput ? scheduleTimeInput.value : '09:00');
			syncScheduleFields();
		});
	}
	if (scheduleTimeInput) {
		scheduleTimeInput.addEventListener('change', function () {
			if (scheduleStartInput) {
				updateNextSlotPreview(scheduleStartInput.value, scheduleTimeInput.value || '09:00');
			}
			syncScheduleFields();
		});
	}
	syncScheduleFields();

	if (writeMetaKeysInput) {
		writeMetaKeysInput.addEventListener('input', syncWriteMetaWarning);
		writeMetaKeysInput.addEventListener('change', syncWriteMetaWarning);
		syncWriteMetaWarning();
	}

	if (allowRawHtmlInput) {
		allowRawHtmlInput.addEventListener('change', syncRawHtmlWarning);
		syncRawHtmlWarning();
	}

	if (allowTaxonomyManagementInput) {
		allowTaxonomyManagementInput.addEventListener('change', syncManagedTaxVisibility);
		syncManagedTaxVisibility();
	}

	if (hourlyLimitInput) {
		hourlyLimitInput.addEventListener('input', syncHourlyLimitWarning);
		hourlyLimitInput.addEventListener('change', syncHourlyLimitWarning);
		syncHourlyLimitWarning();
	}

	function syncRejectedMetaWarning(rejected) {
		if (!rejectedMetaWarn || !rejectedMetaText) {
			return;
		}
		if (!Array.isArray(rejected) || !rejected.length) {
			rejectedMetaText.textContent = '';
			rejectedMetaWarn.hidden = true;
			return;
		}
		var parts = [];
		var hasPageTpl = false;
		var blockedLabel = i18n.rejectedReasonBlocked || 'protected/blocked';
		var invalidLabel = i18n.rejectedReasonInvalid || 'invalid format';
		rejected.forEach(function (item) {
			if (!item || !item.key) {
				return;
			}
			var key = String(item.key);
			var reason = item.reason === 'blocked' ? blockedLabel : invalidLabel;
			parts.push(key + ' (' + reason + ')');
			if (key === '_wp_page_template') {
				hasPageTpl = true;
			}
		});
		if (!parts.length) {
			rejectedMetaText.textContent = '';
			rejectedMetaWarn.hidden = true;
			return;
		}
		var message = (i18n.rejectedMetaPrefix || 'Skipped meta keys (not saved):') + ' ' + parts.join(', ') + '.';
		if (hasPageTpl) {
			message += ' ' + (i18n.rejectedPageTemplateHint || 'To set templates such as elementor_canvas securely, enable "Allow setting page template" below and send the "page_template" field instead of "_wp_page_template".');
		}
		rejectedMetaText.textContent = message;
		rejectedMetaWarn.hidden = false;
	}

	if (form) {
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var orig = saveBtn ? saveBtn.innerHTML : '';
			var selectedPostTypes = getCheckedPostTypes();
			if (!selectedPostTypes.length) {
				showError(i18n.needOnePostType || 'Select at least one post type before saving.');
				return;
			}
			var selectedStatuses = getCheckedStatuses();
			if (!selectedStatuses.length) {
				showError(i18n.needOneStatus || 'Select at least one allowed post status before saving.');
				return;
			}
			var canCreate = allowCreateInput ? allowCreateInput.checked : true;
			var canEdit = allowEditInput ? allowEditInput.checked : true;
			if (!canCreate && !canEdit) {
				showError(i18n.needOneAction || 'Enable at least Create new items or Edit existing items before saving.');
				return;
			}
			var canEditPub = canEdit && allowEditPubInput && allowEditPubInput.checked;
			var selectedTaxonomies = getCheckedTaxonomySlugs();
			var payload = {
				enabled: enabledInput && enabledInput.checked ? '1' : '0',
				author_id: authorSelect ? authorSelect.value : '0',
				max_image_mb: maxImageInput ? maxImageInput.value : '5',
				hourly_limit: hourlyLimitInput ? hourlyLimitInput.value : '120',
				'allowed_statuses[]': selectedStatuses,
				default_status: defaultStatusSelect && defaultStatusSelect.value ? defaultStatusSelect.value : selectedStatuses[0],
				allow_create: canCreate ? '1' : '0',
				allow_edit: canEdit ? '1' : '0',
				allow_edit_published: canEditPub ? '1' : '0',
				post_type: postTypeSelect && postTypeSelect.value ? postTypeSelect.value : selectedPostTypes[0],
				'allowed_post_types[]': selectedPostTypes,
				schedule_enabled: scheduleEnabledInput && scheduleEnabledInput.checked ? '1' : '0',
				schedule_start_date: scheduleStartInput ? scheduleStartInput.value : '',
				schedule_time: scheduleTimeInput ? scheduleTimeInput.value : '09:00',
				schedule_interval_days: scheduleIntervalInput ? scheduleIntervalInput.value : '1',
				schedule_reset_next: scheduleResetInput && scheduleResetInput.checked ? '1' : '0',
				'allowed_taxonomies[]': selectedTaxonomies,
				allowed_read_meta_keys: readMetaKeysInput ? readMetaKeysInput.value : '',
				allowed_write_meta_keys: writeMetaKeysInput ? writeMetaKeysInput.value : '',
				meta_max_length: metaMaxLengthInput ? metaMaxLengthInput.value : '10000',
				auto_create_terms: autoCreateTermsInput && autoCreateTermsInput.checked ? '1' : '0',
				relax_featured_filename: relaxFeaturedFilenameInput && relaxFeaturedFilenameInput.checked ? '1' : '0',
				allow_page_template: allowPageTemplateInput && allowPageTemplateInput.checked ? '1' : '0',
				allow_menu_management: allowMenuManagementInput && allowMenuManagementInput.checked ? '1' : '0',
				allow_taxonomy_management: allowTaxonomyManagementInput && allowTaxonomyManagementInput.checked ? '1' : '0',
				'allowed_managed_taxonomies[]': getCheckedManagedTaxonomySlugs(),
				allow_elementor_discovery: allowElementorDiscoveryInput && allowElementorDiscoveryInput.checked ? '1' : '0',
				allow_public_docs: allowPublicDocsInput && allowPublicDocsInput.checked ? '1' : '0',
				allow_raw_html: allowRawHtmlInput && allowRawHtmlInput.checked ? '1' : '0'
			};
			setBtnLoading(saveBtn, true, i18n.saving || 'Saving...');

			postAjax('rpub_save_settings', payload).then(function (data) {
				updateHeroAndKeyUi(data);
				var rejected = Array.isArray(data.rejected_meta_keys) ? data.rejected_meta_keys : [];
				syncRejectedMetaWarning(rejected);
				if (rejected.length) {
					showToast('warning', data.message || i18n.savedWithRejectedMeta || 'Settings saved, but some meta keys were skipped.');
				} else {
					showToast('success', data.message || i18n.saved || 'Settings saved.');
				}
			}).catch(function (err) {
				showError(err.message);
			}).finally(function () {
				setBtnLoading(saveBtn, false, '', orig);
			});
		});
	}

	function confirmWithProgress(opts) {
		if (!hasSwal()) {
			if (window.confirm(opts.text)) {
				opts.fallbackRun();
			}
			return;
		}

		var desc = document.createElement('p');
		desc.className = 'rpub-swal-confirm-text';
		desc.textContent = opts.text;

		Swal.fire({
			icon: 'warning',
			title: opts.title,
			html: desc,
			showCancelButton: true,
			confirmButtonText: opts.confirmText,
			cancelButtonText: i18n.cancel || 'Cancel',
			confirmButtonColor: opts.confirmColor || '#4f46e5',
			cancelButtonColor: '#64748b',
			showLoaderOnConfirm: true,
			allowOutsideClick: function () {
				return !Swal.isLoading();
			},
			allowEscapeKey: function () {
				return !Swal.isLoading();
			},
			customClass: { popup: 'rpub-swal-popup' },
			preConfirm: function () {
				desc.className = 'rpub-swal-progress-text';
				desc.textContent = opts.progressText;
				return opts.run().catch(function (err) {
					desc.className = 'rpub-swal-confirm-text';
					desc.textContent = opts.text;
					Swal.showValidationMessage(err.message || i18n.requestFailed || 'Something went wrong.');
					return false;
				});
			}
		}).then(function (res) {
			if (res.isConfirmed && res.value) {
				opts.onSuccess(res.value);
			}
		});
	}

	function showDonePopup(title, text) {
		if (!hasSwal()) {
			return;
		}
		Swal.fire({
			icon: 'success',
			title: title,
			text: text,
			confirmButtonText: i18n.ok || 'OK',
			confirmButtonColor: '#4f46e5',
			timer: 2600,
			timerProgressBar: true,
			customClass: { popup: 'rpub-swal-popup' }
		});
	}

	function requestGenerateKey() {
		var checkedTypes = getCheckedPostTypes();
		var params = {
			author_id: authorSelect ? authorSelect.value : '0'
		};
		if (checkedTypes.length) {
			params['allowed_post_types[]'] = checkedTypes;
			params.post_type = postTypeSelect && postTypeSelect.value ? postTypeSelect.value : checkedTypes[0];
		}
		return postAjax('rpub_generate_key', params).then(function (data) {
			updateHeroAndKeyUi(data);
			return data;
		});
	}

	function runGenerateKeyDirect() {
		var orig = generateBtn ? generateBtn.innerHTML : '';
		setBtnLoading(generateBtn, true, i18n.generating || 'Generating...');

		if (hasSwal()) {
			var status = document.createElement('p');
			status.className = 'rpub-swal-progress-text';
			status.textContent = i18n.generatingKeyText || 'Creating a new 192-bit API key and storing its SHA-256 hash...';

			Swal.fire({
				title: i18n.generatingKeyTitle || 'Generating API Key...',
				html: status,
				allowOutsideClick: false,
				allowEscapeKey: false,
				showConfirmButton: false,
				customClass: { popup: 'rpub-swal-popup' },
				didOpen: function () {
					Swal.showLoading();
				}
			});
		}

		requestGenerateKey().then(function (data) {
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
				runGenerateKeyDirect();
				return;
			}
			confirmWithProgress({
				title: i18n.rotateConfirmTitle || 'Rotate API Key?',
				text: i18n.rotateConfirmText || 'Generating a new key immediately deletes and invalidates the previous key. Any connected tool using the old key will stop working.',
				progressText: i18n.rotateProgressText || 'Invalidating previous key and generating a new secure API key...',
				confirmText: i18n.rotateConfirmBtn || 'Yes, generate new key',
				confirmColor: '#4f46e5',
				run: requestGenerateKey,
				fallbackRun: runGenerateKeyDirect,
				onSuccess: function (data) {
					showGeneratedKeyModal(data.key, data.api_base);
				}
			});
		});
	}

	function requestRevokeKey() {
		return postAjax('rpub_revoke_key', {}).then(function (data) {
			updateHeroAndKeyUi(data);
			return data;
		});
	}

	function runRevokeKeyFallback() {
		var orig = revokeBtn ? revokeBtn.innerHTML : '';
		setBtnLoading(revokeBtn, true, i18n.revoking || 'Deleting...');

		requestRevokeKey().then(function (data) {
			showToast('info', data.message || i18n.revoked || 'Previous API key deleted.');
		}).catch(function (err) {
			showError(err.message);
		}).finally(function () {
			setBtnLoading(revokeBtn, false, '', orig);
		});
	}

	if (revokeBtn) {
		revokeBtn.addEventListener('click', function () {
			confirmWithProgress({
				title: i18n.revokeConfirmTitle || 'Delete API Key?',
				text: i18n.revokeConfirmText || 'This permanently deletes the existing API key and stops all API access immediately.',
				progressText: i18n.revokeProgressText || 'Deleting API key hash and stopping API access...',
				confirmText: i18n.revokeConfirmBtn || 'Yes, delete key',
				confirmColor: '#dc2626',
				run: requestRevokeKey,
				fallbackRun: runRevokeKeyFallback,
				onSuccess: function (data) {
					showDonePopup(
						i18n.revokeDoneTitle || 'API Key Deleted',
						data.message || i18n.revokeDoneText || 'The previous API key has been permanently deleted and API access is now stopped.'
					);
				}
			});
		});
	}

	function requestClearLog() {
		return postAjax('rpub_clear_log', {}).then(function (data) {
			renderLogRows([]);
			return data;
		});
	}

	function runClearLogFallback() {
		var orig = clearLogBtn ? clearLogBtn.innerHTML : '';
		setBtnLoading(clearLogBtn, true, i18n.clearingLog || 'Clearing...');

		requestClearLog().then(function (data) {
			showToast('success', data.message || i18n.logCleared || 'Activity log cleared.');
		}).catch(function (err) {
			showError(err.message);
		}).finally(function () {
			setBtnLoading(clearLogBtn, false, '', orig);
		});
	}

	if (logToolbar) {
		logToolbar.querySelectorAll('.rpub-filter-pill').forEach(function (btn) {
			btn.addEventListener('click', function () {
				activeLogFilter = btn.dataset.filter || 'all';
				logToolbar.querySelectorAll('.rpub-filter-pill').forEach(function (other) {
					other.classList.toggle('rpub-filter-pill--active', other === btn);
				});
				applyLogFilters();
			});
		});
	}

	if (logSearch) {
		logSearch.addEventListener('input', applyLogFilters);
	}

	if (clearLogBtn) {
		clearLogBtn.addEventListener('click', function () {
			confirmWithProgress({
				title: i18n.clearLogConfirmTitle || 'Clear Activity Log?',
				text: i18n.clearLogConfirmText || 'This removes the stored recent API activity history from this page.',
				progressText: i18n.clearLogProgressText || 'Clearing stored API activity log...',
				confirmText: i18n.clearLogConfirmBtn || 'Yes, clear log',
				confirmColor: '#dc2626',
				run: requestClearLog,
				fallbackRun: runClearLogFallback,
				onSuccess: function (data) {
					showDonePopup(
						i18n.clearLogDoneTitle || 'Activity Log Cleared',
						data.message || i18n.clearLogDoneText || 'Recent API activity history has been cleared.'
					);
				}
			});
		});
	}

	function requestResetRateLimit() {
		return postAjax('rpub_reset_rate_limit', {}).then(function (data) {
			updateHeroAndKeyUi(data);
			return data;
		});
	}

	function runResetLimitFallback() {
		var orig = resetLimitBtn ? resetLimitBtn.innerHTML : '';
		setBtnLoading(resetLimitBtn, true, i18n.resettingLimit || 'Resetting...');

		requestResetRateLimit().then(function (data) {
			showToast('success', data.message || i18n.limitReset || 'Hourly API request counter reset to 0.');
		}).catch(function (err) {
			showError(err.message);
		}).finally(function () {
			setBtnLoading(resetLimitBtn, false, '', orig);
		});
	}

	if (resetLimitForm) {
		resetLimitForm.addEventListener('submit', function (e) {
			e.preventDefault();
			confirmWithProgress({
				title: i18n.resetLimitConfirmTitle || 'Reset Hourly Counter?',
				text: i18n.resetLimitConfirmText || 'This resets the active API key request count for the current UTC hour back to 0. Per-IP failed-login locks are not affected.',
				progressText: i18n.resetLimitProgressText || 'Resetting current-hour API request counter...',
				confirmText: i18n.resetLimitConfirmBtn || 'Yes, reset counter',
				confirmColor: '#4f46e5',
				run: requestResetRateLimit,
				fallbackRun: runResetLimitFallback,
				onSuccess: function (data) {
					showDonePopup(
						i18n.resetLimitDoneTitle || 'Hourly Counter Reset',
						data.message || i18n.resetLimitDoneText || 'The current UTC hour request counter is now 0.'
					);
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

	document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var targetId = btn.dataset.copyTarget || '';
			var targetEl = targetId ? document.getElementById(targetId) : null;
			if (!targetEl) {
				return;
			}
			var value = (targetEl.tagName === 'INPUT' || targetEl.tagName === 'TEXTAREA') ? targetEl.value : targetEl.textContent;
			copyText(value || '').then(function () {
				var msg = i18n.snippetCopied || 'Copied to clipboard.';
				if (targetId === 'rpub-docs-api-base') {
					msg = i18n.baseCopied || 'API base URL copied.';
				} else if (targetId === 'rpub-public-docs-url-input') {
					msg = i18n.linkCopied || 'Public API Docs link copied.';
				}
				showToast('success', msg);
			}).catch(function () {
				if (typeof targetEl.select === 'function') {
					targetEl.select();
				}
			});
		});
	});
})();
