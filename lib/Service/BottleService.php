<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Service;

use DateTime;
use OCA\Vinarium\Db\Bottle;
use OCA\Vinarium\Db\BottleMapper;
use OCA\Vinarium\Db\CellarMapper;
use OCA\Vinarium\Db\CompartmentMapper;
use OCA\Vinarium\Db\Purchase;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\SlotOccupiedException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Util\Uuid;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DBException;
use OCP\IDBConnection;
use Throwable;

class BottleService {

	public function __construct(
		private readonly BottleMapper $bottleMapper,
		private readonly SlotMapper $slotMapper,
		private readonly CompartmentMapper $compartmentMapper,
		private readonly ShelfMapper $shelfMapper,
		private readonly CellarMapper $cellarMapper,
		private readonly PurchaseService $purchaseService,
		private readonly IDBConnection $db,
		private readonly UserClock $clock,
		private readonly ?SyncLogService $syncLog = null,
	) {
	}

	/**
	 * Create a purchase and its bottles as one atomic unit: nothing is left
	 * behind if any step (purchase validation, bottle UUID collision, ...) fails.
	 *
	 * @param array<string, mixed> $purchaseData
	 * @param list<string>|null $bottleUuids optional client uuids, one per bottle in order
	 * @return array{purchase: Purchase, bottles: Bottle[]}
	 */
	public function createPurchaseWithBottles(
		string $userId,
		int $vintageId,
		array $purchaseData,
		?string $purchaseUuid = null,
		?array $bottleUuids = null,
	): array {
		$this->db->beginTransaction();
		try {
			$purchase = $purchaseUuid !== null
				? $this->purchaseService->create($userId, $vintageId, $purchaseData, $purchaseUuid)
				: $this->purchaseService->create($userId, $vintageId, $purchaseData);
			$bottles = $this->createBottlesForPurchase((int)$purchase->getId(), $userId, $bottleUuids);
			$this->db->commit();
			return ['purchase' => $purchase, 'bottles' => $bottles];
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * Bulk-create N bottles for a purchase, all parked (slot_id = NULL, status = in_storage).
	 *
	 * @param list<string>|null $bottleUuids optional client uuids, one per bottle in order
	 * @return Bottle[]
	 */
	public function createBottlesForPurchase(int $purchaseId, string $userId, ?array $bottleUuids = null): array {
		$purchase = $this->purchaseService->get($purchaseId, $userId);
		$count = $purchase->getQuantity();
		$uuids = $bottleUuids !== null ? $this->normalizeBottleUuids($bottleUuids, $count) : null;
		if ($uuids !== null) {
			foreach ($uuids as $candidate) {
				if ($this->bottleMapper->uuidExists($candidate)) {
					throw new ValidationException('UUID already in use');
				}
			}
		}
		// Nothing to inherit since #190: the label hangs on the vintage, so every new
		// bottle of it shows the existing photo without carrying a copy of the reference.

		$this->db->beginTransaction();
		try {
			$bottles = [];
			for ($i = 0; $i < $count; $i++) {
				$bottle = new Bottle();
				$bottle->setUuid($uuids[$i] ?? Uuid::generate());
				$bottle->setPurchaseId($purchase->getId());
				$bottle->setStatus(Bottle::STATUS_IN_STORAGE);
				try {
					$bottle = $this->bottleMapper->insert($bottle);
				} catch (DBException $e) {
					if ($e->getReason() === DBException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
						throw new ValidationException('UUID already in use', 0, $e);
					}
					throw $e;
				}
				$this->syncLog?->record($userId, 'bottle', (int)$bottle->getId(), 'create');
				$bottles[] = $bottle;
			}
			$this->db->commit();
			return $bottles;
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/** @return Bottle[] */
	public function listByPurchase(int $purchaseId, string $userId): array {
		$this->purchaseService->get($purchaseId, $userId);
		return $this->bottleMapper->findByPurchase($purchaseId);
	}

	public function get(int $id, string $userId): Bottle {
		$bottle = $this->findBottle($id);
		$this->purchaseService->get($bottle->getPurchaseId(), $userId);
		return $bottle;
	}

	public function moveBottle(int $bottleId, ?int $slotId, string $userId): Bottle {
		$bottle = $this->get($bottleId, $userId);

		if ($slotId !== null) {
			$this->assertSlotOwnership($slotId, $userId);
			if ($this->bottleMapper->isSlotOccupied($slotId, $bottleId)) {
				throw new SlotOccupiedException(sprintf('Slot %d is already occupied', $slotId));
			}
		}

		$bottle->setSlotId($slotId);
		$bottle = $this->bottleMapper->update($bottle);
		$this->syncLog?->record($userId, 'bottle', (int)$bottle->getId(), 'update');
		return $bottle;
	}

	public function consumeBottle(int $id, string $userId): Bottle {
		$bottle = $this->get($id, $userId);
		$bottle->setStatus(Bottle::STATUS_CONSUMED);
		$bottle->setSlotId(null);
		$bottle = $this->bottleMapper->update($bottle);
		$this->syncLog?->record($userId, 'bottle', (int)$bottle->getId(), 'update');
		return $bottle;
	}

	public function restoreBottle(int $id, string $userId): Bottle {
		$bottle = $this->get($id, $userId);
		$bottle->setStatus(Bottle::STATUS_IN_STORAGE);
		$bottle->setSlotId(null);
		$bottle->setEventDate(null);
		$bottle->setEventRecipient(null);
		$bottle->setEventNote(null);
		$bottle = $this->bottleMapper->update($bottle);
		$this->syncLog?->record($userId, 'bottle', (int)$bottle->getId(), 'update');
		return $bottle;
	}

	public function giftBottle(int $id, string $userId, string $recipient, ?string $date, ?string $occasion): Bottle {
		$bottle = $this->get($id, $userId);
		$this->assertInStorage($bottle);
		FieldLimits::assertLength($recipient, 'recipient', FieldLimits::NAME);
		$note = $occasion !== null && $occasion !== '' ? $occasion : null;
		FieldLimits::assertLength($note, 'occasion', FieldLimits::TEXT);
		$bottle->setStatus(Bottle::STATUS_GIFTED);
		$bottle->setSlotId(null);
		$bottle->setEventRecipient($recipient);
		$bottle->setEventDate($this->parseDate($date, $userId));
		$bottle->setEventNote($note);
		$bottle = $this->bottleMapper->update($bottle);
		$this->syncLog?->record($userId, 'bottle', (int)$bottle->getId(), 'update');
		return $bottle;
	}

	public function loseBottle(int $id, string $userId, ?string $date, ?string $reason): Bottle {
		$bottle = $this->get($id, $userId);
		$this->assertInStorage($bottle);
		$note = $reason !== null && $reason !== '' ? $reason : null;
		FieldLimits::assertLength($note, 'reason', FieldLimits::TEXT);
		$bottle->setStatus(Bottle::STATUS_LOST);
		$bottle->setSlotId(null);
		$bottle->setEventRecipient(null);
		$bottle->setEventDate($this->parseDate($date, $userId));
		$bottle->setEventNote($note);
		$bottle = $this->bottleMapper->update($bottle);
		$this->syncLog?->record($userId, 'bottle', (int)$bottle->getId(), 'update');
		return $bottle;
	}

	/** @return list<string> distinct gift recipients for autosuggest */
	public function getGiftRecipients(string $userId): array {
		return $this->bottleMapper->findGiftRecipients($userId);
	}

	private function assertInStorage(Bottle $bottle): void {
		if ($bottle->getStatus() !== Bottle::STATUS_IN_STORAGE) {
			throw new ValidationException('Bottle is not in storage');
		}
	}

	private function parseDate(?string $date, string $userId): DateTime {
		if ($date !== null && $date !== '') {
			$parsed = DateTime::createFromFormat('Y-m-d', $date);
			if ($parsed !== false) {
				$parsed->setTime(0, 0);
				return $parsed;
			}
		}
		return $this->clock->today($userId);
	}

	/**
	 * Swap slot_ids between two bottles (transactional).
	 * @return Bottle[]
	 */
	public function swapBottles(int $bottleAId, int $bottleBId, string $userId): array {
		$a = $this->get($bottleAId, $userId);
		$b = $this->get($bottleBId, $userId);

		$this->db->beginTransaction();
		try {
			$slotA = $a->getSlotId();
			$slotB = $b->getSlotId();
			$a->setSlotId($slotB);
			$b->setSlotId($slotA);
			$this->bottleMapper->update($a);
			$this->bottleMapper->update($b);
			$this->syncLog?->record($userId, 'bottle', (int)$a->getId(), 'update');
			$this->syncLog?->record($userId, 'bottle', (int)$b->getId(), 'update');
			$this->db->commit();
			return [$a, $b];
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/** @return Bottle[] */
	public function getParkedBottles(string $userId): array {
		return $this->bottleMapper->findByOwnerParked($userId);
	}

	/** @return array<int, array<string, mixed>> */
	public function getFilteredBottles(string $userId, array $filter = []): array {
		$rows = $this->bottleMapper->findFilteredByOwner($userId, $filter);
		$ratings = $this->bottleMapper->avgRatingByVintageForOwner($userId);
		foreach ($rows as &$row) {
			$vintageId = isset($row['vintage_id']) ? (int)$row['vintage_id'] : null;
			$row['avg_rating'] = ($vintageId !== null && isset($ratings[$vintageId]))
				? (float)$ratings[$vintageId]
				: null;
		}
		unset($row);
		return $rows;
	}

	/** @return array<string, mixed> Fully denormalized bottle detail */
	public function getDetails(int $id, string $userId): array {
		$row = $this->bottleMapper->findDetails($id, $userId);
		if ($row === null) {
			throw new NotFoundException('Bottle not found');
		}
		return [
			'id' => (int)$row['id'],
			'uuid' => $row['uuid'] ?? null,
			'purchase_id' => (int)$row['purchase_id'],
			'vintage_id' => (int)$row['vintage_id'],
			'wine_id' => (int)$row['wine_id'],
			'producer_id' => (int)$row['producer_id'],
			'slot_id' => $row['slot_id'] !== null ? (int)$row['slot_id'] : null,
			'status' => $row['status'],
			'photo_front_file_id' => $row['photo_front_file_id'] !== null ? (int)$row['photo_front_file_id'] : null,
			'photo_back_file_id' => $row['photo_back_file_id'] !== null ? (int)$row['photo_back_file_id'] : null,
			'notes' => $row['notes'],
			'wine_name' => $row['wine_name'],
			'wine_color' => $row['wine_color'],
			'appellation' => $row['appellation'],
			'producer_name' => $row['producer_name'],
			'producer_country' => $row['country'] ?? null,
			'producer_region' => $row['region'] ?? null,
			'producer_website' => $row['website'] ?? null,
			'year' => (int)$row['year'],
			'grape_varieties' => $row['grape_varieties'],
			'drink_from_year' => $row['drink_from_year'] !== null ? (int)$row['drink_from_year'] : null,
			'drink_until_year' => $row['drink_until_year'] !== null ? (int)$row['drink_until_year'] : null,
			'alcohol_percent' => $row['alcohol_percent'] !== null ? (float)$row['alcohol_percent'] : null,
			'external_rating' => $row['external_rating'] !== null ? (float)$row['external_rating'] : null,
			'external_rating_source' => $row['external_rating_source'],
			'sweetness' => $row['sweetness'],
			'purchased_at' => $row['purchased_at'],
			'vendor' => $row['vendor'],
			'unit_price' => $row['unit_price'] !== null ? (float)$row['unit_price'] : null,
			'currency' => $row['currency'],
			'bottle_size_ml' => (int)$row['bottle_size_ml'],
			'slot_level' => $row['slot_level'] !== null ? (int)$row['slot_level'] : null,
			'slot_row' => $row['slot_row'],
			'slot_column' => $row['slot_column'] !== null ? (int)$row['slot_column'] : null,
			'compartment_label' => $row['compartment_label'],
			'event_date' => $row['event_date'],
			'event_recipient' => $row['event_recipient'],
			'event_note' => $row['event_note'],
		];
	}

	public function update(Bottle $bottle, ?string $userId = null): Bottle {
		$bottle = $this->bottleMapper->update($bottle);
		if ($this->syncLog !== null) {
			$owner = $userId ?? $this->bottleMapper->findOwnerUserId((int)$bottle->getId());
			if ($owner !== null) {
				$this->syncLog->record($owner, 'bottle', (int)$bottle->getId(), 'update');
			}
		}
		return $bottle;
	}

	public function delete(int $id, string $userId): Bottle {
		$bottle = $this->get($id, $userId);
		$bottleId = (int)$bottle->getId();
		$deleted = $this->bottleMapper->delete($bottle);
		$this->syncLog?->record($userId, 'bottle', $bottleId, 'delete');
		return $deleted;
	}

	/**
	 * @param array<mixed> $bottleUuids
	 * @return list<string>
	 */
	private function normalizeBottleUuids(array $bottleUuids, int $expectedCount): array {
		if (count($bottleUuids) !== $expectedCount) {
			throw new ValidationException(
				sprintf('bottleUuids must contain exactly %d entries', $expectedCount)
			);
		}
		$normalized = [];
		$seen = [];
		foreach ($bottleUuids as $candidate) {
			if (!is_string($candidate)) {
				throw new ValidationException('Invalid bottle UUID (expected UUID v4)');
			}
			$uuid = Uuid::normalize($candidate);
			if ($uuid === null) {
				throw new ValidationException('Invalid bottle UUID (expected UUID v4)');
			}
			if (isset($seen[$uuid])) {
				throw new ValidationException('Duplicate bottle UUID');
			}
			$seen[$uuid] = true;
			$normalized[] = $uuid;
		}
		return $normalized;
	}

	private function assertSlotOwnership(int $slotId, string $userId): void {
		try {
			$slot = $this->slotMapper->find($slotId);
			$comp = $this->compartmentMapper->find($slot->getCompartmentId());
			$shelf = $this->shelfMapper->find($comp->getShelfId());
			$cellar = $this->cellarMapper->find($shelf->getCellarId());
		} catch (DoesNotExistException $e) {
			throw new NotFoundException('Slot hierarchy incomplete', 0, $e);
		}
		if ($cellar->getOwnerUserId() !== $userId) {
			throw new NotFoundException('Slot not found');
		}
	}

	private function findBottle(int $id): Bottle {
		try {
			return $this->bottleMapper->find($id);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException('Bottle not found', 0, $e);
		}
	}
}
