<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Service;

use OCA\Vinarium\Db\BottleMapper;
use OCA\Vinarium\Db\CellarMapper;
use OCA\Vinarium\Db\CompartmentMapper;
use OCA\Vinarium\Db\LevelMapper;
use OCA\Vinarium\Db\ProducerMapper;
use OCA\Vinarium\Db\PurchaseMapper;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Db\TastingMapper;
use OCA\Vinarium\Db\VintageMapper;
use OCA\Vinarium\Db\WineMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;

/**
 * Reads the change journal for one owner and resolves each entry against the
 * current entity state.
 *
 * A non-delete entry whose row is gone (deleted through a path that did not
 * write a delete entry, or already cleaned up) is surfaced as a delete with
 * null data so clients converge.
 */
class SyncService {

	public function __construct(
		private readonly SyncLogService $syncLogService,
		private readonly CellarMapper $cellarMapper,
		private readonly ShelfMapper $shelfMapper,
		private readonly CompartmentMapper $compartmentMapper,
		private readonly LevelMapper $levelMapper,
		private readonly SlotMapper $slotMapper,
		private readonly ProducerMapper $producerMapper,
		private readonly WineMapper $wineMapper,
		private readonly VintageMapper $vintageMapper,
		private readonly PurchaseMapper $purchaseMapper,
		private readonly BottleMapper $bottleMapper,
		private readonly TastingMapper $tastingMapper,
	) {
	}

	/**
	 * @return array{cursor: int, hasMore: bool, changes: list<array{seq: int, entity: string, action: string, id: int, data: array<string, mixed>|null}>}
	 */
	public function changes(string $ownerUserId, int $since, int $limit): array {
		$rows = $this->syncLogService->findSince($ownerUserId, $since, $limit + 1);
		$hasMore = count($rows) > $limit;
		if ($hasMore) {
			$rows = array_slice($rows, 0, $limit);
		}

		$changes = [];
		$cursor = $since;
		foreach ($rows as $row) {
			$seq = $row['id'];
			$entityName = $row['entity'];
			$entityId = $row['entity_id'];
			$action = $row['action'];
			$data = null;

			if ($action !== 'delete') {
				$entity = $this->loadEntity($entityName, $entityId, $ownerUserId);
				if ($entity === null) {
					$action = 'delete';
				} else {
					$data = $entity->jsonSerialize();
				}
			}

			$changes[] = [
				'seq' => $seq,
				'entity' => $entityName,
				'action' => $action,
				'id' => $entityId,
				'data' => $data,
			];
			$cursor = $seq;
		}

		return [
			'cursor' => $cursor,
			'hasMore' => $hasMore,
			'changes' => $changes,
		];
	}

	private function loadEntity(string $entityName, int $id, string $ownerUserId): ?Entity {
		try {
			return match ($entityName) {
				'cellar' => $this->cellarMapper->findOneByOwner($id, $ownerUserId),
				'shelf' => $this->shelfMapper->findOneByOwner($id, $ownerUserId),
				'compartment' => $this->compartmentMapper->findOneByOwner($id, $ownerUserId),
				'level' => $this->levelMapper->findOneByOwner($id, $ownerUserId),
				'slot' => $this->slotMapper->findOneByOwner($id, $ownerUserId),
				'producer' => $this->producerMapper->findOneByOwner($id, $ownerUserId),
				'wine' => $this->wineMapper->findOneByOwner($id, $ownerUserId),
				'vintage' => $this->vintageMapper->findOneByOwner($id, $ownerUserId),
				'purchase' => $this->purchaseMapper->findOneByOwner($id, $ownerUserId),
				'bottle' => $this->bottleMapper->findOneByOwner($id, $ownerUserId),
				'tasting' => $this->tastingMapper->findOneByOwner($id, $ownerUserId),
				default => null,
			};
		} catch (DoesNotExistException) {
			return null;
		}
	}
}
