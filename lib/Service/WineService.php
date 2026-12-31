<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Service;

use OCA\Vinarium\Db\Wine;
use OCA\Vinarium\Db\WineMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Util\Uuid;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DBException;

class WineService {

	public function __construct(
		private readonly WineMapper $wineMapper,
		private readonly ProducerService $producerService,
		private readonly ?SyncLogService $syncLog = null,
	) {
	}

	/** @return Wine[] */
	public function listByProducer(int $producerId, string $userId): array {
		$this->producerService->get($producerId, $userId);
		return $this->wineMapper->findByProducer($producerId);
	}

	public function findByUuid(string $uuid, string $userId): ?Wine {
		try {
			return $this->wineMapper->findOneByUuid($uuid, $userId);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function get(int $id, string $userId): Wine {
		$wine = $this->findWine($id);
		$this->producerService->get($wine->getProducerId(), $userId);
		return $wine;
	}

	public function create(string $userId, int $producerId, string $name, string $color, array $data = [], ?string $uuid = null): Wine {
		$this->producerService->get($producerId, $userId);
		$this->assertValidColor($color);
		FieldLimits::assertLength($name, 'name', FieldLimits::NAME);
		FieldLimits::assertLength(
			isset($data['appellation']) ? (string)$data['appellation'] : null,
			'appellation',
			FieldLimits::NAME,
		);
		FieldLimits::assertLength(
			isset($data['notes']) ? (string)$data['notes'] : null,
			'notes',
			FieldLimits::TEXT,
		);
		FieldLimits::assertLength(
			isset($data['barcode']) ? (string)$data['barcode'] : null,
			'barcode',
			32,
		);
		$uuidValue = $this->resolveUuid($uuid);
		if ($this->wineMapper->uuidExists($uuidValue)) {
			throw new ValidationException('UUID already in use');
		}

		$wine = new Wine();
		$wine->setUuid($uuidValue);
		$wine->setProducerId($producerId);
		$wine->setName($name);
		$wine->setColor($color);
		$wine->setAppellation($data['appellation'] ?? null);
		$wine->setNotes($data['notes'] ?? null);
		$wine->setBarcode($data['barcode'] ?? null);
		try {
			$wine = $this->wineMapper->insert($wine);
		} catch (DBException $e) {
			if ($e->getReason() === DBException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new ValidationException('UUID already in use', 0, $e);
			}
			throw $e;
		}
		$this->syncLog?->record($userId, 'wine', (int)$wine->getId(), 'create');
		return $wine;
	}

	public function update(int $id, string $userId, array $data): Wine {
		$wine = $this->get($id, $userId);
		// Accept both flat and nested ({ data: { ... } }) payloads.
		$fields = $data;
		if (isset($data['data']) && is_array($data['data'])) {
			$fields = $data['data'] + $fields;
		}
		if (array_key_exists('name', $fields)) {
			$name = (string)$fields['name'];
			FieldLimits::assertLength($name, 'name', FieldLimits::NAME);
			$wine->setName($name);
		}
		if (array_key_exists('color', $fields)) {
			$color = (string)$fields['color'];
			$this->assertValidColor($color);
			$wine->setColor($color);
		}
		if (array_key_exists('appellation', $fields)) {
			$appellation = $fields['appellation'] !== null ? (string)$fields['appellation'] : null;
			FieldLimits::assertLength($appellation, 'appellation', FieldLimits::NAME);
			$wine->setAppellation($appellation);
		}
		if (array_key_exists('notes', $fields)) {
			$notes = $fields['notes'] !== null ? (string)$fields['notes'] : null;
			FieldLimits::assertLength($notes, 'notes', FieldLimits::TEXT);
			$wine->setNotes($notes);
		}
		if (array_key_exists('barcode', $fields)) {
			$barcode = $fields['barcode'] !== null ? (string)$fields['barcode'] : null;
			FieldLimits::assertLength($barcode, 'barcode', 32);
			$wine->setBarcode($barcode);
		}
		$wine = $this->wineMapper->update($wine);
		$this->syncLog?->record($userId, 'wine', (int)$wine->getId(), 'update');
		return $wine;
	}

	public function delete(int $id, string $userId): Wine {
		$wine = $this->get($id, $userId);
		$wineId = (int)$wine->getId();
		$deleted = $this->wineMapper->delete($wine);
		$this->syncLog?->record($userId, 'wine', $wineId, 'delete');
		return $deleted;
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

	private function findWine(int $id): Wine {
		try {
			return $this->wineMapper->find($id);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException('Wine not found', 0, $e);
		}
	}

	private function assertValidColor(string $color): void {
		if (!in_array($color, Wine::COLORS, true)) {
			throw new ValidationException('Invalid wine color: ' . $color);
		}
	}
}
