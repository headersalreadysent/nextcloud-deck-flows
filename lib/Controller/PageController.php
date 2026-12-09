<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Controller;

use OCA\DeckFlows\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
	) {
		parent::__construct(Application::APP_ID, $request);
		Util::addScript(Application::APP_ID, 'deckflows-main');
		Util::addStyle(Application::APP_ID, 'main');
	}

	#[NoAdminRequired]
	public function index(): TemplateResponse {
		$user = $this->userSession->getUser();
		$isAdmin = $user !== null && $this->groupManager->isAdmin($user->getUID());

		$response = new TemplateResponse(Application::APP_ID, 'main', [
			'userId' => $user?->getUID() ?? '',
			'isAdmin' => $isAdmin,
		]);
		return $response;
	}
}
