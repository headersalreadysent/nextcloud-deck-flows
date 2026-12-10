<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Settings;

use OCA\DeckFlows\AppInfo\Application;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Settings\ISettings;
use OCP\Util;

/**
 * The settings page itself (rendered inside the "Deck Flows" personal section).
 * Holds the per-user "hide the top menu icon" preference plus, for admins,
 * instance-wide preferences (background-job frequency, run-history retention).
 */
class Personal implements ISettings {
	public function __construct(
		private IRequest $request,
		private IConfig $config,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private IURLGenerator $urlGenerator,
	) {
	}

	public function getPriority(): int {
		return 10;
	}

	public function getSection(): string {
		return 'deckflows';
	}

	public function getForm(): TemplateResponse {
		Util::addScript(Application::APP_ID, 'deckflows-settings');
		Util::addStyle(Application::APP_ID, 'settings');
		// so OC.L10N.translate() works in deckflows-settings.js
		Util::addTranslations(Application::APP_ID);

		$user = $this->userSession->getUser();
		$uid = $user?->getUID() ?? '';

		return new TemplateResponse(
			Application::APP_ID,
			'settings',
			[
				'hideNav' => $uid !== '' && $this->config->getUserValue($uid, Application::APP_ID, 'hide_nav', 'no') === 'yes',
				'isAdmin' => $uid !== '' && $this->groupManager->isAdmin($uid),
				'interval' => (int)$this->config->getAppValue(Application::APP_ID, 'check_interval_minutes', '60'),
				'history' => (int)$this->config->getAppValue(Application::APP_ID, 'history_limit', '200'),
				'appUrl' => $this->urlGenerator->linkToRouteAbsolute(Application::APP_ID . '.page.index'),
			],
			TemplateResponse::RENDER_AS_BLANK,
		);
	}
}
