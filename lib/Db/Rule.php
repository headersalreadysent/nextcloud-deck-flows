<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Bir iş akışı kuralı.
 *
 * triggerConfig ve actions veritabanında JSON metin olarak saklanır.
 * QBMapper getTriggerConfig()/getActions() getter'larını doğrudan kullandığı
 * için bu getter'lar DB'ye uygun şekilde daima string döndürür;
 * uygulama tarafı *Array erişimlerini kullanır.
 *
 * @method string getCreator()
 * @method void setCreator(string $creator)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method int getBoardId()  0 = tüm boardlar (yalnızca yönetici)
 * @method void setBoardId(int $boardId)
 * @method string getTriggerType()
 * @method void setTriggerType(string $triggerType)
 * @method bool getEnabled()
 * @method void setEnabled(bool $enabled)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
class Rule extends Entity {
	/** @var string */
	protected $creator;
	/** @var string */
	protected $title;
	/** @var int */
	protected $boardId;
	/** @var string */
	protected $triggerType;
	/** @var string|null ham JSON (DB değeri) */
	protected $triggerConfig;
	/** @var string|null ham JSON (DB değeri) */
	protected $actions;
	/** @var bool */
	protected $enabled;
	/** @var int */
	protected $createdAt;
	/** @var int */
	protected $updatedAt;

	public function __construct() {
		$this->addType('creator', 'string');
		$this->addType('title', 'string');
		$this->addType('boardId', 'integer');
		$this->addType('triggerType', 'string');
		$this->addType('enabled', 'boolean');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}

	/* --- DB erişimleri (QBMapper bunları kullanır, string olmalı) --- */

	public function getTriggerConfig(): ?string {
		return $this->triggerConfig;
	}

	public function setTriggerConfig(?string $json): void {
		$this->triggerConfig = $json;
		$this->markFieldUpdated('triggerConfig');
	}

	public function getActions(): ?string {
		return $this->actions;
	}

	public function setActions(?string $json): void {
		$this->actions = $json;
		$this->markFieldUpdated('actions');
	}

	/* --- Uygulama erişimleri (dizi) --- */

	/**
	 * @return array<string, mixed>
	 */
	public function getTriggerConfigArray(): array {
		return $this->decode($this->triggerConfig);
	}

	/**
	 * @param array<string, mixed> $config
	 */
	public function setTriggerConfigArray(array $config): void {
		$this->setTriggerConfig(json_encode($config, JSON_UNESCAPED_UNICODE) ?: null);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function getActionsArray(): array {
		$actions = $this->decode($this->actions);
		// Tek nesne case'i: [{"type":...}] yerine {"type":...} saklanmışsa
		return isset($actions['type']) ? [$actions] : array_values(array_filter($actions, 'is_array'));
	}

	/**
	 * @param list<array<string, mixed>> $actions
	 */
	public function setActionsArray(array $actions): void {
		$this->setActions(json_encode($actions, JSON_UNESCAPED_UNICODE) ?: null);
	}

	/**
	 * @return array<string, mixed>
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'creator' => $this->getCreator(),
			'title' => $this->getTitle(),
			'boardId' => (int)$this->getBoardId(),
			'triggerType' => $this->getTriggerType(),
			'triggerConfig' => $this->getTriggerConfigArray(),
			'actions' => $this->getActionsArray(),
			'enabled' => (bool)$this->getEnabled(),
			'createdAt' => (int)$this->getCreatedAt(),
			'updatedAt' => (int)$this->getUpdatedAt(),
		];
	}

	/**
	 * @return array<mixed>
	 */
	private function decode(?string $json): array {
		if ($json === null || $json === '') {
			return [];
		}
		$decoded = json_decode($json, true);
		return is_array($decoded) ? $decoded : [];
	}
}
