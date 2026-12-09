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
use OCP\IUserManager;

/**
 * Kural CRUD ve doğrulama. Kural tanımlanırken, tanımlayan kişinin
 * kaynak board'da yönetim (manage), hedef board/lisede ise düzenleme (edit)
 * izni olması zorunludur.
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
			throw new RuleException('Kural bulunamadı', 404);
		}
		if (!$isAdmin && $rule->getCreator() !== $userId) {
			throw new RuleException('Bu kuralı yönetme yetkiniz yok', 403);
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
			throw new RuleException('Kural adı 1-200 karakter aralığında olmalı');
		}

		$boardId = (int)($data['boardId'] ?? -1);
		if ($boardId < 0) {
			throw new RuleException('Geçersiz kaynak board');
		}
		if ($boardId === 0 && !$ownerIsAdmin) {
			throw new RuleException('Tüm boardları kapsayan (global) kuralları yalnızca yöneticiler tanımlayabilir', 403);
		}
		if ($boardId > 0) {
			$this->assertBoardPermission($boardId, $ownerId, Acl::PERMISSION_MANAGE,
				'Kural tanımlamak için kaynak board\'da yönetim iznine sahip olmalısınız');
		}

		$triggerType = (string)($data['triggerType'] ?? '');
		if (!in_array($triggerType, RuleDefinition::triggers(), true)) {
			throw new RuleException('Bilinmeyen tetikleyici türü');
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
			throw new RuleException('Geçersiz kural koşulları');
		}

		$result = [
			'stackIds' => [],
			'labelIds' => [],
			'titleContains' => '',
			'assignedTo' => '',
		];

		$stackIds = $this->toIntList($config['stackIds'] ?? []);
		if (count($stackIds) > 10) {
			throw new RuleException('En fazla 10 liste koşulu kullanılabilir');
		}
		foreach ($stackIds as $stackId) {
			if ($boardId === 0) {
				throw new RuleException('Global kurallarda liste koşulu kullanılamaz');
			}
			$stackBoardId = $this->stackMapper->findBoardId($stackId);
			if ($stackBoardId === null || $stackBoardId !== $boardId) {
				throw new RuleException('Liste koşulu kaynak board\'a ait değil');
			}
		}
		$result['stackIds'] = $stackIds;

		$labelIds = $this->toIntList($config['labelIds'] ?? []);
		if (count($labelIds) > 10) {
			throw new RuleException('En fazla 10 etiket koşulu kullanılabilir');
		}
		foreach ($labelIds as $labelId) {
			if ($boardId === 0) {
				throw new RuleException('Global kurallarda etiket koşulu kullanılamaz');
			}
			$this->assertLabelOnBoard($labelId, $boardId);
		}
		$result['labelIds'] = $labelIds;

		$titleContains = trim((string)($config['titleContains'] ?? ''));
		if (mb_strlen($titleContains) > 100) {
			throw new RuleException('Başlık koşulu 100 karakteri aşamaz');
		}
		$result['titleContains'] = $titleContains;

		$assignedTo = trim((string)($config['assignedTo'] ?? ''));
		if ($assignedTo !== '' && !$this->userManager->userExists($assignedTo)) {
			throw new RuleException('Atanan kullanıcı koşulu: kullanıcı bulunamadı');
		}
		$result['assignedTo'] = $assignedTo;

		return $result;
	}

	/**
	 * @param mixed $actions
	 * @return list<array<string, mixed>>
	 * @throws RuleException
	 */
	private function normalizeActions($actions, int $boardId, string $ownerId): array {
		if (!is_array($actions) || $actions === []) {
			throw new RuleException('Kuralda en az bir eylem olmalı');
		}
		if (count($actions) > 10) {
			throw new RuleException('Bir kuralda en fazla 10 eylem olabilir');
		}

		$result = [];
		foreach ($actions as $action) {
			if (!is_array($action)) {
				throw new RuleException('Geçersiz eylem tanımı');
			}
			$type = (string)($action['type'] ?? '');
			if (!in_array($type, RuleDefinition::actions(), true)) {
				throw new RuleException('Bilinmeyen eylem türü: ' . $type);
			}

			switch ($type) {
				case RuleDefinition::ACTION_MOVE_TO_STACK: {
					$stackId = (int)($action['stackId'] ?? 0);
					if ($stackId <= 0) {
						throw new RuleException('Hedef liste seçilmedi');
					}
					$targetBoardId = $this->stackMapper->findBoardId($stackId);
					if ($targetBoardId === null) {
						throw new RuleException('Hedef liste bulunamadı');
					}
					$this->assertBoardPermission($targetBoardId, $ownerId, Acl::PERMISSION_EDIT,
						'Hedef board/liste üzerinde düzenleme izniniz yok');
					$result[] = ['type' => $type, 'stackId' => $stackId];
					break;
				}

				case RuleDefinition::ACTION_ADD_LABEL:
				case RuleDefinition::ACTION_REMOVE_LABEL: {
					$labelId = (int)($action['labelId'] ?? 0);
					if ($labelId <= 0) {
						throw new RuleException('Etiket seçilmedi');
					}
					if ($boardId === 0) {
						throw new RuleException('Global kurallarda etiket eylemi kullanılamaz (etiketler board bazlıdır)');
					}
					$this->assertLabelOnBoard($labelId, $boardId);
					$result[] = ['type' => $type, 'labelId' => $labelId];
					break;
				}

				case RuleDefinition::ACTION_ASSIGN_USER:
				case RuleDefinition::ACTION_UNASSIGN_USER: {
					$userId = (string)($action['userId'] ?? '');
					if ($userId === '') {
						throw new RuleException('Kullanıcı seçilmedi');
					}
					if (!$this->userManager->userExists($userId)) {
						throw new RuleException('Kullanıcı bulunamadı: ' . $userId);
					}
					if ($boardId > 0) {
						$boardUsers = $this->permissionService->findUsers($boardId, true);
						if (!array_key_exists($userId, $boardUsers)) {
							throw new RuleException('Kullanıcı bu board\'un üyesi değil: ' . $userId);
						}
					}
					$result[] = ['type' => $type, 'userId' => $userId];
					break;
				}

				case RuleDefinition::ACTION_NOTIFY: {
					$users = array_values(array_unique(array_filter(
						array_map(static fn ($u): string => trim((string)$u), (array)($action['users'] ?? [])),
						static fn (string $u): bool => $u !== ''
					)));
					if ($users === [] || count($users) > 20) {
						throw new RuleException('Bildirim için 1-20 alıcı seçin');
					}
					foreach ($users as $user) {
						if (!$this->userManager->userExists($user)) {
							throw new RuleException('Kullanıcı bulunamadı: ' . $user);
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
			throw new RuleException('Etiket bulunamadı');
		}
		if ((int)$label->getBoardId() !== $boardId) {
			throw new RuleException('Etiket kaynak board\'a ait değil: ' . $label->getTitle());
		}
	}

	/**
	 * @throws RuleException
	 */
	private function assertBoardPermission(int $boardId, string $userId, int $permission, string $errorMessage): void {
		try {
			$permissions = $this->permissionService->getPermissions($boardId, $userId);
		} catch (\Throwable $e) {
			throw new RuleException('Board bulunamadı veya erişilemiyor: ' . $boardId, 404);
		}
		if (($permissions[$permission] ?? false) !== true) {
			throw new RuleException($errorMessage, 403);
		}
	}
}
