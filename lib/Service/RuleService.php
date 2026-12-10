<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Service;

use OCA\Deck\Db\Acl;
use OCA\Deck\Db\BoardMapper;
use OCA\Deck\Db\LabelMapper;
use OCA\Deck\Db\StackMapper;
use OCA\Deck\Service\PermissionService;
use OCA\DeckFlows\Db\Rule;
use OCA\DeckFlows\Db\RuleMapper;
use OCA\DeckFlows\Db\RuleRunMapper;
use OCA\DeckFlows\RuleDefinition;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IUserManager;

/**
 * Rule CRUD and validation. When a rule is defined, its creator must hold
 * manage permission on the source board and edit permission on the target
 * board/stack.
 */
class RuleService {
	public function __construct(
		private RuleMapper $ruleMapper,
		private RuleRunMapper $runMapper,
		private PermissionService $permissionService,
		private BoardMapper $boardMapper,
		private StackMapper $stackMapper,
		private LabelMapper $labelMapper,
		private IUserManager $userManager,
		private IL10N $l,
	) {
	}

	/**
	 * @return Rule[]
	 */
	public function listForUser(string $userId, bool $isAdmin): array {
		if ($isAdmin) {
			return $this->ruleMapper->findAllRules();
		}
		return $this->ruleMapper->findAllByUser($userId);
	}

	/**
	 * @throws RuleException
	 */
	public function getForUser(int $id, string $userId, bool $isAdmin): Rule {
		try {
			$rule = $this->ruleMapper->find($id);
		} catch (DoesNotExistException $e) {
			throw new RuleException($this->l->t('Rule not found'), 404);
		}
		if (!$isAdmin && $rule->getCreator() !== $userId) {
			throw new RuleException($this->l->t('You are not allowed to manage this rule'), 403);
		}
		return $rule;
	}

	/**
	 * @param array<string, mixed> $data
	 * @throws RuleException
	 */
	public function create(string $userId, bool $isAdmin, array $data): Rule {
		$normalized = $this->normalize($data, $userId, $isAdmin);

		$rule = new Rule();
		$rule->setCreator($userId);
		$rule->setCreatedAt(time());
		$this->fill($rule, $normalized);
		/** @var Rule */
		return $this->ruleMapper->insert($rule);
	}

	/**
	 * @param array<string, mixed> $data
	 * @throws RuleException
	 */
	public function update(int $id, string $userId, bool $isAdmin, array $data): Rule {
		$rule = $this->getForUser($id, $userId, $isAdmin);
		$normalized = $this->normalize($data, (string)$rule->getCreator(), $isAdmin || $rule->getCreator() === $userId);

		$this->fill($rule, $normalized);
		/** @var Rule */
		return $this->ruleMapper->update($rule);
	}

	/**
	 * @throws RuleException
	 */
	public function delete(int $id, string $userId, bool $isAdmin): void {
		$rule = $this->getForUser($id, $userId, $isAdmin);
		$this->runMapper->deleteAllForRule($id);
		$this->ruleMapper->delete($rule);
	}

