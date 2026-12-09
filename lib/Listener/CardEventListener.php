<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Listener;

use OCA\Deck\Db\Card;
use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\StackMapper;
use OCA\Deck\Event\CardCreatedEvent;
use OCA\Deck\Event\CardUpdatedEvent;
use OCA\DeckFlows\Db\RuleMapper;
use OCA\DeckFlows\Service\RuleExecutor;
use OCA\DeckFlows\Service\RuleMatcher;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Listens to Deck card events and runs the matching rules.
 */
class CardEventListener implements IEventListener {
	/**
	 * Prevents re-entrancy on the internal events triggered by Deck itself
	 * while our actions are executing.
	 */
	public static bool $executing = false;

	public function __construct(
		private RuleMapper $ruleMapper,
		private RuleMatcher $matcher,
		private RuleExecutor $executor,
		private CardMapper $cardMapper,
		private StackMapper $stackMapper,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (self::$executing) {
			// Ignore events triggered by our own actions (loop guard)
			return;
		}

		try {
			$triggers = $this->resolveTriggers($event);
			if ($triggers === []) {
				return;
			}

			$card = $event->getCard();
			$boardId = $this->stackMapper->findBoardId((int)$card->getStackId());
			if ($boardId === null) {
				return;
			}

			// Fast exit: do nothing when no enabled rule exists for this board
			$rules = $this->ruleMapper->findEnabledForBoard($boardId);
			if ($rules === []) {
				return;
			}

			$before = $event instanceof CardUpdatedEvent ? $event->getCardBefore() : null;
			$actor = $this->userSession->getUser()?->getUID() ?? '';

			$executed = false;
			foreach ($rules as $rule) {
				// Global rules (board_id=0) run on every board; board rules only on their own board
				if ((int)$rule->getBoardId() !== 0 && (int)$rule->getBoardId() !== $boardId) {
					continue;
				}
				if (!in_array($rule->getTriggerType(), $triggers, true)) {
					continue;
				}
				if (!$this->matcher->matches($rule, $card, $before)) {
					continue;
				}
				$this->executor->execute($rule, (int)$card->getId(), $boardId, $actor);
				$executed = true;
			}

			if ($executed) {
				$this->syncCardState($card);
			}
		} catch (\Throwable $e) {
			// Never break the Deck flow
			$this->logger->error('Deck Flows: error while handling card event: ' . $e->getMessage(), ['exception' => $e]);
		}
	}

	/**
	 * Reflects the post-rule database state in the event's card entity.
	 *
	 * Deck serializes this very object into the API response of the request
	 * that triggered the event (e.g. "mark done"). Without this sync, the
	 * response would still describe the card's pre-rule stack and the
	 * initiating user's Deck view would keep showing the card at its old
	 * place until Deck's periodic change polling catches up.
	 */
	private function syncCardState(Card $card): void {
		try {
			$fresh = $this->cardMapper->find((int)$card->getId());
		} catch (\Throwable $e) {
			return;
		}
		$card->setStackId((int)$fresh->getStackId());
		$card->setOrder((int)$fresh->getOrder());
		$card->setDone($fresh->getDone());
		$card->setArchived((bool)$fresh->getArchived());
	}

	/**
	 * Derives the list of trigger types from an event (a single event can
	 * produce multiple triggers, e.g. done and moved at the same time).
	 *
	 * @return list<string>
	 */
	private function resolveTriggers(Event $event): array {
		if ($event instanceof CardCreatedEvent) {
			return ['card_created'];
		}

		if (!$event instanceof CardUpdatedEvent) {
			return [];
		}

		$card = $event->getCard();
		$before = $event->getCardBefore();

		if ($before === null) {
			// Events without a "before" state, e.g. label/assignment changes
			return ['card_updated'];
		}

		$triggers = ['card_updated'];

		$doneBefore = $this->toTimestamp($before->getDone());
		$doneAfter = $this->toTimestamp($card->getDone());
		if ($doneBefore === 0 && $doneAfter > 0) {
			$triggers[] = 'card_done';
		} elseif ($doneBefore > 0 && $doneAfter === 0) {
			$triggers[] = 'card_undone';
		}

		if ((int)$before->getStackId() !== (int)$card->getStackId()) {
			$triggers[] = 'card_moved';
		}

		$archivedBefore = (bool)$before->getArchived();
		$archivedAfter = (bool)$card->getArchived();
		if (!$archivedBefore && $archivedAfter) {
			$triggers[] = 'card_archived';
		} elseif ($archivedBefore && !$archivedAfter) {
			$triggers[] = 'card_unarchived';
		}

		return $triggers;
	}

	private function toTimestamp(mixed $done): int {
		if ($done instanceof \DateTimeInterface) {
			return $done->getTimestamp();
		}
		if (is_int($done)) {
			return $done;
		}
		if (is_string($done) && $done !== '') {
			$ts = strtotime($done);
			return $ts !== false ? $ts : 0;
		}
		return 0;
	}
}
