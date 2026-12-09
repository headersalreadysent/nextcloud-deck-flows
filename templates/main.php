<?php

/** @var array{userId: string, isAdmin: bool} $_ */

?>
<div id="deckflows-app"
	 data-user="<?php p($_['userId']); ?>"
	 data-admin="<?php p($_['isAdmin'] ? '1' : '0'); ?>">
	<div class="df-loading">Deck Flows yükleniyor…</div>
</div>
