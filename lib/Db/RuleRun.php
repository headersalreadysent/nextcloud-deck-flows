<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Bir kural çalıştırmasının günlük kaydı.
 *
 * @method int getRuleId()
 * @method void setRuleId(int $ruleId)
 * @method int getCardId()
 * @method void setCardId(int $cardId)
 * @method string getActor()
 * @method void setActor(string $actor)
 * @method string getStatus() ok|skipped|error
 * @method void setStatus(string $status)
 * @method string getMessage()
 * @method void setMessage(string $message)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class RuleRun extends Entity {
	/** @var int */
	protected $ruleId;
	/** @var int */
	protected $cardId;
	/** @var string */
	protected $actor;
	/** @var string */
	protected $status;
	/** @var string */
	protected $message;
	/** @var int */
	protected $createdAt;

	public function __construct() {
		$this->addType('ruleId', 'integer');
		$this->addType('cardId', 'integer');
		$this->addType('actor', 'string');
		$this->addType('status', 'string');
		$this->addType('message', 'string');
		$this->addType('createdAt', 'integer');
	}

	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'ruleId' => (int)$this->getRuleId(),
			'cardId' => (int)$this->getCardId(),
			'actor' => $this->getActor(),
			'status' => $this->getStatus(),
			'message' => $this->getMessage(),
			'createdAt' => (int)$this->getCreatedAt(),
		];
	}
}
