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
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Arayüzdeki kullanıcı seçiciler için veri sağlar (board üyeleri / kullanıcı arama).
 */
class LookupApiController extends Controller {
	public function __construct(
		IRequest $request,
		private PermissionService $permissionService,
		private IUserManager $userManager,
		private IUserSession $userSession,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Board'un okunabilir üyeleri: { uid: displayName }
	 */
	#[NoAdminRequired]
	public function boardUsers(int $boardId): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['message' => 'Oturum açılmalı'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$permissions = $this->permissionService->getPermissions($boardId, $user->getUID());
		} catch (\Throwable $e) {
			return new DataResponse(['message' => 'Board bulunamadı'], Http::STATUS_NOT_FOUND);
		}
		if (($permissions[Acl::PERMISSION_READ] ?? false) !== true) {
			return new DataResponse(['message' => 'Bu boarda erişiminiz yok'], Http::STATUS_FORBIDDEN);
		}

		$users = [];
		foreach ($this->permissionService->findUsers($boardId, true) as $uid => $deckUser) {
			$users[(string)$uid] = (string)($deckUser->getDisplayName() ?? $uid);
		}
		return new DataResponse($users);
	}

	/**
	 * Genel kullanıcı araması (global kurallar için).
	 */
	#[NoAdminRequired]
	public function users(): DataResponse {
		if ($this->userSession->getUser() === null) {
			return new DataResponse(['message' => 'Oturum açılmalı'], Http::STATUS_UNAUTHORIZED);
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
