<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Service;

use OCA\Vinarium\Db\Producer;
use OCA\Vinarium\Db\ProducerMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Util\Uuid;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DBException;

class ProducerService {

	public function __construct(
		private readonly ProducerMapper $producerMapper,
		private readonly ?SyncLogService $syncLog = null,
	) {
	}

	/** @return Producer[] */
	public function list(string $userId): array {
		return $this->producerMapper->findByOwner($userId);
	}

	public function findByUuid(string $uuid, string $userId): ?Producer {
		try {
			return $this->producerMapper->findOneByUuid($uuid, $userId);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function get(int $id, string $userId): Producer {
		try {
			return $this->producerMapper->findOneByOwner($id, $userId);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException('Producer not found', 0, $e);
		}
	}

	public function create(
		string $userId,
		string $name,
		?string $country = null,
		?string $region = null,
		?string $website = null,
		?string $notes = null,
		?string $uuid = null,
	): Producer {
		FieldLimits::assertLength($name, 'name', FieldLimits::NAME);
		FieldLimits::assertLength($country, 'country', 100);
		FieldLimits::assertLength($region, 'region', FieldLimits::NAME);
		FieldLimits::assertOptionalUrl($website, 'website');
		FieldLimits::assertLength($notes, 'notes', FieldLimits::TEXT);
		$uuidValue = $this->resolveUuid($uuid);
		if ($this->producerMapper->uuidExists($uuidValue)) {
			throw new ValidationException('UUID already in use');
		}

		$producer = new Producer();
		$producer->setUuid($uuidValue);
		$producer->setOwnerUserId($userId);
		$producer->setName($name);
		$producer->setCountry($country);
		$producer->setRegion($region);
		$producer->setWebsite($website);
		$producer->setNotes($notes);
		try {
			$producer = $this->producerMapper->insert($producer);
		} catch (DBException $e) {
			if ($e->getReason() === DBException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new ValidationException('UUID already in use', 0, $e);
			}
			throw $e;
		}
		$this->syncLog?->record($userId, 'producer', (int)$producer->getId(), 'create');
		return $producer;
	}

	public function update(int $id, string $userId, array $data): Producer {
		$producer = $this->get($id, $userId);
		if (array_key_exists('name', $data)) {
			$name = (string)$data['name'];
			FieldLimits::assertLength($name, 'name', FieldLimits::NAME);
			$producer->setName($name);
		}
		if (array_key_exists('country', $data)) {
			$country = $data['country'] !== null ? (string)$data['country'] : null;
			FieldLimits::assertLength($country, 'country', 100);
			$producer->setCountry($country);
		}
		if (array_key_exists('region', $data)) {
			$region = $data['region'] !== null ? (string)$data['region'] : null;
			FieldLimits::assertLength($region, 'region', FieldLimits::NAME);
			$producer->setRegion($region);
		}
		if (array_key_exists('website', $data)) {
			$website = $data['website'] !== null ? (string)$data['website'] : null;
			FieldLimits::assertOptionalUrl($website, 'website');
			$producer->setWebsite($website);
		}
		if (array_key_exists('notes', $data)) {
			$notes = $data['notes'] !== null ? (string)$data['notes'] : null;
			FieldLimits::assertLength($notes, 'notes', FieldLimits::TEXT);
			$producer->setNotes($notes);
		}
		$producer = $this->producerMapper->update($producer);
		$this->syncLog?->record($userId, 'producer', (int)$producer->getId(), 'update');
		return $producer;
	}

	public function delete(int $id, string $userId): Producer {
		$producer = $this->get($id, $userId);
		$producerId = (int)$producer->getId();
		$deleted = $this->producerMapper->delete($producer);
		$this->syncLog?->record($userId, 'producer', $producerId, 'delete');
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
}
