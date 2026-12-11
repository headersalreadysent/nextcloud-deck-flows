<?php
/**
 * Deck Flows personal settings page (rendered inside Settings → Personal →
 * Deck Flows). Strings are translated server-side via IL10N (l10n/<lang>.json).
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
?>
<div class="section" id="deckflows-settings">
	<h2><?php p($l->t('Deck Flows')); ?></h2>
	<p class="df-settings-desc"><?php p($l->t('Preferences for the Deck Flows workflow app.')); ?></p>

	<div class="df-settings-card">
		<p class="df-settings-lead"><?php p($l->t('Hide the Deck Flows icon in the top menu')); ?></p>
		<label class="df-settings-check">
			<input type="checkbox" id="df-set-hidenav" value="1" <?php p($_['hideNav'] ? 'checked' : ''); ?>>
			<span><?php p($l->t('Hide the icon for my account')); ?></span>
		</label>
		<p class="df-hint"><?php p($l->t('When hidden, the rule manager stays available through the link below. This preference applies to your user only.')); ?></p>
		<p class="df-settings-actions">
			<a class="button primary" href="<?php p($_['appUrl']); ?>"><?php p($l->t('Open the rule manager')); ?></a>
		</p>
	</div>

	<?php if ($_['isAdmin']): ?>
	<div class="df-settings-card">
		<h3><?php p($l->t('Instance settings (administrators only)')); ?></h3>

		<label class="df-settings-field"><span><?php p($l->t('Time-based rules check frequency')); ?></span>
			<select id="df-set-interval">
				<?php foreach ([5, 10, 30, 60, 360, 1440] as $minutes): ?>
					<option value="<?php p((string)$minutes); ?>" <?php p((int)$_['interval'] === $minutes ? 'selected' : ''); ?>>
						<?php
						if ($minutes < 60) {
							p($l->t('%count minutes', ['count' => $minutes]));
						} elseif ($minutes < 1440) {
							p($l->t('%count hours', ['count' => intdiv($minutes, 60)]));
						} else {
							p($l->t('Once a day'));
						}
						?>
					</option>
				<?php endforeach; ?>
			</select>
		</label>
		<p class="df-hint"><?php p($l->t('How often the background job evaluates the time-based rules. Limited by the server cron interval (Nextcloud AIO: 5 minutes).')); ?></p>

		<label class="df-settings-field"><span><?php p($l->t('History entries kept per rule')); ?></span>
			<input type="number" id="df-set-history" min="10" max="10000" step="10" value="<?php p((string)$_['history']); ?>">
		</label>
		<p class="df-hint"><?php p($l->t('Older run-history entries are pruned automatically.')); ?></p>
	</div>
	<?php endif; ?>

	<p class="df-settings-actions df-settings-save">
		<button type="button" class="button primary" id="df-settings-save"><?php p($l->t('Save settings')); ?></button>
		<span id="df-settings-msg" class="df-hint"></span>
	</p>
</div>
