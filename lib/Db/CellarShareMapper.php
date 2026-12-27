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
 * @template-extends QBMapper<CellarShare>
 */
class CellarShareMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'vinarium_cellar_share', CellarShare::class);
	}

	/** @return CellarShare[] */
	public function findByCellar(int $cellarId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('cellar_id', $qb->createNamedParameter($cellarId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/** @return CellarShare[] */
	public function findBySharedUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('shared_with_user_id', $qb->createNamedParameter($userId)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	public function findOneByCellarAndUser(int $cellarId, string $userId): ?CellarShare {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->tableName)
			->where($qb->expr()->eq('cellar_id', $qb->createNamedParameter($cellarId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('shared_with_user_id', $qb->createNamedParameter($userId)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function deleteByCellarAndUser(int $cellarId, string $userId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->tableName)
			->where($qb->expr()->eq('cellar_id', $qb->createNamedParameter($cellarId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('shared_with_user_id', $qb->createNamedParameter($userId)));
		return $qb->executeStatement();
	}
}
