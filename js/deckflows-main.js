/**
 * Deck Flows — rule management UI.
 * No build step required; uses the OC global provided by the Nextcloud server.
 *
 * i18n: source language is English. Translations for the current user's
 * language are injected into window.DECKFLOWS.translations by the app template
 * (see templates/main.php + PageController::loadTranslations()).
 */
(function () {
	'use strict';

	const appEl = document.getElementById('deckflows-app');
	if (!appEl) {
		return;
	}
	const isAdmin = appEl.dataset.admin === '1';

	/* ---------------- i18n ---------------- */

	/**
	 * Translate a source string. Supports %name placeholders:
	 * t('Board #%board', { board: 42 })
	 */
	const t = (key, params) => {
		const strings = (window.DECKFLOWS && window.DECKFLOWS.translations) || {};
		let s = strings[key] || key;
		if (params) {
			Object.keys(params).forEach((name) => {
				s = s.split('%' + name).join(String(params[name]));
			});
		}
		return s;
	};

	const TRIGGER_TEXTS = {
		card_done: 'When a card is marked done',
		card_undone: 'When a card is un-marked done',
		card_created: 'When a new card is created',
		card_moved: 'When a card is moved to another stack',
		card_archived: 'When a card is archived',
		card_unarchived: 'When a card is un-archived',
		card_updated: 'When a card is updated (any change)',
		time_elapsed: 'When a number of days has passed since a card date (checked hourly)',
	};

	const ACTION_TEXTS = {
		move_to_stack: 'Move card to another stack/board',
		mark_done: 'Mark card as done',
		mark_undone: 'Remove the done marker',
		archive_card: 'Archive the card',
		unarchive_card: 'Un-archive the card',
		add_label: 'Add a label',
		remove_label: 'Remove a label',
		assign_user: 'Assign a user',
		unassign_user: 'Un-assign a user',
		notify: 'Send a notification',
		send_email: 'Send an email',
	};

	// option maps for the time-based trigger (time_elapsed)
	const TIME_FIELD_TEXTS = {
		done: 'the done date',
		due: 'the due date',
		start: 'the start date',
		created: 'the creation date',
		updated: 'the last update',
	};
	const TIME_DIR_TEXTS = { after: 'after', before: 'before' };
	const TIME_STATE_TEXTS = {
		any: 'any card state',
		done: 'only done cards',
		undone: 'only not-done cards',
	};
	const TIME_DEFAULTS = { timeField: 'done', timeDirection: 'after', timeDays: 7, doneState: 'any' };

	// compact labels for the rule list; the long sentences above are kept
	// for the rule builder where there is room to explain them
	const TIME_FIELD_SHORT = {
		done: 'done date',
		due: 'due date',
		start: 'start date',
		created: 'creation',
		updated: 'last update',
	};
	const TIME_STATE_SHORT = { any: 'any state', done: 'done only', undone: 'pending only' };

	const triggerLabel = (type) => t(TRIGGER_TEXTS[type] || type);
	const actionLabel = (type) => t(ACTION_TEXTS[type] || type);

	const state = {
		rules: [],
		boards: [],
		/** boardId -> {stacks, labels, users} */
		meta: {},
		draft: null,
		runs: null,
	};

	/* ---------------- helpers ---------------- */

	const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({
		'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
	}[c]));

	/** Table cells: short visible text, full text available on hover */
	const clamp = (s, max) => {
		const str = String(s ?? '');
		return str.length > max ? str.slice(0, max) + '…' : str;
	};
	const titleFor = (s) => ' title="' + esc(s) + '"';

	const url = (p) => (typeof OC !== 'undefined' && OC.generateUrl)
		? OC.generateUrl('/apps/deckflows' + p)
		: (OC.webroot || '') + '/index.php/apps/deckflows' + p;

	const deckUrl = (p) => (typeof OC !== 'undefined' && OC.generateUrl)
		? OC.generateUrl('/apps/deck/api/v1.0' + p)
		: (OC.webroot || '') + '/index.php/apps/deck/api/v1.0' + p;

	async function apiFetch(target, options = {}) {
		const headers = { Accept: 'application/json' };
		if (typeof OC !== 'undefined' && OC.requestToken) {
			headers.requesttoken = OC.requestToken;
		}
		if (options.body !== undefined) {
			headers['Content-Type'] = 'application/json';
			options.body = JSON.stringify(options.body);
		}
		const res = await fetch(target, Object.assign({ credentials: 'same-origin' }, options, { headers }));
		let data = null;
		try {
			data = await res.json();
		} catch (e) { /* empty response */ }
		if (!res.ok) {
			const msg = (data && data.message) ? data.message : t('Server error (%status)', { status: res.status });
			const err = new Error(msg);
			err.status = res.status;
			throw err;
		}
		return data;
	}

	const api = {
		listRules: () => apiFetch(url('/api/v1/rules')),
		createRule: (d) => apiFetch(url('/api/v1/rules'), { method: 'POST', body: d }),
		updateRule: (id, d) => apiFetch(url('/api/v1/rules/' + id), { method: 'PUT', body: d }),
		deleteRule: (id) => apiFetch(url('/api/v1/rules/' + id), { method: 'DELETE' }),
		runAll: (id) => apiFetch(url('/api/v1/rules/' + id + '/run-all'), { method: 'POST' }),
		runs: (ruleId) => apiFetch(url('/api/v1/runs?ruleId=' + ruleId + '&limit=50')),
		deckBoards: () => apiFetch(deckUrl('/boards')),
		deckStacks: (boardId) => apiFetch(deckUrl('/boards/' + boardId + '/stacks')),
		deckLabels: (boardId) => apiFetch(deckUrl('/boards/' + boardId + '/labels')),
		boardUsers: (boardId) => apiFetch(url('/api/v1/boards/' + boardId + '/users')),
		searchUsers: (term) => apiFetch(url('/api/v1/users?search=' + encodeURIComponent(term))),
	};

	function toast(message, isError) {
		let el = document.getElementById('df-toast');
		if (!el) {
			el = document.createElement('div');
			el.id = 'df-toast';
			document.body.appendChild(el);
		}
		el.textContent = message;
		el.className = 'df-toast' + (isError ? ' df-toast-error' : ' df-toast-ok') + ' df-toast-visible';
		clearTimeout(el._timer);
		el._timer = setTimeout(() => { el.className = 'df-toast'; }, 4000);
	}

	function errToast(e) {
		toast(e && e.message ? e.message : t('Unexpected error'), true);
	}

	/* ---------------- data loading ---------------- */

	function boardTitle(boardId) {
		if (boardId === 0) {
			return t('All boards');
		}
		const b = state.boards.find((x) => x.id === boardId);
		return b ? b.title : t('Board #%board', { board: boardId });
	}

	async function ensureMeta(boardId) {
		if (!boardId || state.meta[boardId]) {
			return state.meta[boardId] || {};
		}
		const meta = {};
		try {
			const stacks = await api.deckStacks(boardId);
			meta.stacks = (Array.isArray(stacks) ? stacks : Object.values(stacks || {}))
				.filter((s) => !s.deletedAt);
		} catch (e) { meta.stacks = []; }
		try {
			const labels = await api.deckLabels(boardId);
			meta.labels = (Array.isArray(labels) ? labels : Object.values(labels || {}));
		} catch (e) { meta.labels = []; }
		state.meta[boardId] = meta;
		return meta;
	}

	async function ensureUsers(boardId) {
		const meta = await ensureMeta(boardId);
		if (meta.users) {
			return meta.users;
		}
		let users = [];
		try {
			const map = await api.boardUsers(boardId);
			users = Object.entries(map || {}).map(([id, name]) => ({ id, name: String(name || id) }));
		} catch (e) { users = []; }
		meta.users = users;
		return users;
	}

	function stackTitle(boardId, stackId) {
		const meta = state.meta[boardId];
		const s = meta && meta.stacks ? meta.stacks.find((x) => x.id === stackId) : null;
		return s ? s.title : t('Stack #%stack', { stack: stackId });
	}

	function findStackAnywhere(stackId) {
		for (const b of state.boards) {
			const meta = state.meta[b.id];
			if (meta && meta.stacks) {
				const s = meta.stacks.find((x) => x.id === stackId);
				if (s) {
					return { boardId: b.id, title: b.title + ' → ' + s.title };
				}
			}
		}
		return null;
	}

	/* ---------------- summaries ---------------- */

	function ruleTriggerSummary(rule) {
		let text = triggerLabel(rule.triggerType);
		const parts = [];
		const cfg = rule.triggerConfig || {};
		if (rule.triggerType === 'time_elapsed') {
			// compact form for the list ("7d after creation (pending only)");
			// the builder still uses the full explanatory sentence
			const days = cfg.timeDays ?? TIME_DEFAULTS.timeDays;
			const fieldKey = cfg.timeField in TIME_FIELD_SHORT ? cfg.timeField : 'done';
			const dirKey = cfg.timeDirection === 'before' ? 'before' : 'after';
			const stateKey = cfg.doneState in TIME_STATE_SHORT ? cfg.doneState : 'any';
			text = t('%daysd %dir %field (%state)', {
				days,
				dir: t(dirKey),
				field: t(TIME_FIELD_SHORT[fieldKey]),
				state: t(TIME_STATE_SHORT[stateKey]),
			});
		}
		(cfg.stackIds || []).forEach((sid) => parts.push(t('stack: %stack', { stack: stackTitle(rule.boardId, sid) })));
		(cfg.labelIds || []).forEach((lid) => {
			const meta = state.meta[rule.boardId];
			const l = meta && meta.labels ? meta.labels.find((x) => x.id === lid) : null;
			parts.push(t('label: %label', { label: l ? l.title : '#' + lid }));
		});
		if (cfg.titleContains) {
			parts.push(t('title contains "%text"', { text: cfg.titleContains }));
		}
		if (cfg.assignedTo) {
			parts.push(t('assigned to: %user', { user: cfg.assignedTo }));
		}
		if (parts.length) {
			text += ' (' + parts.join(', ') + ')';
		}
		return text;
	}

	function ruleActionSummary(rule) {
		return (rule.actions || []).map((a) => {
			switch (a.type) {
			case 'move_to_stack': {
				const found = findStackAnywhere(a.stackId);
				return actionLabel('move_to_stack') + ' → ' + (found ? found.title : t('Stack #%stack', { stack: a.stackId }));
			}
			case 'add_label':
			case 'remove_label': {
				const meta = state.meta[rule.boardId];
				const l = meta && meta.labels ? meta.labels.find((x) => x.id === a.labelId) : null;
				return actionLabel(a.type) + ': ' + (l ? l.title : '#' + a.labelId);
			}
			case 'assign_user':
			case 'unassign_user':
				return actionLabel(a.type) + ': ' + a.userId;
			case 'notify':
			case 'send_email':
				return actionLabel(a.type) + ': ' + (a.users || []).join(', ');
			default:
				return actionLabel(a.type);
			}
		});
	}

	/** Bulk-load the board/stack/label data the rules need for rendering */
	async function preloadRuleMeta(rules) {
		const boardIds = new Set();
		rules.forEach((r) => {
			if (r.boardId) {
				boardIds.add(r.boardId);
			}
			(r.actions || []).forEach((a) => {
				if (a.type === 'move_to_stack') {
					// find the board of the target stack (known ones first, otherwise try all)
					const found = findStackAnywhere(a.stackId);
					if (!found) {
						state.boards.forEach((b) => boardIds.add(b.id));
					}
				}
			});
		});
		await Promise.all([...boardIds].map((id) => ensureMeta(id).catch(() => null)));
	}

	/* ---------------- main list rendering ---------------- */

	function renderRules() {
		const wrap = document.getElementById('df-content');
		if (!wrap) {
			return;
		}
		if (!state.rules.length) {
			wrap.innerHTML = '<div class="df-empty">'
				+ '<p>' + esc(t('No rules defined yet.')) + '</p>'
				+ '<p class="df-hint">' + esc(t('Example: "When a card on the Projects board is marked DONE, move it to the Completed board."')) + '</p>'
				+ '</div>';
			return;
		}

		let html = '<table class="df-table df-rules-table"><thead><tr>'
			+ '<th title="' + esc(t('Enabled')) + '">' + esc(t('Active')) + '</th><th>' + esc(t('Rule name')) + '</th><th>' + esc(t('Source board')) + '</th>'
			+ '<th>' + esc(t('When…')) + '</th><th>' + esc(t('Then…')) + '</th><th></th></tr></thead><tbody>';

		state.rules.forEach((r) => {
			const when = ruleTriggerSummary(r);
			const actions = ruleActionSummary(r);
			html += '<tr data-id="' + r.id + '">'
				+ '<td><input type="checkbox" class="df-toggle" ' + (r.enabled ? 'checked' : '') + ' title="' + esc(t('Enabled/disabled')) + '"></td>'
				+ '<td class="df-title-cell">' + esc(r.title)
				+ (r.creator && !isAdmin ? '' : ('<div class="df-sub">' + esc(t('owner: %owner', { owner: r.creator })) + '</div>'))
				+ '<button class="button df-btn-runall" title="' + esc(t('Apply this rule to all existing cards now')) + '">' + esc(t('Run on all')) + '</button>'
				+ '</td>'
				+ '<td' + titleFor(boardTitle(r.boardId)) + '>' + esc(clamp(boardTitle(r.boardId), 40)) + '</td>'
				+ '<td' + titleFor(when) + '>' + esc(clamp(when, 100)) + '</td>'
				+ '<td><ul class="df-actions-list">'
				+ actions.map((x) => '<li' + titleFor(x) + '>' + esc(clamp(x, 80)) + '</li>').join('')
				+ '</ul></td>'
				+ '<td class="df-row-actions">'
				+ '<button class="button primary df-btn-edit">' + esc(t('Edit')) + '</button> '
				+ '<button class="button df-btn-history">' + esc(t('History')) + '</button> '
				+ '<button class="button danger df-btn-delete">' + esc(t('Delete')) + '</button>'
				+ '</td></tr>';
		});
		html += '</tbody></table>';
		html += '<div class="df-about">'
			+ '<span class="df-about-mark">⚡</span>'
			+ '<div><strong>' + esc(t('Deck Flows')) + '</strong> — '
			+ esc(t('Deck, but with a little less clicking.')) + '<br>'
			+ '<small>' + esc(t('Rules run when cards change, and time rules check on their own. Sit back, the cards will find their way.')) + '</small>'
			+ '</div></div>';
		wrap.innerHTML = html;

		wrap.querySelectorAll('tr[data-id]').forEach((tr) => {
			const id = parseInt(tr.dataset.id, 10);
			const rule = state.rules.find((x) => x.id === id);
			tr.querySelector('.df-toggle').addEventListener('change', async (ev) => {
				try {
					await api.updateRule(id, rulePayload(rule, ev.target.checked));
					rule.enabled = ev.target.checked;
					toast(rule.enabled ? t('Rule enabled') : t('Rule disabled'));
				} catch (e) {
					errToast(e);
					ev.target.checked = rule.enabled;
				}
			});
			tr.querySelector('.df-btn-edit').addEventListener('click', () => openBuilder(rule));
			tr.querySelector('.df-btn-runall').addEventListener('click', async (ev) => {
				if (!confirm(t('Apply this rule to all existing cards now? Cards that already ran will be skipped.'))) {
					return;
				}
				ev.target.disabled = true;
				try {
					const res = await api.runAll(id);
					let msg = t('Applied to %count card(s)', { count: res.applied });
					if (res.skipped) { msg += ' · ' + t('%count skipped', { count: res.skipped }); }
					if (res.truncated) { msg += ' · ' + t('Only the first %count cards per board were checked', { count: 500 }); }
					toast(msg);
				} catch (e) {
					errToast(e);
				} finally {
					ev.target.disabled = false;
				}
			});
			tr.querySelector('.df-btn-history').addEventListener('click', () => openHistory(rule));
			tr.querySelector('.df-btn-delete').addEventListener('click', async () => {
				if (!confirm(t('Delete the rule "%name"?', { name: rule.title }))) {
					return;
				}
				try {
					await api.deleteRule(id);
					state.rules = state.rules.filter((x) => x.id !== id);
					renderRules();
					toast(t('Rule deleted'));
				} catch (e) {
					errToast(e);
				}
			});
		});
	}

	function rulePayload(rule, enabled) {
		return {
			title: rule.title,
			boardId: rule.boardId,
			triggerType: rule.triggerType,
			triggerConfig: rule.triggerConfig,
			actions: rule.actions,
			enabled: enabled === undefined ? rule.enabled : !!enabled,
		};
	}

	/* ---------------- rule builder (dialog) ---------------- */

	function newDraft() {
		return {
			id: null,
			title: '',
			boardId: state.boards.length ? state.boards[0].id : 0,
			triggerType: 'card_done',
			triggerConfig: Object.assign({ stackIds: [], labelIds: [], titleContains: '', assignedTo: '' }, TIME_DEFAULTS),
			actions: [{ type: 'move_to_stack', destBoardId: null, stackId: null }],
			enabled: true,
		};
	}

	async function openBuilder(rule) {
		let draft;
		if (rule) {
			draft = {
				id: rule.id,
				title: rule.title,
				boardId: rule.boardId,
				triggerType: rule.triggerType,
				triggerConfig: Object.assign({ stackIds: [], labelIds: [], titleContains: '', assignedTo: '' }, TIME_DEFAULTS, rule.triggerConfig || {}),
				// guess the destination board for move actions
				actions: (rule.actions || []).map((a) => {
					const copy = Object.assign({}, a);
					if (a.type === 'move_to_stack') {
						const found = findStackAnywhere(a.stackId);
						copy.destBoardId = found ? found.boardId : (state.boards[0] ? state.boards[0].id : null);
					}
					return copy;
				}),
				enabled: rule.enabled,
			};
		} else {
			draft = newDraft();
		}
		state.draft = draft;
		if (draft.id && draft.actions.some((a) => a.type === 'move_to_stack')) {
			// load board metadata to resolve the destination board of the move actions
			await Promise.all(state.boards.map((b) => ensureMeta(b.id).catch(() => null)));
			draft.actions.forEach((a) => {
				if (a.type === 'move_to_stack') {
					const found = findStackAnywhere(a.stackId);
					if (found) {
						a.destBoardId = found.boardId;
					}
				}
			});
		}
		if (draft.boardId) {
			await ensureMeta(draft.boardId).catch(() => null);
		}
		renderBuilder();
		document.getElementById('df-rule-dialog').showModal();
	}

	function renderBuilder() {
		const d = state.draft;
		const dlg = document.getElementById('df-rule-dialog');
		const meta = d.boardId ? (state.meta[d.boardId] || {}) : {};

		let boardOptions = state.boards
			.map((b) => '<option value="' + b.id + '" ' + (b.id === d.boardId ? 'selected' : '') + '>' + esc(b.title) + '</option>')
			.join('');
		if (isAdmin) {
			boardOptions = '<option value="0" ' + (d.boardId === 0 ? 'selected' : '') + '>' + esc(t('All boards (global)')) + '</option>' + boardOptions;
		}

		let triggerOptions = Object.keys(TRIGGER_TEXTS)
			.filter((k) => d.boardId !== 0 || k !== 'time_elapsed')
			.map((k) => '<option value="' + k + '" ' + (k === d.triggerType ? 'selected' : '') + '>' + esc(triggerLabel(k)) + '</option>')
			.join('');

		let html = '<form id="df-rule-form"><h2>' + esc(d.id ? t('Edit rule') : t('New rule')) + '</h2>';

		html += '<label class="df-field"><span>' + esc(t('Rule name')) + '</span>'
			+ '<input type="text" id="df-f-title" maxlength="200" value="' + esc(d.title) + '" placeholder="' + esc(t('e.g. Move completed cards to the Completed board')) + '"></label>';

		html += '<label class="df-field"><span>' + esc(t('Source board')) + '</span>'
			+ '<select id="df-f-board">' + boardOptions + '</select></label>';

		html += '<div class="df-columns"><div class="df-section"><h3>' + esc(t('WHEN…')) + '</h3>'
			+ '<label class="df-field"><span>' + esc(t('Trigger')) + '</span><select id="df-f-trigger">' + triggerOptions + '</select></label>';

		if (d.triggerType === 'time_elapsed') {
			const tc = Object.assign({}, TIME_DEFAULTS, d.triggerConfig);
			html += '<div class="df-field"><span>' + esc(t('Time condition')) + '</span>'
				+ '<div class="df-timerow">'
				+ '<span>' + esc(t('When')) + '</span>'
				+ '<input type="number" id="df-f-timedays" min="0" max="3650" step="1" value="' + esc(String(tc.timeDays)) + '">'
				+ '<span>' + esc(t('day(s)')) + '</span>'
				+ '<select id="df-f-timedirection">'
				+ Object.keys(TIME_DIR_TEXTS).map((k) => '<option value="' + k + '" ' + (k === tc.timeDirection ? 'selected' : '') + '>' + esc(t(TIME_DIR_TEXTS[k])) + '</option>').join('')
				+ '</select>'
				+ '<select id="df-f-timefield">'
				+ Object.keys(TIME_FIELD_TEXTS).map((k) => '<option value="' + k + '" ' + (k === tc.timeField ? 'selected' : '') + '>' + esc(t(TIME_FIELD_TEXTS[k])) + '</option>').join('')
				+ '</select>'
				+ '</div></div>'
				+ '<label class="df-field"><span>' + esc(t('Card state')) + '</span>'
				+ '<select id="df-f-donestate">'
				+ Object.keys(TIME_STATE_TEXTS).map((k) => '<option value="' + k + '" ' + (k === tc.doneState ? 'selected' : '') + '>' + esc(t(TIME_STATE_TEXTS[k])) + '</option>').join('')
				+ '</select></label>'
				+ '<p class="df-hint">' + esc(t('Time rules are checked once an hour by a background job. Example: 7 day(s) after the done date → archive the card.')) + '</p>';
		}

		if (d.boardId) {
			const stacks = meta.stacks || [];
			const labels = meta.labels || [];
			if (stacks.length) {
				html += '<div class="df-field"><span>' + esc(t('Stack condition (card in one of these stacks; empty = all)')) + '</span>'
					+ '<div class="df-chips">'
					+ stacks.map((s) => '<label class="df-chip"><input type="checkbox" class="df-cfg-stack" value="' + s.id + '" '
						+ (d.triggerConfig.stackIds.includes(s.id) ? 'checked' : '') + '> ' + esc(s.title) + '</label>')
						.join('')
					+ '</div></div>';
			}
			if (labels.length) {
				html += '<div class="df-field"><span>' + esc(t('Label condition (card has all of these labels; empty = all cards)')) + '</span>'
					+ '<div class="df-chips">'
					+ labels.map((l) => '<label class="df-chip"><input type="checkbox" class="df-cfg-label" value="' + l.id + '" '
						+ (d.triggerConfig.labelIds.includes(l.id) ? 'checked' : '')
						+ ' style="accent-color:#' + esc(l.color || '000000') + '"> ' + esc(l.title) + '</label>')
						.join('')
					+ '</div></div>';
			}
		}

		html += '<label class="df-field"><span>' + esc(t('Text in title (optional)')) + '</span>'
			+ '<input type="text" id="df-f-titlecontains" maxlength="100" value="' + esc(d.triggerConfig.titleContains) + '" placeholder="' + esc(t('e.g. [bug]')) + '"></label>';

		html += '<div class="df-field"><span>' + esc(t('If the card is assigned to this user (optional)')) + '</span>'
			+ userSearchBoxHtml('df-f-assigned', d.triggerConfig.assignedTo ? [{ id: d.triggerConfig.assignedTo, name: d.triggerConfig.assignedTo }] : [], false)
			+ '</div>';

		html += '</div><div class="df-section"><h3>' + esc(t('THEN…')) + '</h3><div id="df-actions"></div>'
			+ '<button type="button" class="button" id="df-add-action">' + esc(t('+ Add action')) + '</button></div></div>';

		html += '<label class="df-chip"><input type="checkbox" id="df-f-enabled" ' + (d.enabled ? 'checked' : '') + '> ' + esc(t('Rule enabled')) + '</label>';

		html += '<div class="df-dialog-buttons">'
			+ '<button type="button" class="button" id="df-cancel">' + esc(t('Cancel')) + '</button>'
			+ '<button type="submit" class="button primary" id="df-save">' + esc(t('Save')) + '</button>'
			+ '</div></form>';

		dlg.innerHTML = html;
		renderActions();
		bindBuilder();
	}

	function userSearchBoxHtml(prefix, selected, multiple) {
		const chips = (selected || []).map((u) => '<span class="df-userchip" data-uid="' + esc(u.id) + '">'
			+ esc(u.name || u.id)
			+ (multiple ? ' <button type="button" class="df-chip-x" data-action="remove-user" data-uid="' + esc(u.id) + '">×</button>' : '')
			+ '</span>').join('');
		return '<div class="df-userpicker" data-prefix="' + prefix + '" data-multiple="' + (multiple ? '1' : '0') + '">'
			+ '<div class="df-selected">' + chips + '</div>'
			+ '<input type="search" class="df-user-search" placeholder="' + esc(t('Search user…')) + '" autocomplete="off">'
			+ '<div class="df-user-results"></div>'
			+ '</div>';
	}

	function renderActions() {
		const d = state.draft;
		const wrap = document.getElementById('df-actions');
		if (!wrap) {
			return;
		}
		let html = '';
		d.actions.forEach((a, i) => {
			html += '<div class="df-action-row" data-index="' + i + '">'
				+ '<select class="df-action-type">'
				+ Object.keys(ACTION_TEXTS).map((k) => '<option value="' + k + '" ' + (k === a.type ? 'selected' : '') + '>' + esc(actionLabel(k)) + '</option>').join('')
				+ '</select>';

			switch (a.type) {
			case 'move_to_stack': {
				const destBoardId = a.destBoardId || a.boardId || (state.boards[0] && state.boards[0].id);
				const meta = destBoardId ? (state.meta[destBoardId] || {}) : {};
				html += '<span class="df-action-params">'
					+ '<select class="df-dest-board">'
					+ state.boards.map((b) => '<option value="' + b.id + '" ' + (b.id === destBoardId ? 'selected' : '') + '>' + esc(b.title) + '</option>').join('')
					+ '</select> → <select class="df-dest-stack">'
					+ '<option value="">' + esc(t('— select stack —')) + '</option>'
					+ (meta.stacks || []).map((s) => '<option value="' + s.id + '" ' + (s.id === a.stackId ? 'selected' : '') + '>' + esc(s.title) + '</option>').join('')
					+ '</select></span>';
				break;
			}
			case 'add_label':
			case 'remove_label': {
				const meta = state.draft.boardId ? (state.meta[state.draft.boardId] || {}) : {};
				html += '<span class="df-action-params"><select class="df-action-label"><option value="">' + esc(t('— select label —')) + '</option>'
					+ (meta.labels || []).map((l) => '<option value="' + l.id + '" ' + (l.id === a.labelId ? 'selected' : '') + '>' + esc(l.title) + '</option>').join('')
					+ '</select></span>';
				break;
			}
			case 'assign_user':
			case 'unassign_user':
				html += '<span class="df-action-params">'
					+ userSearchBoxHtml('action-user-' + i, a.userId ? [{ id: a.userId, name: a.userName || a.userId }] : [], false)
					+ '</span>';
				break;
			case 'notify':
			case 'send_email':
				html += '<span class="df-action-params">'
					+ userSearchBoxHtml('action-notify-' + i, (a.users || []).map((u) => ({ id: u, name: u })), true)
					+ '</span>';
				break;
			}

			html += '<button type="button" class="button danger df-action-remove" title="' + esc(t('Remove action')) + '">✕</button></div>';
		});
		wrap.innerHTML = html;

		// event binding
		wrap.querySelectorAll('.df-action-row').forEach((row) => {
			const i = parseInt(row.dataset.index, 10);
			const a = d.actions[i];

			row.querySelector('.df-action-type').addEventListener('change', (ev) => {
				a.type = ev.target.value;
				delete a.stackId; delete a.destBoardId; delete a.labelId; delete a.userId; delete a.users;
				if (a.type === 'notify' || a.type === 'send_email') { a.users = []; }
				if (a.type === 'move_to_stack') { a.destBoardId = state.boards[0] ? state.boards[0].id : null; }
				renderActions();
			});
			row.querySelector('.df-action-remove').addEventListener('click', () => {
				if (d.actions.length === 1) {
					toast(t('The rule must contain at least one action'), true);
					return;
				}
				d.actions.splice(i, 1);
				renderActions();
			});

			const destBoard = row.querySelector('.df-dest-board');
			if (destBoard) {
				destBoard.addEventListener('change', async (ev) => {
					a.destBoardId = parseInt(ev.target.value, 10);
					a.stackId = null;
					await ensureMeta(a.destBoardId).catch(() => null);
					renderActions();
				});
				const destStack = row.querySelector('.df-dest-stack');
				if (destStack && a.destBoardId && !(state.meta[a.destBoardId] || {}).stacks) {
					ensureMeta(a.destBoardId).then(() => renderActions()).catch(() => null);
				}
				if (destStack) {
					destStack.addEventListener('change', (ev) => { a.stackId = parseInt(ev.target.value, 10) || null; });
				}
			}

			const labelSel = row.querySelector('.df-action-label');
			if (labelSel) {
				labelSel.addEventListener('change', (ev) => { a.labelId = parseInt(ev.target.value, 10) || null; });
			}

			bindUserPicker(row, a);
		});
	}

	function bindUserPicker(scope, action) {
		scope.querySelectorAll('.df-userpicker').forEach((picker) => {
			const multiple = picker.dataset.multiple === '1';
			const searchInput = picker.querySelector('.df-user-search');
			const results = picker.querySelector('.df-user-results');

			const getSelected = () => {
				if (multiple) { return (action.users || []).slice(); }
				return action.userId ? [action.userId] : [];
			};
			const setSelected = (uids) => {
				if (multiple) { action.users = uids; } else { action.userId = uids[0] || null; }
				renderSelected();
			};
			const renderSelected = () => {
				const sel = picker.querySelector('.df-selected');
				sel.innerHTML = getSelected().map((uid) => '<span class="df-userchip">' + esc(uid)
					+ (multiple ? ' <button type="button" class="df-chip-x" data-remove="' + esc(uid) + '">×</button>' : '')
					+ '</span>').join('');
				sel.querySelectorAll('[data-remove]').forEach((btn) => {
					btn.addEventListener('click', () => setSelected(getSelected().filter((u) => u !== btn.dataset.remove)));
				});
			};

			let timer = null;
			searchInput.addEventListener('input', () => {
				clearTimeout(timer);
				timer = setTimeout(async () => {
					const term = searchInput.value.trim();
					if (term.length < 2) {
						results.innerHTML = '';
						return;
					}
					try {
						const users = await api.searchUsers(term);
						results.innerHTML = (users || []).map((u) => '<button type="button" class="df-user-option" data-uid="' + esc(u.id) + '">'
							+ esc(u.name) + ' <span>(' + esc(u.id) + ')</span></button>').join('')
							|| '<div class="df-hint">' + esc(t('No users found')) + '</div>';
						results.querySelectorAll('.df-user-option').forEach((btn) => {
							btn.addEventListener('click', () => {
								const uid = btn.dataset.uid;
								const cur = getSelected();
								setSelected(multiple ? Array.from(new Set(cur.concat([uid]))) : [uid]);
								results.innerHTML = '';
								searchInput.value = '';
							});
						});
					} catch (e) {
						results.innerHTML = '<div class="df-hint">' + esc(t('Search failed')) + '</div>';
					}
				}, 300);
			});

			renderSelected();
		});
	}

	function bindBuilder() {
		const d = state.draft;
		const $ = (sel) => document.querySelector(sel);

		$('#df-f-title').addEventListener('input', (ev) => { d.title = ev.target.value; });
		$('#df-f-titlecontains').addEventListener('input', (ev) => { d.triggerConfig.titleContains = ev.target.value; });
		$('#df-f-enabled').addEventListener('change', (ev) => { d.enabled = ev.target.checked; });

		$('#df-f-board').addEventListener('change', async (ev) => {
			d.boardId = parseInt(ev.target.value, 10);
			d.triggerConfig.stackIds = [];
			d.triggerConfig.labelIds = [];
			if (!d.boardId && d.triggerType === 'time_elapsed') {
				// time-based rules need a specific board
				d.triggerType = 'card_done';
			}
			if (d.boardId) {
				await ensureMeta(d.boardId).catch(() => null);
			}
			renderBuilder();
		});

		$('#df-f-trigger').addEventListener('change', (ev) => {
			d.triggerType = ev.target.value;
			renderBuilder();
		});

		// time-based trigger settings
		const timeDaysInput = document.getElementById('df-f-timedays');
		if (timeDaysInput) {
			timeDaysInput.addEventListener('input', (ev) => {
				d.triggerConfig.timeDays = Math.min(3650, Math.max(0, parseInt(ev.target.value, 10) || 0));
			});
		}
		const timeDirSel = document.getElementById('df-f-timedirection');
		if (timeDirSel) {
			timeDirSel.addEventListener('change', (ev) => { d.triggerConfig.timeDirection = ev.target.value; });
		}
		const timeFieldSel = document.getElementById('df-f-timefield');
		if (timeFieldSel) {
			timeFieldSel.addEventListener('change', (ev) => { d.triggerConfig.timeField = ev.target.value; });
		}
		const doneStateSel = document.getElementById('df-f-donestate');
		if (doneStateSel) {
			doneStateSel.addEventListener('change', (ev) => { d.triggerConfig.doneState = ev.target.value; });
		}

		document.querySelectorAll('.df-cfg-stack').forEach((cb) => {
			cb.addEventListener('change', () => {
				const v = parseInt(cb.value, 10);
				const list = d.triggerConfig.stackIds;
				const idx = list.indexOf(v);
				if (cb.checked && idx === -1) { list.push(v); }
				if (!cb.checked && idx !== -1) { list.splice(idx, 1); }
			});
		});
		document.querySelectorAll('.df-cfg-label').forEach((cb) => {
			cb.addEventListener('change', () => {
				const v = parseInt(cb.value, 10);
				const list = d.triggerConfig.labelIds;
				const idx = list.indexOf(v);
				if (cb.checked && idx === -1) { list.push(v); }
				if (!cb.checked && idx !== -1) { list.splice(idx, 1); }
			});
		});

		// "assigned to" picker (single)
		const assignedPicker = document.querySelector('#df-f-assigned, .df-userpicker[data-prefix="df-f-assigned"]');
		if (assignedPicker) {
			const holder = { userId: d.triggerConfig.assignedTo || null };
			bindUserPicker({ querySelectorAll: () => [assignedPicker] }, holder);
			assignedPicker.addEventListener('click', () => { /* noop */ });
			// read back when saving
			assignedPicker._holder = holder;
		}

		$('#df-add-action').addEventListener('click', () => {
			d.actions.push({ type: 'move_to_stack', destBoardId: state.boards[0] ? state.boards[0].id : null, stackId: null });
			renderActions();
		});

		$('#df-cancel').addEventListener('click', () => {
			document.getElementById('df-rule-dialog').close();
		});

		document.getElementById('df-rule-form').addEventListener('submit', async (ev) => {
			ev.preventDefault();
			if (assignedPicker && assignedPicker._holder) {
				d.triggerConfig.assignedTo = assignedPicker._holder.userId || '';
			}

			let payload;
			try {
				if (!d.title.trim()) {
					throw new Error(t('Rule name is required'));
				}
				const cleanActions = d.actions.map((a) => {
					if (a.type === 'move_to_stack') {
						if (!a.stackId) { throw new Error(t('Select a destination stack for the move action')); }
						return { type: a.type, stackId: a.stackId };
					}
					if (a.type === 'add_label' || a.type === 'remove_label') {
						if (!a.labelId) { throw new Error(t('Select a label for the label action')); }
						return { type: a.type, labelId: a.labelId };
					}
					if (a.type === 'assign_user' || a.type === 'unassign_user') {
						if (!a.userId) { throw new Error(t('Select a user for the user action')); }
						return { type: a.type, userId: a.userId };
					}
					if (a.type === 'notify' || a.type === 'send_email') {
						if (!a.users || !a.users.length) { throw new Error(t('Select at least one recipient for the notification')); }
						return { type: a.type, users: a.users };
					}
					return { type: a.type };
				});

				payload = {
					title: d.title.trim(),
					boardId: d.boardId,
					triggerType: d.triggerType,
					triggerConfig: Object.assign({
						stackIds: d.triggerConfig.stackIds,
						labelIds: d.triggerConfig.labelIds,
						titleContains: d.triggerConfig.titleContains.trim(),
						assignedTo: d.triggerConfig.assignedTo || '',
					}, TIME_DEFAULTS, {
						timeField: d.triggerConfig.timeField,
						timeDirection: d.triggerConfig.timeDirection,
						timeDays: d.triggerConfig.timeDays,
						doneState: d.triggerConfig.doneState,
					}),
					actions: cleanActions,
					enabled: d.enabled,
				};
			} catch (e) {
				toast(e.message || t('Please check the rule'), true);
				return;
			}

			try {
				const saved = d.id ? await api.updateRule(d.id, payload) : await api.createRule(payload);
				if (d.id) {
					const idx = state.rules.findIndex((x) => x.id === d.id);
					if (idx !== -1) { state.rules[idx] = saved; }
				} else {
					state.rules.push(saved);
				}
				document.getElementById('df-rule-dialog').close();
				await preloadRuleMeta(state.rules).catch(() => null);
				renderRules();
				toast(t('Rule saved'));
			} catch (e) {
				errToast(e);
			}
		});
	}

	/* ---------------- history ---------------- */

	function statusLabel(status) {
		if (status === 'ok') {
			return t('ok');
		}
		if (status === 'skipped') {
			return t('skipped');
		}
		if (status === 'error') {
			return t('error');
		}
		return status;
	}

	async function openHistory(rule) {
		const dlg = document.getElementById('df-runs-dialog');
		const title = t('Run history: %rule', { rule: rule.title });
		dlg.innerHTML = '<h2>' + esc(title) + '</h2><div class="df-loading">' + esc(t('Loading…')) + '</div>';
		dlg.showModal();
		try {
			const runs = await api.runs(rule.id);
			// Nextcloud's CSP blocks inline onclick attributes; use an id + listener instead
			const closeBtn = '<div class="df-dialog-buttons"><button type="button" class="button primary" id="df-runs-close">' + esc(t('Close')) + '</button></div>';
			if (!runs || !runs.length) {
				dlg.innerHTML = '<h2>' + esc(title) + '</h2><p class="df-hint">' + esc(t('This rule has not run yet.')) + '</p>' + closeBtn;
			} else {
				let html = '<h2>' + esc(title) + '</h2><table class="df-table df-runs-table"><thead><tr>'
					+ '<th>' + esc(t('Time')) + '</th><th>' + esc(t('Status')) + '</th><th>' + esc(t('Card')) + '</th><th>' + esc(t('Actor')) + '</th><th>' + esc(t('Result')) + '</th></tr></thead><tbody>';
				runs.forEach((run) => {
					const dt = new Date(run.createdAt * 1000);
					html += '<tr><td>' + dt.toLocaleString() + '</td>'
						+ '<td><span class="df-badge df-badge-' + esc(run.status) + '">' + esc(statusLabel(run.status)) + '</span></td>'
						+ '<td>#' + run.cardId + '</td>'
						+ '<td>' + esc(run.actor || '-') + '</td>'
						+ '<td' + titleFor(run.message) + '>' + esc(clamp(run.message, 120)) + '</td></tr>';
				});
				html += '</tbody></table>' + closeBtn;
				dlg.innerHTML = html;
			}
			const closeBtnEl = document.getElementById('df-runs-close');
			if (closeBtnEl) {
				closeBtnEl.addEventListener('click', () => dlg.close());
			}
		} catch (e) {
			errToast(e);
			dlg.close();
		}
	}

	/* ---------------- boot ---------------- */

	function renderShell() {
		appEl.innerHTML = '<div class="df-header">'
			+ '<div><h1>Deck Flows</h1>'
			+ '<p class="df-sub">' + esc(t('Workflow rules ("when this happens, do that") for your Deck cards.')) + '</p></div>'
			+ '<button class="button primary" id="df-new-rule">' + esc(t('+ New rule')) + '</button>'
			+ '</div>'
			+ '<div id="df-content"></div>'
			+ '<dialog id="df-rule-dialog" class="df-dialog"></dialog>'
			+ '<dialog id="df-runs-dialog" class="df-dialog"></dialog>';

		document.getElementById('df-new-rule').addEventListener('click', () => openBuilder(null));
	}

	async function boot() {
		renderShell();
		try {
			const [rules, boards] = await Promise.all([api.listRules(), api.deckBoards()]);
			state.rules = rules || [];
			state.boards = (boards || [])
				.filter((b) => !b.deletedAt && !b.archived)
				.sort((a, b) => (a.title || '').localeCompare(b.title || ''));
			await preloadRuleMeta(state.rules).catch(() => null);
			renderRules();
		} catch (e) {
			errToast(e);
			document.getElementById('df-content').innerHTML = '<div class="df-empty">' + esc(t('Could not load the rules. Make sure the Deck app is enabled.')) + '</div>';
		}
	}

	boot();
})();
