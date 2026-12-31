<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Service;

use DateTime;
use OCA\Vinarium\Db\Purchase;
use OCA\Vinarium\Db\PurchaseMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Util\Uuid;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DBException;

class PurchaseService {

	public const ALLOWED_BOTTLE_SIZES_ML = [375, 500, 750, 1000, 1500, 3000];
	public const MAX_QUANTITY = 500;

	public function __construct(
		private readonly PurchaseMapper $purchaseMapper,
		private readonly VintageService $vintageService,
		private readonly UserClock $clock,
		private readonly ?SyncLogService $syncLog = null,
	) {
	}

	/** @return array<int, array<string, mixed>> */
	public function listAll(string $userId): array {
		return $this->purchaseMapper->findAllByOwner($userId);
	}

	/** @return list<string> */
	public function listVendors(string $userId): array {
		return $this->purchaseMapper->findDistinctVendorsByOwner($userId);
	}

	/** @return Purchase[] */
	public function listByVintage(int $vintageId, string $userId): array {
		$this->vintageService->get($vintageId, $userId);
		return $this->purchaseMapper->findByVintage($vintageId);
	}

	public function findByUuid(string $uuid, string $userId): ?Purchase {
		try {
			return $this->purchaseMapper->findOneByUuid($uuid, $userId);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function get(int $id, string $userId): Purchase {
		$purchase = $this->findPurchase($id);
		$this->vintageService->get($purchase->getVintageId(), $userId);
		return $purchase;
	}

	public function create(string $userId, int $vintageId, array $data, ?string $uuid = null): Purchase {
		$this->vintageService->get($vintageId, $userId);
		$this->validate($data);
		$uuidValue = $this->resolveUuid($uuid);
		if ($this->purchaseMapper->uuidExists($uuidValue)) {
			throw new ValidationException('UUID already in use');
		}

		$purchase = new Purchase();
		$purchase->setUuid($uuidValue);
		$purchase->setVintageId($vintageId);
		$purchase->setPurchasedAt($this->parseDate($data['purchasedAt'] ?? null) ?? $this->clock->today($userId));
		$purchase->setVendor(isset($data['vendor']) ? (string)$data['vendor'] : null);
		$purchase->setUnitPrice(isset($data['unitPrice']) && $data['unitPrice'] !== null ? (float)$data['unitPrice'] : null);
		$purchase->setCurrency(isset($data['currency']) ? (string)$data['currency'] : 'EUR');
		$purchase->setQuantity((int)($data['quantity'] ?? 1));
		$purchase->setBottleSizeMl((int)($data['bottleSizeMl'] ?? 750));
		$purchase->setNotes(isset($data['notes']) ? (string)$data['notes'] : null);
		try {
			$purchase = $this->purchaseMapper->insert($purchase);
		} catch (DBException $e) {
			if ($e->getReason() === DBException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new ValidationException('UUID already in use', 0, $e);
			}
			throw $e;
		}
		$this->syncLog?->record($userId, 'purchase', (int)$purchase->getId(), 'create');
		return $purchase;
	}

	public function update(int $id, string $userId, array $data): Purchase {
		$purchase = $this->get($id, $userId);
		$this->validate($data, partial: true);

		if (array_key_exists('purchasedAt', $data)) {
			$purchase->setPurchasedAt($this->parseDate($data['purchasedAt']) ?? $purchase->getPurchasedAt());
		}
		if (array_key_exists('vendor', $data)) {
			$purchase->setVendor($data['vendor'] !== null ? (string)$data['vendor'] : null);
		}
		if (array_key_exists('unitPrice', $data)) {
			$purchase->setUnitPrice($data['unitPrice'] !== null ? (float)$data['unitPrice'] : null);
		}
		if (array_key_exists('currency', $data)) {
			$purchase->setCurrency(isset($data['currency']) ? (string)$data['currency'] : null);
		}
		if (array_key_exists('quantity', $data)) {
			$purchase->setQuantity((int)$data['quantity']);
		}
		if (array_key_exists('bottleSizeMl', $data)) {
			$purchase->setBottleSizeMl((int)$data['bottleSizeMl']);
		}
		if (array_key_exists('notes', $data)) {
			$purchase->setNotes($data['notes'] !== null ? (string)$data['notes'] : null);
		}
		$purchase = $this->purchaseMapper->update($purchase);
		$this->syncLog?->record($userId, 'purchase', (int)$purchase->getId(), 'update');
		return $purchase;
	}

	public function delete(int $id, string $userId): Purchase {
		$purchase = $this->get($id, $userId);
		$bottleCount = $this->purchaseMapper->countBottlesForPurchase($id);
		if ($bottleCount > 0) {
			throw new ValidationException(
				"{$bottleCount} Flasche(n) sind diesem Kauf zugeordnet. Erst die Flaschen entsorgen, verschenken oder trinken, bevor der Kauf gelöscht wird."
			);
		}
		$purchaseId = (int)$purchase->getId();
		$deleted = $this->purchaseMapper->delete($purchase);
		$this->syncLog?->record($userId, 'purchase', $purchaseId, 'delete');
		return $deleted;
	}

	private function validate(array $data, bool $partial = false): void {
		if (!$partial || array_key_exists('quantity', $data)) {
			$qty = (int)($data['quantity'] ?? 0);
			if ($qty < 1 || $qty > self::MAX_QUANTITY) {
				throw new ValidationException('quantity must be between 1 and ' . self::MAX_QUANTITY);
			}
		}
		if (!$partial || array_key_exists('bottleSizeMl', $data)) {
			$size = (int)($data['bottleSizeMl'] ?? 750);
			if (!in_array($size, self::ALLOWED_BOTTLE_SIZES_ML, true)) {
				throw new ValidationException(sprintf(
					'bottleSizeMl must be one of %s',
					implode(', ', self::ALLOWED_BOTTLE_SIZES_ML),
				));
			}
		}
		if (!$partial || array_key_exists('currency', $data)) {
			$currency = isset($data['currency']) ? (string)$data['currency'] : null;
			FieldLimits::assertLength($currency, 'currency', 3);
		}
		if (!$partial || array_key_exists('vendor', $data)) {
			$vendor = isset($data['vendor']) ? (string)$data['vendor'] : null;
			FieldLimits::assertLength($vendor, 'vendor', FieldLimits::NAME);
		}
		if (!$partial || array_key_exists('notes', $data)) {
			$notes = isset($data['notes']) ? (string)$data['notes'] : null;
			FieldLimits::assertLength($notes, 'notes', FieldLimits::TEXT);
		}
	}

	private function parseDate(mixed $value): ?DateTime {
		if ($value === null || $value === '') {
			return null;
		}
		try {
			return new DateTime((string)$value);
		} catch (\Exception $e) {
			throw new ValidationException('Invalid purchasedAt date', 0, $e);
		}
	}

	private function findPurchase(int $id): Purchase {
		try {
			return $this->purchaseMapper->find($id);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException('Purchase not found', 0, $e);
		}
	}

	private function resolveUuid(?string $uuid): string {
		if ($uuid === null) {
			return Uuid::generate();
		}
		$normalized = Uuid::normalize($uuid);
		if ($normalized === null) {
			throw new ValidationException('Invalid UUID (expected UUID v4)');
		}
		return $normalized;
	}
}
