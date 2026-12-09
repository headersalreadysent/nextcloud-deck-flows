<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Service;

use OCA\Deck\Db\AssignmentMapper;
use OCA\Deck\Db\Card;
use OCA\Deck\Db\LabelMapper;
use OCA\DeckFlows\Db\Rule;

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
}
