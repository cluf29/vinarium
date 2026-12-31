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
 * @template-extends QBMapper<Wine>
 */
class WineMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'vinarium_wine', Wine::class);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function find(int $id): Wine {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/** @return Wine[] */
	public function findByProducer(int $producerId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('producer_id', $qb->createNamedParameter($producerId, IQueryBuilder::PARAM_INT)))
			->orderBy('name', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function findOneByOwner(int $id, string $ownerUserId): Wine {
		$qb = $this->db->getQueryBuilder();
		$qb->select('w.*')->from($this->tableName, 'w')
			->innerJoin('w', 'vinarium_producer', 'p', 'w.producer_id = p.id')
			->where($qb->expr()->eq('w.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('p.owner_user_id', $qb->createNamedParameter($ownerUserId)));
		return $this->findEntity($qb);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function findOneByUuid(string $uuid, string $ownerUserId): Wine {
		$qb = $this->db->getQueryBuilder();
		$qb->select('w.*')->from($this->tableName, 'w')
			->innerJoin('w', 'vinarium_producer', 'p', 'w.producer_id = p.id')
			->where($qb->expr()->eq('w.uuid', $qb->createNamedParameter($uuid)))
			->andWhere($qb->expr()->eq('p.owner_user_id', $qb->createNamedParameter($ownerUserId)));
		return $this->findEntity($qb);
	}

	/** Whether the uuid is taken by any owner (the unique index is global). */
	public function uuidExists(string $uuid): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id'))
			->from($this->tableName)
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count > 0;
	}
}
