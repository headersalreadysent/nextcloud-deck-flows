<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Service;

use OCA\Deck\Db\BoardMapper;
use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\LabelMapper;
use OCA\Deck\Db\StackMapper;
use OCA\Deck\Service\AssignmentService;
use OCA\Deck\Service\CardService;
use OCA\Deck\Service\PermissionService;
use OCA\DeckFlows\Db\Rule;
use OCA\DeckFlows\Db\RuleRunMapper;
use OCA\DeckFlows\Listener\CardEventListener;
use OCP\IL10N;
use OCP\Mail\IMailer;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;

/**
 * Applies the actions of a rule on a card, running them under the identity of
 * the user who created the rule (via Deck's permission service).
 */
class RuleExecutor {
	public function __construct(
		private PermissionService $permissionService,
		private CardService $cardService,
		private AssignmentService $assignmentService,
		private CardMapper $cardMapper,
		private StackMapper $stackMapper,
		private BoardMapper $boardMapper,
		private LabelMapper $labelMapper,
		private RuleRunMapper $runMapper,
		private IUserManager $userManager,
		private INotificationManager $notificationManager,
		private IURLGenerator $urlGenerator,
		private IMailer $mailer,
		private LiveUpdateService $liveUpdates,
		private LoggerInterface $logger,
		private IL10N $l,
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
				$this->runMapper->log((int)$rule->getId(), $cardId, $actor, 'skipped', $this->l->t('Card is in the trash, rule skipped'));
				return;
			}
			$previousBoardId = $this->stackMapper->findBoardId((int)$card->getStackId());

			// Run the actions with the permissions of the user who created the rule
			$ownerId = (string)$rule->getCreator();
			if (!$this->userManager->userExists($ownerId)) {
				$this->runMapper->log((int)$rule->getId(), $cardId, $actor, 'skipped', $this->l->t('Rule creator not found: %s', ['user' => $ownerId]));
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
				$message = $errors === [] ? $this->l->t('Actions applied') : $this->l->t('Unknown error');
			}
			$this->runMapper->log((int)$rule->getId(), $cardId, $actor, $status, $message);

			if ($status === 'ok') {
				$this->liveUpdates->notifyCard($cardId, $previousBoardId !== null ? (int)$previousBoardId : null);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Deck Flows: failed to run rule "' . $rule->getTitle() . '": ' . $e->getMessage(), ['exception' => $e]);
			$this->runMapper->log((int)$rule->getId(), $cardId, $actor, 'error', $e->getMessage());
		} finally {
			// Restore the permission context
			if ($originalUserId !== null && $originalUserId !== '') {
				try {
					$this->permissionService->setUserId($originalUserId);
				} catch (\Throwable $e) {
					// ignore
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
					throw new \RuntimeException($this->l->t('destination stack not selected'));
				}
				$card = $this->cardMapper->find($cardId);
				if ((int)$card->getStackId() === $stackId) {
					return $this->l->t('skipped (card is already in the destination stack)');
				}
				$stack = $this->stackMapper->find($stackId);
				$this->cardService->reorder($cardId, $stackId, (int)$card->getOrder());
				return $this->l->t('card moved to stack "%s"', ['stack' => (string)$stack->getTitle()]);
			}

			case 'mark_done':
				$this->cardService->done($cardId);
				return $this->l->t('marked as done');

			case 'mark_undone':
				$this->cardService->undone($cardId);
				return $this->l->t('done marker removed');

			case 'archive_card': {
				$card = $this->cardMapper->find($cardId);
				if ((bool)$card->getArchived()) {
					return $this->l->t('skipped (card is already archived)');
				}
				$this->cardService->archive($cardId);
				return $this->l->t('card archived');
			}

			case 'unarchive_card': {
				$card = $this->cardMapper->find($cardId);
				if (!(bool)$card->getArchived()) {
					return $this->l->t('skipped (card is not archived)');
				}
				$this->cardService->unarchive($cardId);
				return $this->l->t('card un-archived');
			}

			case 'add_label': {
				$labelId = (int)($action['labelId'] ?? 0);
				if ($labelId <= 0) {
					throw new \RuntimeException($this->l->t('label not selected'));
				}
				$this->cardService->assignLabel($cardId, $labelId);
				return $this->l->t('label added');
			}

			case 'remove_label': {
				$labelId = (int)($action['labelId'] ?? 0);
				if ($labelId <= 0) {
					throw new \RuntimeException($this->l->t('label not selected'));
				}
				$this->cardService->removeLabel($cardId, $labelId);
				return $this->l->t('label removed');
			}

			case 'assign_user': {
				$userId = (string)($action['userId'] ?? '');
				if ($userId === '') {
					throw new \RuntimeException($this->l->t('user not selected'));
				}
				$this->assignmentService->assignUser($cardId, $userId);
				return $this->l->t('assigned to %s', ['user' => $userId]);
			}

			case 'unassign_user': {
				$userId = (string)($action['userId'] ?? '');
				if ($userId === '') {
					throw new \RuntimeException($this->l->t('user not selected'));
				}
				$this->assignmentService->unassignUser($cardId, $userId);
				return $this->l->t('unassigned %s', ['user' => $userId]);
			}

			case 'notify': {
				$users = array_values(array_filter((array)($action['users'] ?? []), static fn ($u) => is_string($u) && $u !== ''));
				if ($users === []) {
					throw new \RuntimeException($this->l->t('no notification recipients'));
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
						// The user may have disabled notifications
					}
				}
				return $this->l->t('notification sent to %s user(s)', ['count' => $sent]);
			}

