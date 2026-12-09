/**
 * Deck Flows — kural yönetimi arayüzü.
 * Build adımı gerektirmez; Nextcloud çekirdeğinin sağladığı OC globalini kullanır.
 */
(function () {
	'use strict';

	const appEl = document.getElementById('deckflows-app');
	if (!appEl) {
		return;
	}
	const isAdmin = appEl.dataset.admin === '1';

	const TRIGGERS = {
		card_done: 'Kart "tamamlandı" işaretlendiğinde',
		card_undone: 'Kartın tamamlanma işareti kaldırıldığında',
		card_created: 'Yeni kart oluşturulduğunda',
		card_moved: 'Kart başka bir listeye taşındığında',
		card_archived: 'Kart arşivlendiğinde',
		card_unarchived: 'Kart arşivden çıkarıldığında',
		card_updated: 'Kart güncellendiğinde (her değişiklik)',
	};

	const ACTIONS = {
		move_to_stack: 'Kartı başka listeye/boarda taşı',
		mark_done: 'Kartı "tamamlandı" işaretle',
		mark_undone: 'Tamamlanma işaretini kaldır',
		add_label: 'Etiket ekle',
		remove_label: 'Etiket kaldır',
		assign_user: 'Kullanıcı ata',
		unassign_user: 'Kullanıcının atamasını kaldır',
		notify: 'Bildirim gönder',
	};

	const state = {
		rules: [],
		boards: [],
		/** boardId -> {stacks, labels, users} */
		meta: {},
		draft: null,
		runs: null,
	};

	/* ---------------- yardımcılar ---------------- */

	const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({
		'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
	}[c]));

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
		} catch (e) { /* boş yanıt */ }
		if (!res.ok) {
			const msg = (data && data.message) ? data.message : ('Sunucu hatası (' + res.status + ')');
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
		runs: (ruleId) => apiFetch(url('/api/v1/runs?ruleId=' + ruleId + '&limit=50')),
		deckBoards: () => apiFetch(deckUrl('/boards')),
		deckStacks: (boardId) => apiFetch(deckUrl('/boards/' + boardId + '/stacks')),
		deckLabels: (boardId) => apiFetch(deckUrl('/boards/' + boardId + '/labels')),
		boardUsers: (boardId) => apiFetch(url('/api/v1/boards/' + boardId + '/users')),
		searchUsers: (term) => apiFetch(url('/api/v1/users?search=' + encodeURIComponent(term))),
	};

	function toast(message, isError) {
		let t = document.getElementById('df-toast');
		if (!t) {
			t = document.createElement('div');
			t.id = 'df-toast';
			document.body.appendChild(t);
		}
		t.textContent = message;
		t.className = 'df-toast' + (isError ? ' df-toast-error' : ' df-toast-ok') + ' df-toast-visible';
		clearTimeout(t._timer);
		t._timer = setTimeout(() => { t.className = 'df-toast'; }, 4000);
	}

	function errToast(e) {
		toast(e && e.message ? e.message : 'Beklenmeyen hata', true);
	}

	/* ---------------- veri yükleme ---------------- */

	function boardTitle(boardId) {
		if (boardId === 0) {
			return 'Tüm boardlar';
		}
		const b = state.boards.find((x) => x.id === boardId);
		return b ? b.title : ('Board #' + boardId);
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
		return s ? s.title : ('Liste #' + stackId);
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

	/* ---------------- özet metinler ---------------- */

	function ruleTriggerSummary(rule) {
		let text = TRIGGERS[rule.triggerType] || rule.triggerType;
		const parts = [];
		const cfg = rule.triggerConfig || {};
		(cfg.stackIds || []).forEach((sid) => parts.push('liste: ' + stackTitle(rule.boardId, sid)));
		(cfg.labelIds || []).forEach((lid) => {
			const meta = state.meta[rule.boardId];
			const l = meta && meta.labels ? meta.labels.find((x) => x.id === lid) : null;
			parts.push('etiket: ' + (l ? l.title : '#' + lid));
		});
		if (cfg.titleContains) {
			parts.push('başlıkta "' + cfg.titleContains + '" geçerse');
		}
		if (cfg.assignedTo) {
			parts.push('atanan: ' + cfg.assignedTo);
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
				return ACTIONS.move_to_stack + ' → ' + (found ? found.title : 'Liste #' + a.stackId);
			}
			case 'add_label':
			case 'remove_label': {
				const meta = state.meta[rule.boardId];
				const l = meta && meta.labels ? meta.labels.find((x) => x.id === a.labelId) : null;
				return ACTIONS[a.type] + ': ' + (l ? l.title : '#' + a.labelId);
			}
			case 'assign_user':
			case 'unassign_user':
				return ACTIONS[a.type] + ': ' + a.userId;
			case 'notify':
				return ACTIONS.notify + ': ' + (a.users || []).join(', ');
			default:
				return ACTIONS[a.type] || a.type;
			}
		});
	}

	/** Kuralların ihtiyaç duyduğu board/liste/etiket verilerini topluca yükle */
	async function preloadRuleMeta(rules) {
		const boardIds = new Set();
		rules.forEach((r) => {
			if (r.boardId) {
				boardIds.add(r.boardId);
			}
			(r.actions || []).forEach((a) => {
				if (a.type === 'move_to_stack') {
					// hedef stack'in board'unu bul (önce bilinenlerden, olmazsa hepsini dene)
					const found = findStackAnywhere(a.stackId);
					if (!found) {
						state.boards.forEach((b) => boardIds.add(b.id));
					}
				}
			});
		});
		await Promise.all([...boardIds].map((id) => ensureMeta(id).catch(() => null)));
	}

	/* ---------------- ana liste render ---------------- */

	function renderRules() {
		const wrap = document.getElementById('df-content');
		if (!wrap) {
			return;
		}
		if (!state.rules.length) {
			wrap.innerHTML = '<div class="df-empty">'
				+ '<p>Henüz tanımlı kural yok.</p>'
				+ '<p class="df-hint">Örnek: "Projeler board\'unda bir kart TAMAMLANDI olarak işaretlendiğinde, '
				+ 'kartı \'Tamamlanan\' board\'una taşı."</p>'
				+ '</div>';
			return;
		}

		let html = '<table class="df-table"><thead><tr>'
			+ '<th title="Etkin">Aktif</th><th>Kural adı</th><th>Kaynak board</th>'
			+ '<th>Ne olduğunda?</th><th>Ne olsun?</th><th></th></tr></thead><tbody>';

		state.rules.forEach((r) => {
			html += '<tr data-id="' + r.id + '">'
				+ '<td><input type="checkbox" class="df-toggle" ' + (r.enabled ? 'checked' : '') + ' title="Etkin/pasif"></td>'
				+ '<td class="df-title-cell">' + esc(r.title)
				+ (r.creator && !isAdmin ? '' : ('<div class="df-sub">sahip: ' + esc(r.creator) + '</div>'))
				+ '</td>'
				+ '<td>' + esc(boardTitle(r.boardId)) + '</td>'
				+ '<td>' + esc(ruleTriggerSummary(r)) + '</td>'
				+ '<td><ul class="df-actions-list">'
				+ ruleActionSummary(r).map((t) => '<li>' + esc(t) + '</li>').join('')
				+ '</ul></td>'
				+ '<td class="df-row-actions">'
				+ '<button class="button primary df-btn-edit">Düzenle</button> '
				+ '<button class="button df-btn-history">Geçmiş</button> '
				+ '<button class="button danger df-btn-delete">Sil</button>'
				+ '</td></tr>';
		});
		html += '</tbody></table>';
		wrap.innerHTML = html;

		wrap.querySelectorAll('tr[data-id]').forEach((tr) => {
			const id = parseInt(tr.dataset.id, 10);
			const rule = state.rules.find((x) => x.id === id);
			tr.querySelector('.df-toggle').addEventListener('change', async (ev) => {
				try {
					await api.updateRule(id, rulePayload(rule, ev.target.checked));
					rule.enabled = ev.target.checked;
					toast('Kural ' + (rule.enabled ? 'etkinleştirildi' : 'devre dışı bırakıldı'));
				} catch (e) {
					errToast(e);
					ev.target.checked = rule.enabled;
				}
			});
			tr.querySelector('.df-btn-edit').addEventListener('click', () => openBuilder(rule));
			tr.querySelector('.df-btn-history').addEventListener('click', () => openHistory(rule));
			tr.querySelector('.df-btn-delete').addEventListener('click', async () => {
				if (!confirm('"' + rule.title + '" kuralı silinsin mi?')) {
					return;
				}
				try {
					await api.deleteRule(id);
					state.rules = state.rules.filter((x) => x.id !== id);
					renderRules();
					toast('Kural silindi');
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

	/* ---------------- kural kurucusu (dialog) ---------------- */

	function newDraft() {
		return {
			id: null,
			title: '',
			boardId: state.boards.length ? state.boards[0].id : 0,
			triggerType: 'card_done',
			triggerConfig: { stackIds: [], labelIds: [], titleContains: '', assignedTo: '' },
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
				triggerConfig: Object.assign({ stackIds: [], labelIds: [], titleContains: '', assignedTo: '' }, rule.triggerConfig || {}),
				// move eylemleri için hedef board'u tahmin et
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
			// Taşıma eylemlerinin hedef board'unu çözmek için board meta verilerini yükle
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
			boardOptions = '<option value="0" ' + (d.boardId === 0 ? 'selected' : '') + '>Tüm boardlar (global)</option>' + boardOptions;
		}

		let triggerOptions = Object.entries(TRIGGERS)
			.map(([k, v]) => '<option value="' + k + '" ' + (k === d.triggerType ? 'selected' : '') + '>' + esc(v) + '</option>')
			.join('');

		let html = '<form id="df-rule-form"><h2>' + (d.id ? 'Kuralı düzenle' : 'Yeni kural') + '</h2>';

		html += '<label class="df-field"><span>Kural adı</span>'
			+ '<input type="text" id="df-f-title" maxlength="200" value="' + esc(d.title) + '" placeholder="örn. Tamamlananlar Tamamlanan boarduna taşınsın"></label>';

		html += '<label class="df-field"><span>Kaynak board</span>'
			+ '<select id="df-f-board">' + boardOptions + '</select></label>';

		html += '<div class="df-section"><h3>NE OLDUĞUNDA?</h3>'
			+ '<label class="df-field"><span>Tetikleyici</span><select id="df-f-trigger">' + triggerOptions + '</select></label>';

		if (d.boardId) {
			const stacks = meta.stacks || [];
			const labels = meta.labels || [];
			if (stacks.length) {
				html += '<div class="df-field"><span>Liste koşulu (kart bu listelerden birindeyse; boş = tümü)</span>'
					+ '<div class="df-chips">'
					+ stacks.map((s) => '<label class="df-chip"><input type="checkbox" class="df-cfg-stack" value="' + s.id + '" '
						+ (d.triggerConfig.stackIds.includes(s.id) ? 'checked' : '') + '> ' + esc(s.title) + '</label>')
						.join('')
					+ '</div></div>';
			}
			if (labels.length) {
				html += '<div class="df-field"><span>Etiket koşulu (kartta bu etiketlerin tümü varsa; boş = tüm kartlar)</span>'
					+ '<div class="df-chips">'
					+ labels.map((l) => '<label class="df-chip"><input type="checkbox" class="df-cfg-label" value="' + l.id + '" '
						+ (d.triggerConfig.labelIds.includes(l.id) ? 'checked' : '')
						+ ' style="accent-color:#' + esc(l.color || '000000') + '"> ' + esc(l.title) + '</label>')
						.join('')
					+ '</div></div>';
			}
		}

		html += '<label class="df-field"><span>Başlıkta geçen metin (isteğe bağlı)</span>'
			+ '<input type="text" id="df-f-titlecontains" maxlength="100" value="' + esc(d.triggerConfig.titleContains) + '" placeholder="örn. [hata]"></label>';

		html += '<div class="df-field"><span>Kart şu kullanıcıya atanmışsa (isteğe bağlı)</span>'
			+ userSearchBoxHtml('df-f-assigned', d.triggerConfig.assignedTo ? [{ id: d.triggerConfig.assignedTo, name: d.triggerConfig.assignedTo }] : [], false)
			+ '</div>';

		html += '</div><div class="df-section"><h3>NE OLSUN?</h3><div id="df-actions"></div>'
			+ '<button type="button" class="button" id="df-add-action">+ Eylem ekle</button></div>';

		html += '<label class="df-chip"><input type="checkbox" id="df-f-enabled" ' + (d.enabled ? 'checked' : '') + '> Kural etkin</label>';

		html += '<div class="df-dialog-buttons">'
			+ '<button type="button" class="button" id="df-cancel">Vazgeç</button>'
			+ '<button type="submit" class="button primary" id="df-save">Kaydet</button>'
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
			+ '<input type="search" class="df-user-search" placeholder="Kullanıcı ara…" autocomplete="off">'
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
				+ Object.entries(ACTIONS).map(([k, v]) => '<option value="' + k + '" ' + (k === a.type ? 'selected' : '') + '>' + esc(v) + '</option>').join('')
				+ '</select>';

			switch (a.type) {
			case 'move_to_stack': {
				const destBoardId = a.destBoardId || a.boardId || (state.boards[0] && state.boards[0].id);
				const meta = destBoardId ? (state.meta[destBoardId] || {}) : {};
				html += '<span class="df-action-params">'
					+ '<select class="df-dest-board">'
					+ state.boards.map((b) => '<option value="' + b.id + '" ' + (b.id === destBoardId ? 'selected' : '') + '>' + esc(b.title) + '</option>').join('')
					+ '</select> → <select class="df-dest-stack">'
					+ '<option value="">— liste seçin —</option>'
					+ (meta.stacks || []).map((s) => '<option value="' + s.id + '" ' + (s.id === a.stackId ? 'selected' : '') + '>' + esc(s.title) + '</option>').join('')
					+ '</select></span>';
				break;
			}
			case 'add_label':
			case 'remove_label': {
				const meta = state.draft.boardId ? (state.meta[state.draft.boardId] || {}) : {};
				html += '<span class="df-action-params"><select class="df-action-label"><option value="">— etiket seçin —</option>'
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
				html += '<span class="df-action-params">'
					+ userSearchBoxHtml('action-notify-' + i, (a.users || []).map((u) => ({ id: u, name: u })), true)
					+ '</span>';
				break;
			}

			html += '<button type="button" class="button danger df-action-remove" title="Eylemi kaldır">✕</button></div>';
		});
		wrap.innerHTML = html;

		// olay bağlama
		wrap.querySelectorAll('.df-action-row').forEach((row) => {
			const i = parseInt(row.dataset.index, 10);
			const a = d.actions[i];

			row.querySelector('.df-action-type').addEventListener('change', (ev) => {
				a.type = ev.target.value;
				delete a.stackId; delete a.destBoardId; delete a.labelId; delete a.userId; delete a.users;
				if (a.type === 'notify') { a.users = []; }
				if (a.type === 'move_to_stack') { a.destBoardId = state.boards[0] ? state.boards[0].id : null; }
				renderActions();
			});
			row.querySelector('.df-action-remove').addEventListener('click', () => {
				if (d.actions.length === 1) {
					toast('Kuralda en az bir eylem olmalı', true);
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
							|| '<div class="df-hint">kullanıcı bulunamadı</div>';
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
						results.innerHTML = '<div class="df-hint">arama başarısız</div>';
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
			if (d.boardId) {
				await ensureMeta(d.boardId).catch(() => null);
			}
			renderBuilder();
		});

		$('#df-f-trigger').addEventListener('change', (ev) => {
			d.triggerType = ev.target.value;
		});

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

		// "atanmışsa" seçici (tekli)
		const assignedPicker = document.querySelector('#df-f-assigned, .df-userpicker[data-prefix="df-f-assigned"]');
		if (assignedPicker) {
			const holder = { userId: d.triggerConfig.assignedTo || null };
			bindUserPicker({ querySelectorAll: () => [assignedPicker] }, holder);
			assignedPicker.addEventListener('click', () => { /* noop */ });
			// kaydetme anında okumak için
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
					throw new Error('Kural adı zorunlu');
				}
				const cleanActions = d.actions.map((a) => {
					if (a.type === 'move_to_stack') {
						if (!a.stackId) { throw new Error('Taşıma eylemi için hedef liste seçin'); }
						return { type: a.type, stackId: a.stackId };
					}
					if (a.type === 'add_label' || a.type === 'remove_label') {
						if (!a.labelId) { throw new Error('Etiket eylemi için etiket seçin'); }
						return { type: a.type, labelId: a.labelId };
					}
					if (a.type === 'assign_user' || a.type === 'unassign_user') {
						if (!a.userId) { throw new Error('Kullanıcı eylemi için kullanıcı seçin'); }
						return { type: a.type, userId: a.userId };
					}
					if (a.type === 'notify') {
						if (!a.users || !a.users.length) { throw new Error('Bildirim için en az bir alıcı seçin'); }
						return { type: a.type, users: a.users };
					}
					return { type: a.type };
				});

				payload = {
					title: d.title.trim(),
					boardId: d.boardId,
					triggerType: d.triggerType,
					triggerConfig: {
						stackIds: d.triggerConfig.stackIds,
						labelIds: d.triggerConfig.labelIds,
						titleContains: d.triggerConfig.titleContains.trim(),
						assignedTo: d.triggerConfig.assignedTo || '',
					},
					actions: cleanActions,
					enabled: d.enabled,
				};
			} catch (e) {
				toast(e.message || 'Kuralı kontrol edin', true);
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
				toast('Kural kaydedildi');
			} catch (e) {
				errToast(e);
			}
		});
	}

	/* ---------------- geçmiş ---------------- */

	async function openHistory(rule) {
		const dlg = document.getElementById('df-runs-dialog');
		dlg.innerHTML = '<h2>Çalışma geçmişi: ' + esc(rule.title) + '</h2><div class="df-loading">Yükleniyor…</div>';
		dlg.showModal();
		try {
			const runs = await api.runs(rule.id);
			if (!runs || !runs.length) {
				dlg.innerHTML = '<h2>Çalışma geçmişi: ' + esc(rule.title) + '</h2><p class="df-hint">Bu kural henüz hiç çalışmadı.</p>'
					+ '<div class="df-dialog-buttons"><button type="button" class="button primary" onclick="this.closest(\'dialog\').close()">Kapat</button></div>';
				return;
			}
			let html = '<h2>Çalışma geçmişi: ' + esc(rule.title) + '</h2><table class="df-table"><thead><tr>'
				+ '<th>Zaman</th><th>Durum</th><th>Kart</th><th>Aktör</th><th>Sonuç</th></tr></thead><tbody>';
			runs.forEach((run) => {
				const dt = new Date(run.createdAt * 1000);
				html += '<tr><td>' + dt.toLocaleString() + '</td>'
					+ '<td><span class="df-badge df-badge-' + esc(run.status) + '">' + esc(run.status) + '</span></td>'
					+ '<td>#' + run.cardId + '</td>'
					+ '<td>' + esc(run.actor || '-') + '</td>'
					+ '<td>' + esc(run.message) + '</td></tr>';
			});
			html += '</tbody></table><div class="df-dialog-buttons"><button type="button" class="button primary" onclick="this.closest(\'dialog\').close()">Kapat</button></div>';
			dlg.innerHTML = html;
		} catch (e) {
			errToast(e);
			dlg.close();
		}
	}

	/* ---------------- başlat ---------------- */

	function renderShell() {
		appEl.innerHTML = '<div class="df-header">'
			+ '<div><h1>Deck Flows</h1>'
			+ '<p class="df-sub">Deck kartlarınız için "şu olduğunda, bunu yap" kuralları.</p></div>'
			+ '<button class="button primary" id="df-new-rule">+ Yeni kural</button>'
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
				.sort((a, b) => (a.title || '').localeCompare(b.title || '', 'tr'));
			await preloadRuleMeta(state.rules).catch(() => null);
			renderRules();
		} catch (e) {
			errToast(e);
			document.getElementById('df-content').innerHTML = '<div class="df-empty">Kurallar yüklenemedi. Deck uygulamasının etkin olduğundan emin olun.</div>';
		}
	}

	boot();
})();
