<?php

/** @var array{userId: string, isAdmin: bool, translations: array<string, string>} $_ */

$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;

?>
<div id="deckflows-app"
	 data-user="<?php p($_['userId']); ?>"
	 data-admin="<?php p($_['isAdmin'] ? '1' : '0'); ?>">
	<div class="df-loading">Loading Deck Flows…</div>
</div>
<script nonce="<?php p($_['nonce'] ?? ''); ?>">
	window.DECKFLOWS = window.DECKFLOWS || {};
	window.DECKFLOWS.translations = <?php p(json_encode($_['translations'], $flags) ?: '{}'); ?>;
</script>
