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
 * @template-extends QBMapper<Compartment>
 */
class CompartmentMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'vinarium_compartment', Compartment::class);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function find(int $id): Compartment {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function findOneByOwner(int $id, string $ownerUserId): Compartment {
		$qb = $this->db->getQueryBuilder();
		$qb->select('co.*')->from($this->tableName, 'co')
			->innerJoin('co', 'vinarium_shelf', 's', 'co.shelf_id = s.id')
			->innerJoin('s', 'vinarium_cellar', 'c', 's.cellar_id = c.id')
			->where($qb->expr()->eq('co.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('c.owner_user_id', $qb->createNamedParameter($ownerUserId)));
		return $this->findEntity($qb);
	}

	/** @return Compartment[] */
	public function findByShelf(int $shelfId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('shelf_id', $qb->createNamedParameter($shelfId, IQueryBuilder::PARAM_INT)))
			->orderBy('sort_order', 'ASC');
		return $this->findEntities($qb);
	}
}
