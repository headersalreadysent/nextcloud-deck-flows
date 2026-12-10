<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Service;

use OCA\Deck\Db\AssignmentMapper;
use OCA\Deck\Db\Card;
use OCA\Deck\Db\LabelMapper;
use OCA\DeckFlows\Db\Rule;
use OCA\DeckFlows\RuleDefinition;

/**
 * Decides whether a rule's trigger conditions (triggerConfig) apply to a card.
 */
class RuleMatcher {
	public function __construct(
		private LabelMapper $labelMapper,
		private AssignmentMapper $assignmentMapper,
	) {
	}

	public function matches(Rule $rule, Card $card, ?Card $before): bool {
		$config = $rule->getTriggerConfigArray();

		// Source stack filter (the card's current stack at event time)
		$stackIds = array_map('intval', (array)($config['stackIds'] ?? []));
		if ($stackIds !== [] && !in_array((int)$card->getStackId(), $stackIds, true)) {
			return false;
		}

		// Title filter
		$titleContains = trim((string)($config['titleContains'] ?? ''));
		if ($titleContains !== '' && mb_stripos((string)$card->getTitle(), $titleContains) === false) {
			return false;
		}

		// Label filter: the card must have ALL of these labels
		$labelIds = array_map('intval', (array)($config['labelIds'] ?? []));
		if ($labelIds !== []) {
			$assigned = [];
			foreach ($this->labelMapper->findAssignedLabelsForCard((int)$card->getId()) as $label) {
				$assigned[] = (int)$label->getId();
			}
			foreach ($labelIds as $labelId) {
				if (!in_array($labelId, $assigned, true)) {
					return false;
				}
			}
		}

		// Assignee filter
		$assignedTo = trim((string)($config['assignedTo'] ?? ''));
		if ($assignedTo !== '') {
			$participants = [];
			foreach ($this->assignmentMapper->findAll((int)$card->getId()) as $assignment) {
				$participants[] = $assignment->getParticipant();
			}
			if (!in_array($assignedTo, $participants, true)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Time-based evaluation for TRIGGER_TIME_ELAPSED rules: the standard
	 * conditions (stack/label/title/assignee) plus the done-state filter and
	 * "N days after/before a card date".
	 *
	 * @return array{at: int}|null null when the rule does not apply; otherwise
	 *                             the timestamp at which this occurrence fired
	 *                             (used to run at most once per occurrence)
	 */
	public function matchesTime(Rule $rule, Card $card): ?array {
		if (!$this->matches($rule, $card, null)) {
			return null;
		}
		$config = $rule->getTriggerConfigArray();

		$doneAt = $this->toTimestamp($card->getDone());
		$state = (string)($config['doneState'] ?? 'any');
		if ($state === 'done' && $doneAt === 0) {
			return null;
		}
		if ($state === 'undone' && $doneAt > 0) {
			return null;
		}

		$field = (string)($config['timeField'] ?? 'done');
		if (!in_array($field, RuleDefinition::TIME_FIELDS, true)) {
			$field = 'done';
		}
		$reference = match ($field) {
			'done' => $doneAt,
			'due' => $this->toTimestamp($card->getDuedate()),
			'start' => $this->toTimestamp($card->getStartdate()),
			'created' => (int)$card->getCreatedAt(),
			default => (int)$card->getLastModified(),
		};
		if ($reference <= 0) {
			// The card has no such date (e.g. no due date set)
			return null;
		}

		$offset = max(0, (int)($config['timeDays'] ?? 7)) * 86400;
		$direction = (string)($config['timeDirection'] ?? 'after');
		$at = ($direction === 'before') ? $reference - $offset : $reference + $offset;

		if (time() < $at) {
			return null;
		}
		return ['at' => $at];
	}

	private function toTimestamp(mixed $value): int {
		if ($value instanceof \DateTimeInterface) {
			return $value->getTimestamp();
		}
		if (is_int($value)) {
			return $value;
		}
		if (is_string($value) && $value !== '') {
			$ts = strtotime($value);
			return $ts !== false ? $ts : 0;
		}
		return 0;
	}
}
