<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Service;

use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\StackMapper;
use OCA\Deck\Service\AssignmentService;
use OCA\Deck\Service\CardService;
use OCA\Deck\Service\PermissionService;
use OCA\DeckFlows\Db\Rule;
use OCA\DeckFlows\Db\RuleRunMapper;
use OCA\DeckFlows\Listener\CardEventListener;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;

/**
 * Kural eylemlerini, kuralı tanımlayan kişinin kimliğiyle (Deck izin servisi üzerinden)
 * kart üzerinde uygular.
 */
class RuleExecutor {
	public function __construct(
		private PermissionService $permissionService,
		private CardService $cardService,
		private AssignmentService $assignmentService,
		private CardMapper $cardMapper,
		private StackMapper $stackMapper,
		private RuleRunMapper $runMapper,
		private IUserManager $userManager,
		private INotificationManager $notificationManager,
		private IURLGenerator $urlGenerator,
		private LoggerInterface $logger,
	) {
	}

	public function execute(Rule $rule, int $cardId, int $cardBoardId, string $actor): void {
		CardEventListener::$executing = true;
		try {
			$originalUserId = $this->permissionService->getUserId();
		} catch (\Throwable $e) {
			$originalUserId = null;
		}

		try {
			$card = $this->cardMapper->find($cardId);
			if ((int)$card->getDeletedAt() > 0) {
				$this->runMapper->log((int)$rule->getId(), $cardId, $actor, 'skipped', 'Kart çöp kutusunda, kural atlandı');
				return;
			}

			// Eylemleri kuralı tanımlayan kişinin izinleriyle çalıştır
			$ownerId = (string)$rule->getCreator();
			if (!$this->userManager->userExists($ownerId)) {
				$this->runMapper->log((int)$rule->getId(), $cardId, $actor, 'skipped', 'Kural sahibi bulunamadı: ' . $ownerId);
				return;
			}
			$this->permissionService->setUserId($ownerId);

			$notes = [];
			$errors = [];
			foreach ($rule->getActionsArray() as $action) {
				$label = $this->describeAction($action);
				try {
					$note = $this->applyAction($action, $rule, $cardId, $cardBoardId);
					if ($note !== null) {
						$notes[] = $label . ': ' . $note;
					}
				} catch (\Throwable $e) {
					$errors[] = $label . ': ' . $e->getMessage();
				}
			}

			$status = $errors === [] ? 'ok' : 'error';
			$message = trim(implode(' | ', array_merge($notes, $errors)));
			if ($message === '') {
				$message = $errors === [] ? 'Eylemler uygulandı' : 'Bilinmeyen hata';
			}
			$this->runMapper->log((int)$rule->getId(), $cardId, $actor, $status, $message);
		} catch (\Throwable $e) {
			$this->logger->error('Deck Flows: kural "' . $rule->getTitle() . '" çalıştırılamadı: ' . $e->getMessage(), ['exception' => $e]);
			$this->runMapper->log((int)$rule->getId(), $cardId, $actor, 'error', $e->getMessage());
		} finally {
			// İzin bağlamını geri yükle
			if ($originalUserId !== null && $originalUserId !== '') {
				try {
					$this->permissionService->setUserId($originalUserId);
				} catch (\Throwable $e) {
					// yut
				}
			}
			CardEventListener::$executing = false;
		}
	}

	/**
	 * @param array<string, mixed> $action
	 */
	private function applyAction(array $action, Rule $rule, int $cardId, int $cardBoardId): ?string {
		$type = (string)($action['type'] ?? '');

		switch ($type) {
			case 'move_to_stack': {
				$stackId = (int)($action['stackId'] ?? 0);
				if ($stackId <= 0) {
					throw new \RuntimeException('hedef liste seçilmedi');
				}
				$card = $this->cardMapper->find($cardId);
				if ((int)$card->getStackId() === $stackId) {
					return 'atlandı (kart zaten hedef listede)';
				}
				$stack = $this->stackMapper->find($stackId);
				$this->cardService->reorder($cardId, $stackId, (int)$card->getOrder());
				return 'kart "' . $stack->getTitle() . '" listesine taşındı';
			}

			case 'mark_done':
				$this->cardService->done($cardId);
				return 'tamamlandı olarak işaretlendi';

			case 'mark_undone':
				$this->cardService->undone($cardId);
				return 'tamamlanma işareti kaldırıldı';

			case 'add_label': {
				$labelId = (int)($action['labelId'] ?? 0);
				if ($labelId <= 0) {
					throw new \RuntimeException('etiket seçilmedi');
				}
				$this->cardService->assignLabel($cardId, $labelId);
				return 'etiket eklendi';
			}

			case 'remove_label': {
				$labelId = (int)($action['labelId'] ?? 0);
				if ($labelId <= 0) {
					throw new \RuntimeException('etiket seçilmedi');
				}
				$this->cardService->removeLabel($cardId, $labelId);
				return 'etiket kaldırıldı';
			}

			case 'assign_user': {
				$userId = (string)($action['userId'] ?? '');
				if ($userId === '') {
					throw new \RuntimeException('kullanıcı seçilmedi');
				}
				$this->assignmentService->assignUser($cardId, $userId);
				return $userId + ' kullanıcısı atandı';
			}

			case 'unassign_user': {
				$userId = (string)($action['userId'] ?? '');
				if ($userId === '') {
					throw new \RuntimeException('kullanıcı seçilmedi');
				}
				$this->assignmentService->unassignUser($cardId, $userId);
				return $userId + ' kullanıcısının ataması kaldırıldı';
			}

			case 'notify': {
				$users = array_values(array_filter((array)($action['users'] ?? []), static fn ($u) => is_string($u) && $u !== ''));
				if ($users === []) {
					throw new \RuntimeException('bildirim alıcısı yok');
				}
				$card = $this->cardMapper->find($cardId);
				$boardId = $this->stackMapper->findBoardId((int)$card->getStackId()) ?? $cardBoardId;
				$sent = 0;
				foreach ($users as $recipient) {
					if (!$this->userManager->userExists($recipient)) {
						continue;
					}
					try {
						$notification = $this->notificationManager->createNotification();
						$notification->setApp('deckflows')
							->setUser($recipient)
							->setDateTime(new \DateTime())
							->setObject('rule', (string)$rule->getId())
							->setSubject('rule_applied', [
								'rule' => (string)$rule->getTitle(),
								'card' => (string)$card->getTitle(),
							])
							->setLink($this->getCardUrl($boardId, $cardId));
						$this->notificationManager->notify($notification);
						$sent++;
					} catch (\Throwable $e) {
						// Kullanıcı bildirimleri devre dışı bırakmış olabilir
					}
				}
				return $sent . ' kullanıcıya bildirim gönderildi';
			}

			default:
				throw new \RuntimeException('bilinmeyen eylem türü: ' . $type);
		}
	}

	/**
	 * @param array<string, mixed> $action
	 */
	private function describeAction(array $action): string {
		return (string)($action['type'] ?? '?');
	}

	private function getCardUrl(int $boardId, int $cardId): string {
		try {
			return $this->urlGenerator->linkToRouteAbsolute('deck.page.index') . '#!/board/' . $boardId . '/card/' . $cardId;
		} catch (\Throwable $e) {
			return '';
		}
	}
}
