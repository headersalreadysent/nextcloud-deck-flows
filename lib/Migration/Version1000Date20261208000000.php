<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1000Date20261208000000 extends SimpleMigrationStep {
	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 */
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('deck_flows_rules')) {
			$table = $schema->createTable('deck_flows_rules');
			$table->addColumn('id', Types::INTEGER, [
				'autoincrement' => true,
				'notnull' => true,
			]);
			$table->addColumn('creator', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('title', Types::STRING, [
				'notnull' => true,
				'length' => 200,
			]);
			$table->addColumn('board_id', Types::INTEGER, [
				'notnull' => true,
				'default' => 0,
			]);
			$table->addColumn('trigger_type', Types::STRING, [
				'notnull' => true,
				'length' => 32,
			]);
			$table->addColumn('trigger_config', Types::TEXT, [
				'notnull' => false,
			]);
			$table->addColumn('actions', Types::TEXT, [
				'notnull' => false,
			]);
			$table->addColumn('enabled', Types::BOOLEAN, [
				'notnull' => true,
				'default' => true,
			]);
			$table->addColumn('created_at', Types::INTEGER, [
				'notnull' => true,
				'default' => 0,
			]);
			$table->addColumn('updated_at', Types::INTEGER, [
				'notnull' => true,
				'default' => 0,
			]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['creator'], 'df_rules_creator_idx');
			$table->addIndex(['board_id'], 'df_rules_board_idx');
			$table->addIndex(['enabled'], 'df_rules_enabled_idx');
		}

		if (!$schema->hasTable('deck_flows_runs')) {
			$table = $schema->createTable('deck_flows_runs');
			$table->addColumn('id', Types::INTEGER, [
				'autoincrement' => true,
				'notnull' => true,
			]);
			$table->addColumn('rule_id', Types::INTEGER, [
				'notnull' => true,
			]);
			$table->addColumn('card_id', Types::INTEGER, [
				'notnull' => true,
			]);
			$table->addColumn('actor', Types::STRING, [
				'notnull' => true,
				'length' => 64,
				'default' => '',
			]);
			$table->addColumn('status', Types::STRING, [
				'notnull' => true,
				'length' => 16,
			]);
			$table->addColumn('message', Types::STRING, [
				'notnull' => false,
				'length' => 512,
			]);
			$table->addColumn('created_at', Types::INTEGER, [
				'notnull' => true,
				'default' => 0,
			]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['rule_id', 'created_at'], 'df_runs_rule_idx');
		}

		return $schema;
	}
}
