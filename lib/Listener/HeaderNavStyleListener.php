<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Listener;

use OCA\DeckFlows\AppInfo\Application;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IConfig;
use OCP\IUserSession;
use OCP\Util;

/**
 * Injects hide-nav.css for users who disabled the top-menu icon in their
 * personal settings, so the app does not occupy header space for them.
 */
class HeaderNavStyleListener implements IEventListener {
	public function __construct(
		private IConfig $config,
		private IUserSession $userSession,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof BeforeTemplateRenderedEvent) {
			return;
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return;
		}

		if ($this->config->getUserValue($user->getUID(), Application::APP_ID, 'hide_nav', 'no') === 'yes') {
			Util::addStyle(Application::APP_ID, 'hide-nav');
		}
	}
}
