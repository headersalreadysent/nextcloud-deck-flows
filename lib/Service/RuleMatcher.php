<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Service;

use OCA\Deck\Db\AssignmentMapper;
use OCA\Deck\Db\Card;
use OCA\Deck\Db\LabelMapper;
use OCA\DeckFlows\Db\Rule;

/**
 * Kuralın tetikleyici koşullarının (triggerConfig) karta uygulanıp uygulanmayacağına karar verir.
 */
class RuleMatcher {
	public function __construct(
		private LabelMapper $labelMapper,
		private AssignmentMapper $assignmentMapper,
	) {
	}

	public function matches(Rule $rule, Card $card, ?Card $before): bool {
		$config = $rule->getTriggerConfigArray();

		// Kaynak/hedef liste filtresi (kartın olay anındaki güncel listesi)
		$stackIds = array_map('intval', (array)($config['stackIds'] ?? []));
		if ($stackIds !== [] && !in_array((int)$card->getStackId(), $stackIds, true)) {
			return false;
		}

		// Başlık filtresi
		$titleContains = trim((string)($config['titleContains'] ?? ''));
		if ($titleContains !== '' && mb_stripos((string)$card->getTitle(), $titleContains) === false) {
			return false;
		}

		// Etiket filtresi: kartın bu etiketlerin TAMAMINA sahip olması gerekir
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

		// Atanan kullanıcı filtresi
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
