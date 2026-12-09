<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @template-extends QBMapper<Rule> */
class RuleMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'deck_flows_rules', Rule::class);
	}

	/**
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 */
	public function find(int $id): Rule {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		/** @var Rule */
		return $this->findEntity($qb);
	}

	/**
	 * Returns the enabled rules for a board (board-specific + global).
	 *
	 * @return Rule[]
	 */
	public function findEnabledForBoard(int $boardId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('enabled', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->in('board_id', $qb->createNamedParameter([$boardId, 0], IQueryBuilder::PARAM_INT_ARRAY)));
		/** @var Rule[] */
		return $this->findEntities($qb);
	}

	/**
	 * @return Rule[]
	 */
	public function findAllByUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('creator', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
			->orderBy('id', 'ASC');
		/** @var Rule[] */
		return $this->findEntities($qb);
	}

	/**
	 * @return Rule[]
	 */
	public function findAllRules(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->orderBy('id', 'ASC');
		/** @var Rule[] */
		return $this->findEntities($qb);
	}
}
