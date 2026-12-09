<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Listener;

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
 * Deck kart olaylarını dinler, eşleşen kuralları çalıştırır.
 */
class CardEventListener implements IEventListener {
	/**
	 * Yürütme sırasında Deck'in kendi tetiklediği iç olaylarda tekrar girmeyi önler.
	 */
	public static bool $executing = false;

	public function __construct(
		private RuleMapper $ruleMapper,
		private RuleMatcher $matcher,
		private RuleExecutor $executor,
		private StackMapper $stackMapper,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (self::$executing) {
			// Kendi eylemlerimizin tetiklediği olayları yok say (döngü koruması)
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

			// Hızlı çık: bu board için etkin kural yoksa hiçbir şey yapma
			$rules = $this->ruleMapper->findEnabledForBoard($boardId);
			if ($rules === []) {
				return;
			}

			$before = $event instanceof CardUpdatedEvent ? $event->getCardBefore() : null;
			$actor = $this->userSession->getUser()?->getUID() ?? '';

			foreach ($rules as $rule) {
				// Global kurallar (board_id=0) her boardda çalışır; board kuralları yalnızca kendi boardunda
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
			}
		} catch (\Throwable $e) {
			// Deck akışını asla bozma
			$this->logger->error('Deck Flows: kart olayı işlenirken hata: ' . $e->getMessage(), ['exception' => $e]);
		}
	}

	/**
	 * Olaydan tetikleyici tür listesi çıkarır (bir olay birden fazla tetikleyici üretebilir,
	 * ör. done işaretlenip aynı anda taşınması).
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
			// Etiket/atama değişiklikleri gibi "before" içermeyen olaylar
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
