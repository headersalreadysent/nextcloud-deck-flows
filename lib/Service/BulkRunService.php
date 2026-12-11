<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Service;

use OCA\Deck\Db\BoardMapper;
use OCA\Deck\Db\Card;
use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\StackMapper;
use OCA\DeckFlows\Db\Rule;
use OCA\DeckFlows\Db\RuleMapper;
use OCA\DeckFlows\Db\RuleRunMapper;
use OCA\DeckFlows\RuleDefinition;

/**
 * "Run now on all cards": applies a rule to the existing cards, not just to
 * future Deck events. Useful after creating a rule when older cards should be
 * processed too.
 *
 * A card that already has a successful run of this rule is skipped, so
 * pressing the button twice never sends duplicate notifications/e-mails.
 * Stacks are read through Deck's own single-table mappers (no joins).
 */
class BulkRunService {
	/** Hard cap per board so a single click cannot time out the web request */
	private const MAX_CARDS_PER_BOARD = 500;

	public function __construct(
		private RuleMapper $ruleMapper,
		private RuleMatcher $matcher,
		private RuleExecutor $executor,
		private CardMapper $cardMapper,
		private StackMapper $stackMapper,
		private BoardMapper $boardMapper,
		private RuleRunMapper $runMapper,
		private TimeRuleService $timeRules,
	) {
	}

	/**
	 * @return array{applied: int, skipped: int, truncated: bool}
	 */
	public function run(Rule $rule, string $actor): array {
		// Time rules already scan every card of their board(s).
		if ($rule->getTriggerType() === RuleDefinition::TRIGGER_TIME_ELAPSED) {
			$applied = $this->timeRules->runRule($rule);
			return ['applied' => $applied, 'skipped' => 0, 'truncated' => false];
		}

		$ruleId = (int)$rule->getId();
		$boardId = (int)$rule->getBoardId();
		$boardIds = $boardId > 0
			? [$boardId]
			: array_map(static fn ($board): int => (int)$board->getId(), $this->boardMapper->findAllForUser((string)$rule->getCreator()));

		$result = ['applied' => 0, 'skipped' => 0, 'truncated' => false];
		foreach ($boardIds as $bid) {
			$count = 0;
			foreach ($this->cardsForBoard($bid, $rule->getTriggerType()) as $card) {
				if ($count >= self::MAX_CARDS_PER_BOARD) {
					$result['truncated'] = true;
					break;
				}
				$count++;
				$cardId = (int)$card->getId();
				if ((int)$card->getDeletedAt() > 0
					|| !$this->stateMatches($rule->getTriggerType(), $card)
					|| !$this->matcher->matches($rule, $card, null)
					|| $this->runMapper->hasOkRunSince($ruleId, $cardId, 0)) {
					$result['skipped']++;
					continue;
				}
				$this->executor->execute($rule, $cardId, $bid, $actor);
				$result['applied']++;
			}
		}
		return $result;
	}

	/** @return \OCA\Deck\Db\Card[] */
	private function cardsForBoard(int $boardId, string $trigger): array {
		$archived = $trigger === RuleDefinition::TRIGGER_CARD_ARCHIVED;
		$cards = [];
		foreach ($this->stackMapper->findAll($boardId) as $stack) {
			$stackId = (int)$stack->getId();
			$cards = array_merge($cards, $archived
				? $this->cardMapper->findAllArchived($stackId)
				: $this->cardMapper->findAllByStack($stackId));
		}
		return $cards;
	}

	/** Does the card currently satisfy the trigger's state (for a backfill)? */
	private function stateMatches(string $trigger, Card $card): bool {
		$doneAt = $card->getDone();
		$done = $doneAt instanceof \DateTimeInterface || (is_string($doneAt) && $doneAt !== '') || (is_int($doneAt) && $doneAt > 0);
		return match ($trigger) {
			RuleDefinition::TRIGGER_CARD_DONE => $done,
			RuleDefinition::TRIGGER_CARD_UNDONE => !$done,
			RuleDefinition::TRIGGER_CARD_ARCHIVED, RuleDefinition::TRIGGER_CARD_UNARCHIVED => true, // already selected by cardsForBoard()
			default => true, // created/moved/updated: no persistent state, apply to all cards
		};
	}
}