	private function fill(Rule $rule, array $normalized): void {
		$rule->setTitle($normalized['title']);
		$rule->setBoardId($normalized['boardId']);
		$rule->setTriggerType($normalized['triggerType']);
		$rule->setTriggerConfigArray($normalized['triggerConfig']);
		$rule->setActionsArray($normalized['actions']);
		$rule->setEnabled($normalized['enabled']);
		$rule->setUpdatedAt(time());
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array{title: string, boardId: int, triggerType: string, triggerConfig: array<string, mixed>, actions: list<array<string, mixed>>, enabled: bool}
	 * @throws RuleException
	 */
	private function normalize(array $data, string $ownerId, bool $ownerIsAdmin): array {
		$title = trim((string)($data['title'] ?? ''));
		if ($title === '' || mb_strlen($title) > 200) {
			throw new RuleException($this->l->t('Rule name must be between 1 and 200 characters'));
		}

		$boardId = (int)($data['boardId'] ?? -1);
		if ($boardId < 0) {
			throw new RuleException($this->l->t('Invalid source board'));
		}
		if ($boardId === 0 && !$ownerIsAdmin) {
			throw new RuleException($this->l->t('Only administrators can define global rules that cover all boards'), 403);
		}
		if ($boardId > 0) {
			$this->assertBoardPermission($boardId, $ownerId, Acl::PERMISSION_MANAGE,
				$this->l->t('You need manage permission on the source board to define rules'));
		}

		$triggerType = (string)($data['triggerType'] ?? '');
		if (!in_array($triggerType, RuleDefinition::triggers(), true)) {
			throw new RuleException($this->l->t('Unknown trigger type'));
		}
		if ($triggerType === RuleDefinition::TRIGGER_TIME_ELAPSED && $boardId === 0) {
			throw new RuleException($this->l->t('Time-based rules need a specific source board'));
		}

		$triggerConfig = $this->normalizeTriggerConfig($data['triggerConfig'] ?? [], $boardId, $ownerId);
		$actions = $this->normalizeActions($data['actions'] ?? [], $boardId, $ownerId);
		$enabled = (bool)($data['enabled'] ?? true);

		return [
			'title' => $title,
			'boardId' => $boardId,
			'triggerType' => $triggerType,
			'triggerConfig' => $triggerConfig,
			'actions' => $actions,
			'enabled' => $enabled,
		];
	}

	/**
	 * @param mixed $config
	 * @return array<string, mixed>
	 * @throws RuleException
	 */
	private function normalizeTriggerConfig($config, int $boardId, string $ownerId): array {
		if (!is_array($config)) {
			throw new RuleException($this->l->t('Invalid rule conditions'));
		}

		$result = [
			'stackIds' => [],
			'labelIds' => [],
			'titleContains' => '',
			'assignedTo' => '',
		];

		$stackIds = $this->toIntList($config['stackIds'] ?? []);
		if (count($stackIds) > 10) {
			throw new RuleException($this->l->t('At most 10 stack conditions can be used'));
		}
		foreach ($stackIds as $stackId) {
			if ($boardId === 0) {
				throw new RuleException($this->l->t('Stack conditions cannot be used in global rules'));
			}
			$stackBoardId = $this->stackMapper->findBoardId($stackId);
			if ($stackBoardId === null || $stackBoardId !== $boardId) {
				throw new RuleException($this->l->t('Stack condition does not belong to the source board'));
			}
		}
		$result['stackIds'] = $stackIds;

		$labelIds = $this->toIntList($config['labelIds'] ?? []);
		if (count($labelIds) > 10) {
			throw new RuleException($this->l->t('At most 10 label conditions can be used'));
		}
		foreach ($labelIds as $labelId) {
			if ($boardId === 0) {
				throw new RuleException($this->l->t('Label conditions cannot be used in global rules'));
			}
			$this->assertLabelOnBoard($labelId, $boardId);
		}
		$result['labelIds'] = $labelIds;

		$titleContains = trim((string)($config['titleContains'] ?? ''));
		if (mb_strlen($titleContains) > 100) {
			throw new RuleException($this->l->t('Title condition cannot exceed 100 characters'));
		}
		$result['titleContains'] = $titleContains;

		$assignedTo = trim((string)($config['assignedTo'] ?? ''));
		if ($assignedTo !== '' && !$this->userManager->userExists($assignedTo)) {
			throw new RuleException($this->l->t('Assignee condition: user not found'));
		}
		$result['assignedTo'] = $assignedTo;

		// Time-based trigger settings (only used by triggerType=time_elapsed,
		// stored for every rule so the config shape stays uniform)
		$timeField = (string)($config['timeField'] ?? 'done');
		if (!in_array($timeField, RuleDefinition::TIME_FIELDS, true)) {
			throw new RuleException($this->l->t('Invalid date condition'));
		}
		$timeDirection = (string)($config['timeDirection'] ?? 'after');
		if (!in_array($timeDirection, RuleDefinition::TIME_DIRECTIONS, true)) {
			throw new RuleException($this->l->t('Invalid date direction'));
		}
		$timeDays = (int)($config['timeDays'] ?? 7);
		if ($timeDays < 0 || $timeDays > 3650) {
			throw new RuleException($this->l->t('The number of days must be between 0 and 3650'));
		}
		$doneState = (string)($config['doneState'] ?? 'any');
		if (!in_array($doneState, RuleDefinition::TIME_DONE_STATES, true)) {
			throw new RuleException($this->l->t('Invalid done-state condition'));
		}
		$result['timeField'] = $timeField;
		$result['timeDirection'] = $timeDirection;
		$result['timeDays'] = $timeDays;
		$result['doneState'] = $doneState;

		return $result;
	}

	/**
	 * @param mixed $actions
	 * @return list<array<string, mixed>>
	 * @throws RuleException
	 */
	private function normalizeActions($actions, int $boardId, string $ownerId): array {
		if (!is_array($actions) || $actions === []) {
			throw new RuleException($this->l->t('The rule must contain at least one action'));
		}
		if (count($actions) > 10) {
			throw new RuleException($this->l->t('A rule can contain at most 10 actions'));
		}

		$result = [];
		foreach ($actions as $action) {
			if (!is_array($action)) {
				throw new RuleException($this->l->t('Invalid action definition'));
			}
			$type = (string)($action['type'] ?? '');
			if (!in_array($type, RuleDefinition::actions(), true)) {
				throw new RuleException($this->l->t('Unknown action type: %type', ['type' => $type]));
			}

			switch ($type) {
				case RuleDefinition::ACTION_MOVE_TO_STACK: {
					$stackId = (int)($action['stackId'] ?? 0);
					if ($stackId <= 0) {
						throw new RuleException($this->l->t('Destination stack not selected'));
					}
					$targetBoardId = $this->stackMapper->findBoardId($stackId);
					if ($targetBoardId === null) {
						throw new RuleException($this->l->t('Destination stack not found'));
					}
					$this->assertBoardPermission($targetBoardId, $ownerId, Acl::PERMISSION_EDIT,
						$this->l->t('You do not have edit permission on the destination board/stack'));
					$result[] = ['type' => $type, 'stackId' => $stackId];
					break;
				}

				case RuleDefinition::ACTION_ADD_LABEL:
				case RuleDefinition::ACTION_REMOVE_LABEL: {
					$labelId = (int)($action['labelId'] ?? 0);
					if ($labelId <= 0) {
						throw new RuleException($this->l->t('Label not selected'));
					}
					if ($boardId === 0) {
						throw new RuleException($this->l->t('Label actions cannot be used in global rules (labels are board specific)'));
					}
					$this->assertLabelOnBoard($labelId, $boardId);
					$result[] = ['type' => $type, 'labelId' => $labelId];
					break;
				}

				case RuleDefinition::ACTION_ASSIGN_USER:
				case RuleDefinition::ACTION_UNASSIGN_USER: {
					$userId = (string)($action['userId'] ?? '');
					if ($userId === '') {
						throw new RuleException($this->l->t('User not selected'));
					}
					if (!$this->userManager->userExists($userId)) {
						throw new RuleException($this->l->t('User not found: %user', ['user' => $userId]));
					}
					if ($boardId > 0) {
						$boardUsers = $this->permissionService->findUsers($boardId, true);
						if (!array_key_exists($userId, $boardUsers)) {
							throw new RuleException($this->l->t('User is not a member of this board: %user', ['user' => $userId]));
						}
					}
					$result[] = ['type' => $type, 'userId' => $userId];
					break;
				}

				case RuleDefinition::ACTION_NOTIFY:
				case RuleDefinition::ACTION_SEND_EMAIL: {
					$users = array_values(array_unique(array_filter(
						array_map(static fn ($u): string => trim((string)$u), (array)($action['users'] ?? [])),
						static fn (string $u): bool => $u !== ''
					)));
					if ($users === [] || count($users) > 20) {
						throw new RuleException($this->l->t('Select 1 to 20 recipients for the notification'));
					}
					foreach ($users as $user) {
						if (!$this->userManager->userExists($user)) {
							throw new RuleException($this->l->t('User not found: %user', ['user' => $user]));
						}
					}
					$result[] = ['type' => $type, 'users' => $users];
					break;
				}

				default:
					$result[] = ['type' => $type];
			}
		}

		return $result;
	}

	/**
	 * @param mixed $value
	 * @return list<int>
	 */
	private function toIntList($value): array {
		if (!is_array($value)) {
			return [];
		}
		$ids = [];
		foreach ($value as $item) {
			$id = (int)$item;
			if ($id > 0 && !in_array($id, $ids, true)) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * @throws RuleException
	 */
	private function assertLabelOnBoard(int $labelId, int $boardId): void {
		try {
			$label = $this->labelMapper->find($labelId);
		} catch (\Throwable $e) {
			throw new RuleException($this->l->t('Label not found'));
		}
		if ((int)$label->getBoardId() !== $boardId) {
			throw new RuleException($this->l->t('Label does not belong to the source board: %label', ['label' => (string)$label->getTitle()]));
		}
	}

	/**
	 * @throws RuleException
	 */
	private function assertBoardPermission(int $boardId, string $userId, int $permission, string $errorMessage): void {
		try {
			$permissions = $this->permissionService->getPermissions($boardId, $userId);
		} catch (\Throwable $e) {
			throw new RuleException($this->l->t('Board not found or not accessible: %boardId', ['boardId' => $boardId]), 404);
		}
		if (($permissions[$permission] ?? false) !== true) {
			throw new RuleException($errorMessage, 403);
		}
	}
}
