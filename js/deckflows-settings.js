/**
 * Deck Flows — personal settings page logic (Settings → Personal → Deck Flows).
 * Saves the preferences through the app's settings API (CSRF via requesttoken).
 */
(function () {
	'use strict';

	const saveBtn = document.getElementById('df-settings-save');
	if (!saveBtn) {
		return;
	}

	const msg = document.getElementById('df-settings-msg');

	// Client-side strings rely on the standard app l10n files (l10n/<lang>.json)
	const tr = (s) => (typeof OC !== 'undefined' && OC.L10N && OC.L10N.translate)
		? OC.L10N.translate('deckflows', s)
		: s;

	saveBtn.addEventListener('click', async () => {
		const body = { hideNav: document.getElementById('df-set-hidenav').checked };
		const interval = document.getElementById('df-set-interval');
		if (interval) {
			body.checkIntervalMinutes = parseInt(interval.value, 10) || 60;
		}
		const history = document.getElementById('df-set-history');
		if (history) {
			body.historyLimit = parseInt(history.value, 10) || 200;
		}

		msg.textContent = '';
		saveBtn.disabled = true;
		try {
			const headers = { Accept: 'application/json', 'Content-Type': 'application/json' };
			if (typeof OC !== 'undefined' && OC.requestToken) {
				headers.requesttoken = OC.requestToken;
			}
			const res = await fetch(OC.generateUrl('/apps/deckflows/api/v1/settings'), {
				method: 'PUT',
				credentials: 'same-origin',
				headers,
				body: JSON.stringify(body),
			});
			if (!res.ok) {
				let text = tr('Could not save the settings');
				try {
					const data = await res.json();
					if (data && data.message) {
						text = data.message;
					}
				} catch (e) { /* empty response */ }
				throw new Error(text);
			}
			msg.textContent = tr('Settings saved');
		} catch (e) {
			msg.textContent = (e && e.message) ? e.message : tr('Could not save the settings');
		} finally {
			saveBtn.disabled = false;
		}
	});
})();
