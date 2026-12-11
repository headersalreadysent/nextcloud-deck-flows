<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Controller;

use OCA\DeckFlows\AppInfo\Application;
use OCA\DeckFlows\Db\RuleRunMapper;
use OCA\DeckFlows\Service\BulkRunService;
use OCA\DeckFlows\Service\RuleException;
use OCA\DeckFlows\Service\RuleService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

class RuleApiController extends Controller {
	public function __construct(
		IRequest $request,
		private RuleService $ruleService,
		private BulkRunService $bulkRun,
		private RuleRunMapper $runMapper,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		try {
			[$uid, $isAdmin] = $this->currentUser();
			$rules = $this->ruleService->listForUser($uid, $isAdmin);
			return new DataResponse(array_map(
				static fn ($rule) => $rule->jsonSerialize(),
				$rules,
			));
		} catch (RuleException $e) {
			return $this->fail($e);
		}
	}

	#[NoAdminRequired]
	public function create(): DataResponse {
		try {
			[$uid, $isAdmin] = $this->currentUser();
			$rule = $this->ruleService->create($uid, $isAdmin, $this->requestData());
			return new DataResponse($rule->jsonSerialize(), Http::STATUS_CREATED);
		} catch (RuleException $e) {
			return $this->fail($e);
		}
	}

	#[NoAdminRequired]
	public function update(int $id): DataResponse {
		try {
			[$uid, $isAdmin] = $this->currentUser();
			$rule = $this->ruleService->update($id, $uid, $isAdmin, $this->requestData());
			return new DataResponse($rule->jsonSerialize());
		} catch (RuleException $e) {
			return $this->fail($e);
		}
	}

	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		try {
			[$uid, $isAdmin] = $this->currentUser();
			$this->ruleService->delete($id, $uid, $isAdmin);
			return new DataResponse(['ok' => true]);
		} catch (RuleException $e) {
			return $this->fail($e);
		}
	}

	#[NoAdminRequired]
	public function runAll(int $id): DataResponse {
		try {
			[$uid, $isAdmin] = $this->currentUser();
			$rule = $this->ruleService->getForUser($id, $uid, $isAdmin);
			$result = $this->bulkRun->run($rule, $uid);
			return new DataResponse($result);
		} catch (RuleException $e) {
			return $this->fail($e);
		} catch (\Throwable $e) {
			return new DataResponse(['message' => $e->getMessage()], 500);
		}
	}

	#[NoAdminRequired]
	public function runs(): DataResponse {
		try {
			[$uid, $isAdmin] = $this->currentUser();
			$ruleId = (int)$this->request->getParam('ruleId', 0);
			$limit = min(200, max(1, (int)$this->request->getParam('limit', 50)));
			// Access check: only the rule owner or an admin may read the log
			$this->ruleService->getForUser($ruleId, $uid, $isAdmin);
			$runs = $this->runMapper->findRecent($ruleId, $limit);
			return new DataResponse(array_map(
				static fn ($run) => $run->jsonSerialize(),
				$runs,
			));
		} catch (RuleException $e) {
			return $this->fail($e);
		}
	}

	/**
	 * @return array{0: string, 1: bool}
	 * @throws RuleException
	 */
	private function currentUser(): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new RuleException($this->l->t('You need to be logged in'), 401);
		}
		return [$user->getUID(), $this->groupManager->isAdmin($user->getUID())];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function requestData(): array {
		return $this->request->getParams();
	}

	private function fail(RuleException $e): DataResponse {
		return new DataResponse(['message' => $e->getMessage()], $e->getHttpStatus());
	}
}
