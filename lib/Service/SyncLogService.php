<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Service;

use InvalidArgumentException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Append-only change journal consumed by the mobile sync endpoint.
 *
 * Every mutation of one of the eleven synced entities is recorded with the
 * effective owner of the cellar, the entity name, its numeric id and the
 * action. Readers page through it with a monotonically increasing cursor
 * (the row id) and load the current state of each referenced entity.
 */
class SyncLogService {

	public const ENTITIES = [
		'cellar', 'shelf', 'compartment', 'level', 'slot',
		'producer', 'wine', 'vintage', 'purchase', 'bottle', 'tasting',
	];

	public const ACTIONS = ['create', 'update', 'delete'];

	public function __construct(
		private readonly IDBConnection $db,
	) {
	}

	public function record(string $ownerUserId, string $entity, int $entityId, string $action): void {
		if (!in_array($entity, self::ENTITIES, true)) {
			throw new InvalidArgumentException('Unknown sync entity: ' . $entity);
		}
		if (!in_array($action, self::ACTIONS, true)) {
			throw new InvalidArgumentException('Unknown sync action: ' . $action);
		}

		$qb = $this->db->getQueryBuilder();
		$qb->insert('vinarium_sync_log')
			->values([
				'owner_user_id' => $qb->createNamedParameter($ownerUserId),
				'entity' => $qb->createNamedParameter($entity),
				'entity_id' => $qb->createNamedParameter($entityId, IQueryBuilder::PARAM_INT),
				'action' => $qb->createNamedParameter($action),
				'created_at' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
			]);
		$qb->executeStatement();
	}

	/**
	 * @return list<array{id: int, entity: string, entity_id: int, action: string}>
	 */
	public function findSince(string $ownerUserId, int $since, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'entity', 'entity_id', 'action')
			->from('vinarium_sync_log')
			->where($qb->expr()->eq('owner_user_id', $qb->createNamedParameter($ownerUserId)))
			->andWhere($qb->expr()->gt('id', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return array_map(static fn (array $row): array => [
			'id' => (int)$row['id'],
			'entity' => (string)$row['entity'],
			'entity_id' => (int)$row['entity_id'],
			'action' => (string)$row['action'],
		], $rows);
	}
}
