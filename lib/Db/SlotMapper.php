<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Slot>
 */
class SlotMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'vinarium_slot', Slot::class);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function find(int $id): Slot {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function findOneByOwner(int $id, string $ownerUserId): Slot {
		$qb = $this->db->getQueryBuilder();
		$qb->select('sl.*')->from($this->tableName, 'sl')
			->innerJoin('sl', 'vinarium_compartment', 'co', 'sl.compartment_id = co.id')
			->innerJoin('co', 'vinarium_shelf', 's', 'co.shelf_id = s.id')
			->innerJoin('s', 'vinarium_cellar', 'c', 's.cellar_id = c.id')
			->where($qb->expr()->eq('sl.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('c.owner_user_id', $qb->createNamedParameter($ownerUserId)));
		return $this->findEntity($qb);
	}

	/** @return Slot[] */
	public function findByCompartment(int $compartmentId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('compartment_id', $qb->createNamedParameter($compartmentId, IQueryBuilder::PARAM_INT)))
			->orderBy('level', 'ASC')
			->addOrderBy('row', 'ASC')
			->addOrderBy('column', 'ASC');
		return $this->findEntities($qb);
	}

	public function deleteByCompartment(int $compartmentId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('compartment_id', $qb->createNamedParameter($compartmentId, IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement();
	}
}
