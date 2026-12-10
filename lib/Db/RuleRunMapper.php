<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Db;

use OCA\DeckFlows\AppInfo\Application;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;

/** @template-extends QBMapper<RuleRun> */
class RuleRunMapper extends QBMapper {
	public function __construct(
		IDBConnection $db,
		private IConfig $config,
	) {
		parent::__construct($db, 'deck_flows_runs', RuleRun::class);
	}

	/** Maximum number of run records kept per rule (admin-configurable) */
	private function maxRunsPerRule(): int {
		return max(10, min(10000, (int)$this->config->getAppValue(Application::APP_ID, 'history_limit', '200')));
	}

	public function log(int $ruleId, int $cardId, string $actor, string $status, string $message): void {
		$run = new RuleRun();
		$run->setRuleId($ruleId);
		$run->setCardId($cardId);
		$run->setActor($actor);
		$run->setStatus($status);
		$run->setMessage(mb_substr($message, 0, 500));
		$run->setCreatedAt(time());
		try {
			$this->insert($run);
			$this->prune($ruleId);
		} catch (\Throwable $e) {
			// Logging must never break the flow
		}
	}

	/**
	 * @return RuleRun[]
	 */
	public function findRecent(int $ruleId, int $limit = 50): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('rule_id', $qb->createNamedParameter($ruleId, IQueryBuilder::PARAM_INT)))
			->orderBy('created_at', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults($limit);
		/** @var RuleRun[] */
		return $this->findEntities($qb);
	}

	public function deleteAllForRule(int $ruleId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('rule_id', $qb->createNamedParameter($ruleId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/**
	 * True when a successful run of the rule on the card already happened at
	 * or after the given timestamp. Time-based rules use this to fire at most
	 * once per occurrence (e.g. once per "done date + 7 days" moment).
	 */
	public function hasOkRunSince(int $ruleId, int $cardId, int $since): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('rule_id', $qb->createNamedParameter($ruleId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('card_id', $qb->createNamedParameter($cardId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter('ok', IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->gte('created_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		try {
			return $qb->executeQuery()->fetch() !== false;
		} catch (\Throwable $e) {
			return false;
		}
	}

	private function prune(int $ruleId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('rule_id', $qb->createNamedParameter($ruleId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')
			->setMaxResults(1)
			->setFirstResult($this->maxRunsPerRule() - 1);
		try {
			$row = $qb->executeQuery()->fetch();
			if (is_array($row) && isset($row['id'])) {
				$delete = $this->db->getQueryBuilder();
				$delete->delete($this->getTableName())
					->where($delete->expr()->eq('rule_id', $delete->createNamedParameter($ruleId, IQueryBuilder::PARAM_INT)))
					->andWhere($delete->expr()->lte('id', $delete->createNamedParameter((int)$row['id'], IQueryBuilder::PARAM_INT)))
					->executeStatement();
			}
		} catch (\Throwable $e) {
			// pruning is not critical
		}
	}
}
