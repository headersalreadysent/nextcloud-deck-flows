<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Service;

use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\StackMapper;
use OCA\DeckFlows\Db\Rule;
use OCA\DeckFlows\Db\RuleMapper;
use OCA\DeckFlows\Db\RuleRunMapper;
use OCA\DeckFlows\RuleDefinition;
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

		// Un-archive rules inspect the archived cards, all others the active ones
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
			$cards = $this->cardMapper->findAllByBoardId($boardId);
		}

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
}
