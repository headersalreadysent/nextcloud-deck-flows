<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Controller;

use OCA\Deck\Db\Acl;
use OCA\Deck\Service\PermissionService;
use OCA\DeckFlows\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Provides data for the user pickers in the UI (board members / user search).
 */
class LookupApiController extends Controller {
	public function __construct(
		IRequest $request,
		private PermissionService $permissionService,
		private IUserManager $userManager,
		private IUserSession $userSession,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Readable members of a board: { uid: displayName }
	 */
	#[NoAdminRequired]
	public function boardUsers(int $boardId): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['message' => $this->l->t('You need to be logged in')], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$permissions = $this->permissionService->getPermissions($boardId, $user->getUID());
		} catch (\Throwable $e) {
			return new DataResponse(['message' => $this->l->t('Board not found')], Http::STATUS_NOT_FOUND);
		}
		if (($permissions[Acl::PERMISSION_READ] ?? false) !== true) {
			return new DataResponse(['message' => $this->l->t('You do not have access to this board')], Http::STATUS_FORBIDDEN);
		}

		$users = [];
		foreach ($this->permissionService->findUsers($boardId, true) as $uid => $deckUser) {
			$users[(string)$uid] = (string)($deckUser->getDisplayName() ?? $uid);
		}
		return new DataResponse($users);
	}

	/**
	 * Global user search (for global rules).
	 */
	#[NoAdminRequired]
	public function users(): DataResponse {
		if ($this->userSession->getUser() === null) {
			return new DataResponse(['message' => $this->l->t('You need to be logged in')], Http::STATUS_UNAUTHORIZED);
		}
		$search = trim((string)$this->request->getParam('search', ''));
		if ($search === '') {
			return new DataResponse([]);
		}
		$result = [];
		foreach ($this->userManager->searchDisplayName($search, 15, 0) as $user) {
			$result[] = ['id' => $user->getUID(), 'name' => $user->getDisplayName()];
		}
		return new DataResponse($result);
	}
}