			case 'send_email': {
				$users = array_values(array_filter((array)($action['users'] ?? []), static fn ($u) => is_string($u) && $u !== ''));
				if ($users === []) {
					throw new \RuntimeException($this->l->t('no email recipients'));
				}
				$card = $this->cardMapper->find($cardId);
				$boardId = $this->stackMapper->findBoardId((int)$card->getStackId()) ?? $cardBoardId;
				$link = $this->getCardUrl($boardId, $cardId);
				$ruleTitle = (string)$rule->getTitle();
				$cardTitle = (string)$card->getTitle();
				$subject = $this->l->t('Deck Flows: rule "%s" matched the card "%s"', [$ruleTitle, $cardTitle]);

				// Card details for the nicely formatted HTML mail
				$details = [];
				try {
					$details[] = $this->l->t('Board: %s', [(string)$this->boardMapper->find($boardId)->getTitle()]);
				} catch (\Throwable $e) {
				}
				try {
					$details[] = $this->l->t('List: %s', [(string)$this->stackMapper->find((int)$card->getStackId())->getTitle()]);
				} catch (\Throwable $e) {
				}
				$due = $card->getDuedate();
				if ($due instanceof \DateTimeInterface) {
					$details[] = $this->l->t('Due date: %s', [$due->format('Y-m-d H:i')]);
				} elseif (is_string($due) && $due !== '') {
					$details[] = $this->l->t('Due date: %s', [mb_substr($due, 0, 16)]);
				}
				$labelTitles = [];
				foreach ($this->labelMapper->findAssignedLabelsForCard($cardId) as $label) {
					$labelTitles[] = (string)$label->getTitle();
				}
				if ($labelTitles !== []) {
					$details[] = $this->l->t('Labels: %s', [implode(', ', $labelTitles)]);
				}
				$description = trim((string)$card->getDescription());
				if ($description !== '') {
					$description = mb_substr($description, 0, 240);
					if (mb_strlen((string)$card->getDescription()) > 240) {
						$description .= '…';
					}
					$details[] = $this->l->t('Description: %s', [$description]);
				}

				$template = $this->mailer->createEMailTemplate('deckflows.ruleMatched');
				$template->setSubject($subject);
				$template->addHeader();
				$template->addHeading($this->l->t('A Deck Flows rule matched your card'));
				$template->addBodyText($this->l->t('The rule "%s" was applied to the card "%s".', [$ruleTitle, $cardTitle]));
				foreach ($details as $detail) {
					$template->addBodyText($detail);
				}
				$template->addBodyButton($this->l->t('Open the card'), $link);
				$template->addFooter($this->l->t('This email was sent automatically by Deck Flows.'));

				$sent = 0;
				$noAddress = 0;
				foreach ($users as $recipient) {
					$user = $this->userManager->get($recipient);
					$email = $user?->getEMailAddress();
					if ($email === null || $email === '') {
						$noAddress++;
						continue;
					}
					try {
						$message = $this->mailer->createMessage();
						$message->setTo([$email => $user->getDisplayName()]);
						$message->setSubject($subject);
						$message->setHtmlBody($template->renderHtml());
						$message->setPlainBody($template->renderText());
						$this->mailer->send($message);
						$sent++;
					} catch (\Throwable $e) {
						// SMTP delivery failed for this recipient
					}
				}

				$note = $this->l->t('email sent to %s user(s)', ['count' => $sent]);
				if ($noAddress > 0) {
					$note .= ' ' . $this->l->t('(%s user(s) have no email address)', ['count' => $noAddress]);
				}
				return $note;
			}

			default:
				throw new \RuntimeException($this->l->t('unknown action type: %s', ['type' => $type]));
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
