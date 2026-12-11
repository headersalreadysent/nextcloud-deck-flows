<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Service;

use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\StackMapper;
use OCA\DeckFlows\Db\Rule;
use OCA\DeckFlows\Db\RuleMapper;
use OCA\DeckFlows\Db\RuleRunMapper;
use OCA\DeckFlows\RuleDefinition;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Evaluates the time-based rules ("when N days have passed since the done /
 * due / start / creation / update date, do X"). Runs from the hourly
 * background job or from occ (deckflows:time-rules).
 */
class TimeRuleService {
	public function __construct(
		private RuleMapper $ruleMapper,
		private RuleRunMapper $runMapper,
		private RuleMatcher $matcher,
		private RuleExecutor $executor,
		private CardMapper $cardMapper,
		private StackMapper $stackMapper,
		private IDBConnection $db,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @return array{rules: int, actions: int} number of evaluated rules and triggered executions
	 */
	public function runAll(): array {
		$summary = ['rules' => 0, 'actions' => 0];
		foreach ($this->ruleMapper->findAllRules() as $rule) {
			if (!$rule->getEnabled() || $rule->getTriggerType() !== RuleDefinition::TRIGGER_TIME_ELAPSED) {
				continue;
			}
			try {
				$summary['actions'] += $this->runRule($rule);
				$summary['rules']++;
			} catch (\Throwable $e) {
				$this->logger->error('Deck Flows: time-based rule "' . $rule->getTitle() . '" failed: ' . $e->getMessage(), ['exception' => $e]);
			}
		}
		return $summary;
	}

	/**
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 */
	public function runRuleById(int $ruleId): int {
		$rule = $this->ruleMapper->find($ruleId);
		if ($rule->getTriggerType() !== RuleDefinition::TRIGGER_TIME_ELAPSED) {
			throw new \RuntimeException('Rule #' . $ruleId . ' is not a time-based rule (trigger: ' . $rule->getTriggerType() . ')');
		}
		return $this->runRule($rule);
	}

	/**
	 * @return int number of rule executions triggered for this rule
	 */
	public function runRule(Rule $rule): int {
		$boardId = (int)$rule->getBoardId();
		if ($boardId <= 0) {
			// Cannot happen through the UI (validation requires a board); guard anyway
			$this->logger->warning('Deck Flows: time-based rule "' . $rule->getTitle() . '" has no source board, skipped');
			return 0;
		}

		$cards = $this->cardsFor($rule);

		$ruleId = (int)$rule->getId();
		$triggered = 0;
		foreach ($cards as $card) {
			$cardId = (int)$card->getId();
			if ((int)$card->getDeletedAt() > 0) {
				continue;
			}

			$window = $this->matcher->matchesTime($rule, $card);
			if ($window === null) {
				continue;
			}

			// Fire at most once per occurrence: skip when the rule already ran
			// successfully at/after the moment it became true for this card
			// (e.g. a new "done" timestamp resets this and the rule can fire again).
			if ($this->runMapper->hasOkRunSince($ruleId, $cardId, $window['at'])) {
				continue;
			}

			$this->executor->execute($rule, $cardId, $boardId, 'cron');
			$triggered++;
		}
		return $triggered;
	}

	/** Cards inspected for a rule (archived cards only for un-archive rules) */
	private function cardsFor(Rule $rule): array {
		$boardId = (int)$rule->getBoardId();
		$inspectArchived = false;
		foreach ($rule->getActionsArray() as $action) {
			if (($action['type'] ?? '') === RuleDefinition::ACTION_UNARCHIVE_CARD) {
				$inspectArchived = true;
				break;
			}
		}

		$cards = [];
		if ($inspectArchived) {
			foreach ($this->stackMapper->findAll($boardId) as $stack) {
				$cards = array_merge($cards, $this->cardMapper->findAllArchived((int)$stack->getId()));
			}
		} else {
			$cards = $this->activeCards($boardId);
		}
		return $cards;
	}

	/**
	 * Deck's CardMapper::findAllByBoardId() joins deck_boards and compares an
	 * unqualified "archived" column (ambiguous on PostgreSQL), and its order
	 * by "lastmodified" does not match the real "last_modified" column. Get
	 * the stack ids first and query the single deck_cards table instead.
	 *
	 * @return \OCA\Deck\Db\Card[]
	 */
	private function activeCards(int $boardId): array {
		$stackIds = array_map(
			static fn ($stack): int => (int)$stack->getId(),
			$this->stackMapper->findAll($boardId),
		);
		if ($stackIds === []) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('deck_cards')
			->where($qb->expr()->in('stack_id', $qb->createNamedParameter($stackIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->eq('archived', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->eq('deleted_at', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->orderBy('last_modified')
			->addOrderBy('id');
		$rows = $qb->executeQuery()->fetchAll();
		return array_map(
			static fn (array $row): \OCA\Deck\Db\Card => \OCA\Deck\Db\Card::fromRow($row),
			$rows,
		);
	}

	/**
	 * Explain, without executing anything, why a time-based rule would or
	 * would not fire right now. Used by occ deckflows:time-rules --dry-run.
	 *
	 * @return array{id: int, title: string, enabled: bool, boardId: int, cards: int, wouldFire: int, alreadyRan: int, reasons: array<string, int>, samples: list<array{id: int, title: string, verdict: string, reason: string}>}
	 */
	public function explainRule(Rule $rule): array {
		$boardId = (int)$rule->getBoardId();
		$result = [
			'id' => (int)$rule->getId(),
			'title' => $rule->getTitle(),
			'enabled' => $rule->getEnabled(),
			'boardId' => $boardId,
			'cards' => 0,
			'wouldFire' => 0,
			'alreadyRan' => 0,
			'reasons' => [],
			'samples' => [],
		];

		if (!$result['enabled']) {
			$result['reasons']['rule is disabled'] = 1;
			return $result;
		}
		if ($boardId <= 0) {
			$result['reasons']['rule has no source board'] = 1;
			return $result;
		}

		$ruleId = (int)$rule->getId();
		foreach ($this->cardsFor($rule) as $card) {
			$result['cards']++;
			$cardId = (int)$card->getId();
			if ((int)$card->getDeletedAt() > 0) {
				$result['reasons']['card is deleted'] = ($result['reasons']['card is deleted'] ?? 0) + 1;
				continue;
			}

			$explain = $this->matcher->explainTime($rule, $card);
			if (!$explain['ok']) {
				$reason = $explain['reason'];
				$result['reasons'][$reason] = ($result['reasons'][$reason] ?? 0) + 1;
				if (count($result['samples']) < 8) {
					$result['samples'][] = ['id' => $cardId, 'title' => $card->getTitle(), 'verdict' => 'NO', 'reason' => $reason];
				}
				continue;
			}

			if ($this->runMapper->hasOkRunSince($ruleId, $cardId, $explain['at'])) {
				$result['alreadyRan']++;
				$reason = 'already ran for this occurrence';
				$result['reasons'][$reason] = ($result['reasons'][$reason] ?? 0) + 1;
				$verdict = 'DONE';
			} else {
				$result['wouldFire']++;
				$verdict = 'WOULD FIRE';
			}
			if (count($result['samples']) < 8) {
				$result['samples'][] = ['id' => $cardId, 'title' => $card->getTitle(), 'verdict' => $verdict, 'reason' => $explain['reason']];
			}
		}
		return $result;
	}

	/** @return list<array{id: int, title: string, enabled: bool, boardId: int, cards: int, wouldFire: int, alreadyRan: int, reasons: array<string, int>, samples: list<array{id: int, title: string, verdict: string, reason: string}>}> */
	public function explainAll(): array {
		$out = [];
		foreach ($this->ruleMapper->findAllRules() as $rule) {
			if ($rule->getTriggerType() !== RuleDefinition::TRIGGER_TIME_ELAPSED) {
				continue;
			}
			$out[] = $this->explainRule($rule);
		}
		return $out;
	}

	public function explainById(int $ruleId): array {
		return $this->explainRule($this->ruleMapper->find($ruleId));
	}
}
