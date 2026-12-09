<?php

declare(strict_types=1);

namespace OCA\DeckFlows;

/**
 * Desteklenen tetikleyici ve eylem türleri.
 */
final class RuleDefinition {
	// Tetikleyiciler (Deck CardUpdatedEvent/CardCreatedEvent üzerinden)
	public const TRIGGER_CARD_DONE = 'card_done';
	public const TRIGGER_CARD_UNDONE = 'card_undone';
	public const TRIGGER_CARD_CREATED = 'card_created';
	public const TRIGGER_CARD_MOVED = 'card_moved';
	public const TRIGGER_CARD_ARCHIVED = 'card_archived';
	public const TRIGGER_CARD_UNARCHIVED = 'card_unarchived';
	public const TRIGGER_CARD_UPDATED = 'card_updated';

	/** @return list<string> */
	public static function triggers(): array {
		return [
			self::TRIGGER_CARD_DONE,
			self::TRIGGER_CARD_UNDONE,
			self::TRIGGER_CARD_CREATED,
			self::TRIGGER_CARD_MOVED,
			self::TRIGGER_CARD_ARCHIVED,
			self::TRIGGER_CARD_UNARCHIVED,
			self::TRIGGER_CARD_UPDATED,
		];
	}

	// Eylemler
	public const ACTION_MOVE_TO_STACK = 'move_to_stack';
	public const ACTION_MARK_DONE = 'mark_done';
	public const ACTION_MARK_UNDONE = 'mark_undone';
	public const ACTION_ADD_LABEL = 'add_label';
	public const ACTION_REMOVE_LABEL = 'remove_label';
	public const ACTION_ASSIGN_USER = 'assign_user';
	public const ACTION_UNASSIGN_USER = 'unassign_user';
	public const ACTION_NOTIFY = 'notify';

	/** @return list<string> */
	public static function actions(): array {
		return [
			self::ACTION_MOVE_TO_STACK,
			self::ACTION_MARK_DONE,
			self::ACTION_MARK_UNDONE,
			self::ACTION_ADD_LABEL,
			self::ACTION_REMOVE_LABEL,
			self::ACTION_ASSIGN_USER,
			self::ACTION_UNASSIGN_USER,
			self::ACTION_NOTIFY,
		];
	}

	/**
	 * Bir tetikleyicinin koşulları (triggerConfig) içinde hangi anahtarların geçerli olduğunu döner.
	 *
	 * @return array<string, string> alan => tip
	 */
	public static function triggerConditionFields(): array {
		return [
			// eşleşme koşulları (opsiyonel)
			'labelIds' => 'array',   // kartın sahip olması istenen etiketler (AND)
			'stackIds' => 'array',   // kartın bulunması istenen kaynak listeler
			'titleContains' => 'string',
			'assignedTo' => 'string',
		];
	}
}
