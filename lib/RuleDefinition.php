<?php

declare(strict_types=1);

namespace OCA\DeckFlows;

/**
 * Supported trigger and action types.
 */
final class RuleDefinition {
	// Triggers (via Deck's CardUpdatedEvent/CardCreatedEvent)
	public const TRIGGER_CARD_DONE = 'card_done';
	public const TRIGGER_CARD_UNDONE = 'card_undone';
	public const TRIGGER_CARD_CREATED = 'card_created';
	public const TRIGGER_CARD_MOVED = 'card_moved';
	public const TRIGGER_CARD_ARCHIVED = 'card_archived';
	public const TRIGGER_CARD_UNARCHIVED = 'card_unarchived';
	public const TRIGGER_CARD_UPDATED = 'card_updated';
	// Time-based trigger, evaluated periodically (background job / occ)
	public const TRIGGER_TIME_ELAPSED = 'time_elapsed';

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
			self::TRIGGER_TIME_ELAPSED,
		];
	}

	// Actions
	public const ACTION_MOVE_TO_STACK = 'move_to_stack';
	public const ACTION_MARK_DONE = 'mark_done';
	public const ACTION_MARK_UNDONE = 'mark_undone';
	public const ACTION_ADD_LABEL = 'add_label';
	public const ACTION_REMOVE_LABEL = 'remove_label';
	public const ACTION_ASSIGN_USER = 'assign_user';
	public const ACTION_UNASSIGN_USER = 'unassign_user';
	public const ACTION_ARCHIVE_CARD = 'archive_card';
	public const ACTION_UNARCHIVE_CARD = 'unarchive_card';
	public const ACTION_NOTIFY = 'notify';
	public const ACTION_SEND_EMAIL = 'send_email';

	/** @return list<string> */
	public static function actions(): array {
		return [
			self::ACTION_MOVE_TO_STACK,
			self::ACTION_MARK_DONE,
			self::ACTION_MARK_UNDONE,
			self::ACTION_ARCHIVE_CARD,
			self::ACTION_UNARCHIVE_CARD,
			self::ACTION_ADD_LABEL,
			self::ACTION_REMOVE_LABEL,
			self::ACTION_ASSIGN_USER,
			self::ACTION_UNASSIGN_USER,
			self::ACTION_NOTIFY,
			self::ACTION_SEND_EMAIL,
		];
	}

	// triggerConfig keys of the TRIGGER_TIME_ELAPSED trigger
	public const TIME_FIELDS = ['done', 'due', 'start', 'created', 'updated'];
	public const TIME_DIRECTIONS = ['after', 'before'];
	public const TIME_DONE_STATES = ['any', 'done', 'undone'];

	/**
	 * Returns which keys are valid inside a trigger's conditions (triggerConfig).
	 *
	 * @return array<string, string> field => type
	 */
	public static function triggerConditionFields(): array {
		return [
			// match conditions (optional)
			'labelIds' => 'array',   // labels the card is required to have (AND)
			'stackIds' => 'array',   // source stacks the card is required to be in
			'titleContains' => 'string',
			'assignedTo' => 'string',
			// time-based conditions (TRIGGER_TIME_ELAPSED only)
			'timeField' => 'string',      // done|due|start|created|updated
			'timeDirection' => 'string',  // after|before
			'timeDays' => 'int',
			'doneState' => 'string',      // any|done|undone
		];
	}
}
