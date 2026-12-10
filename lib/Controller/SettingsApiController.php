<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Controller;

use OCA\DeckFlows\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Read/write the Deck Flows preferences (see the personal settings page).
 * The per-user icon preference is stored as a user value; the instance-wide
 * values are admin-only and enforced server-side.
 */
class SettingsApiController extends Controller {
	public function __construct(
		IRequest $request,
		private IConfig $config,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'You need to be logged in'], 401);
		}
		$uid = $user->getUID();

		return new JSONResponse([
			'hideNav' => $this->config->getUserValue($uid, Application::APP_ID, 'hide_nav', 'no') === 'yes',
			'isAdmin' => $this->groupManager->isAdmin($uid),
			'checkIntervalMinutes' => (int)$this->config->getAppValue(Application::APP_ID, 'check_interval_minutes', '60'),
			'historyLimit' => (int)$this->config->getAppValue(Application::APP_ID, 'history_limit', '200'),
		]);
	}

	#[NoAdminRequired]
	public function update(?bool $hideNav = null, ?int $checkIntervalMinutes = null, ?int $historyLimit = null): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'You need to be logged in'], 401);
		}
		$uid = $user->getUID();

		if ($hideNav !== null) {
			// personal preference: applies to this user only
			$this->config->setUserValue($uid, Application::APP_ID, 'hide_nav', $hideNav ? 'yes' : 'no');
		}

		if ($checkIntervalMinutes !== null || $historyLimit !== null) {
			if (!$this->groupManager->isAdmin($uid)) {
				return new JSONResponse(['message' => 'Only administrators can change the instance settings'], 403);
			}
			if ($checkIntervalMinutes !== null) {
				$minutes = (int)$checkIntervalMinutes;
				if ($minutes < 10 || $minutes > 43200) {
					return new JSONResponse(['message' => 'The check interval must be between 10 minutes and 30 days'], 400);
				}
				$this->config->setAppValue(Application::APP_ID, 'check_interval_minutes', (string)$minutes);
			}
			if ($historyLimit !== null) {
				$limit = (int)$historyLimit;
				if ($limit < 10 || $limit > 10000) {
					return new JSONResponse(['message' => 'The history limit must be between 10 and 10000'], 400);
				}
				$this->config->setAppValue(Application::APP_ID, 'history_limit', (string)$limit);
			}
		}

		return $this->index();
	}
}
