<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @template-extends QBMapper<RuleRun> */
class RuleRunMapper extends QBMapper {
	/** Maximum number of run records kept per rule */
	private const MAX_RUNS_PER_RULE = 200;

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'deck_flows_runs', RuleRun::class);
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

	private function prune(int $ruleId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('rule_id', $qb->createNamedParameter($ruleId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')
			->setMaxResults(1)
			->setFirstResult(self::MAX_RUNS_PER_RULE - 1);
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
