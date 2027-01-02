<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Service;

use DateTime;
use OCA\Vinarium\Db\Cellar;
use OCA\Vinarium\Db\CellarMapper;
use OCA\Vinarium\Db\Compartment;
use OCA\Vinarium\Db\CompartmentMapper;
use OCA\Vinarium\Db\Level;
use OCA\Vinarium\Db\LevelMapper;
use OCA\Vinarium\Db\Shelf;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\Slot;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Db\BottleMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Util\Uuid;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IL10N;
use Throwable;

class CellarService {

	public const DEFAULT_COMPARTMENTS = 4;
	public const DEFAULT_LEVELS = 3;
	public const DEFAULT_COLUMNS_FRONT = 6;
	public const DEFAULT_COLUMNS_BACK = 7;
	public const MAX_COMPARTMENTS = 20;
	public const MAX_LEVELS = 10;
	public const MAX_COLUMNS = 30;
	public const MAX_SLOTS_PER_COMPARTMENT = 400;
	public const MAX_SLOTS_PER_SHELF_CALL = 2000;
	public const MAX_COMPARTMENTS_PER_SHELF = 50;
	public const MAX_SHELVES_PER_CELLAR = 100;
	public const DEFAULT_CURRENCY = 'EUR';

	public function __construct(
		private readonly CellarMapper $cellarMapper,
		private readonly ShelfMapper $shelfMapper,
		private readonly CompartmentMapper $compartmentMapper,
		private readonly LevelMapper $levelMapper,
		private readonly SlotMapper $slotMapper,
		private readonly BottleMapper $bottleMapper,
		private readonly IDBConnection $db,
		private readonly IL10N $l10n,
		private readonly ?SyncLogService $syncLog = null,
		private readonly ?CellarShareService $cellarShareService = null,
	) {
	}

	/** Creates a first cellar with one default shelf for a new user. */
	public function createDefaultCellar(string $userId): Cellar {
		$existing = $this->cellarMapper->findByOwner($userId);
		if ($existing !== []) {
			return $existing[0];
		}

		return $this->createCellarWithDefaultShelf(
			$userId,
			$this->l10n->t('Mein Weinkeller'),
			self::DEFAULT_CURRENCY,
			null,
		);
	}

	/** @return list<Cellar> all cellars of the owner, oldest first */
	public function listCellars(string $userId): array {
		return $this->cellarMapper->findByOwner($userId);
	}

	/** Creates an additional cellar with one default shelf. */
	public function createCellar(
		string $userId,
		string $name,
		?string $currency = null,
		?string $location = null,
	): Cellar {
		$name = $this->normalizeCellarName($name);
		$normalizedCurrency = $this->normalizeCurrency($currency, self::DEFAULT_CURRENCY);
		$normalizedLocation = $this->normalizeLocation($location);
		return $this->createCellarWithDefaultShelf($userId, $name, $normalizedCurrency, $normalizedLocation);
	}

	private function createCellarWithDefaultShelf(
		string $userId,
		string $name,
		string $currency,
		?string $location,
	): Cellar {
		$this->db->beginTransaction();
		try {
			$cellar = new Cellar();
			$cellar->setUuid(Uuid::generate());
			$cellar->setOwnerUserId($userId);
			$cellar->setName($name);
			$cellar->setCurrency($currency);
			$cellar->setLocation($location);
			$cellar->setCreatedAt(new DateTime());
			$cellar = $this->cellarMapper->insert($cellar);
			$this->syncLog?->record($userId, 'cellar', (int)$cellar->getId(), 'create');

			$this->createShelfInternal(
				$cellar->getId(),
				$this->l10n->t('Regal %s', ['1']),
				0,
				self::DEFAULT_COMPARTMENTS,
				self::DEFAULT_LEVELS,
				self::DEFAULT_COLUMNS_FRONT,
				self::DEFAULT_COLUMNS_BACK,
				$userId,
			);

			$this->db->commit();
			return $cellar;
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * Wizard: creates a new named shelf with uniform level config.
	 *
	 * @param array<int, array{columnsFront: int, columnsBack: int|null}> $levelsConfig per-level config
	 */
	public function createShelf(
		string $userId,
		string $name,
		int $compartmentCount,
		array $levelsConfig,
		?string $kind = null,
	): Shelf {
		$levels = $this->validateShelfCreation($name, $compartmentCount, $levelsConfig);
		$normalizedKind = $this->normalizeShelfKind($kind);

		$this->db->beginTransaction();
		try {
			$cellar = $this->getOrCreateCellar($userId);
			$shelf = $this->insertShelfWithCompartments(
				$cellar->getId(),
				$userId,
				$name,
				$compartmentCount,
				$levels,
				$normalizedKind,
			);
			$this->db->commit();
			return $shelf;
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * Wizard: creates a new shelf in one specific owned cellar.
	 *
	 * @param array<int, array{columnsFront: int, columnsBack: int|null}> $levelsConfig per-level config
	 */
	public function createShelfInCellar(
		int $cellarId,
		string $userId,
		string $name,
		int $compartmentCount,
		array $levelsConfig,
		?string $kind = null,
	): Shelf {
		$levels = $this->validateShelfCreation($name, $compartmentCount, $levelsConfig);
		$normalizedKind = $this->normalizeShelfKind($kind);

		$this->db->beginTransaction();
		try {
			try {
				$cellar = $this->cellarMapper->findOneByOwner($cellarId, $userId);
			} catch (DoesNotExistException $e) {
				throw new NotFoundException("Cellar {$cellarId} not found", 0, $e);
			}
			$shelf = $this->insertShelfWithCompartments(
				$cellar->getId(),
				$userId,
				$name,
				$compartmentCount,
				$levels,
				$normalizedKind,
			);
			$this->db->commit();
			return $shelf;
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/** Normalizes a shelf kind; null defaults to `shelf`, anything unknown is rejected. */
	private function normalizeShelfKind(?string $kind): string {
		if ($kind === null) {
			return Shelf::DEFAULT_KIND;
		}
		$normalized = strtolower(trim($kind));
		if (!in_array($normalized, Shelf::KINDS, true)) {
			throw new ValidationException('kind must be one of: ' . implode(', ', Shelf::KINDS));
		}
		return $normalized;
	}

	/**
	 * @param array<int, mixed> $levelsConfig
	 * @return list<array{front: int, back: ?int}>
	 */
	private function validateShelfCreation(string $name, int $compartmentCount, array $levelsConfig): array {
		if ($compartmentCount < 1 || $compartmentCount > self::MAX_COMPARTMENTS) {
			throw new \InvalidArgumentException('compartmentCount must be 1–' . self::MAX_COMPARTMENTS);
		}
		$levels = $this->normalizeLevelsConfig($levelsConfig);
		$slotsPerCompartment = $this->countSlots($levels);
		if ($compartmentCount * $slotsPerCompartment > self::MAX_SLOTS_PER_SHELF_CALL) {
			throw new \InvalidArgumentException(
				'A shelf call may insert at most ' . self::MAX_SLOTS_PER_SHELF_CALL . ' slots'
			);
		}
		FieldLimits::assertLength($name, 'name', FieldLimits::NAME);
		return $levels;
	}

	/**
	 * Inserts a shelf and its compartments/levels/slots inside an open transaction.
	 *
	 * @param list<array{front: int, back: ?int}> $levels
	 */
	private function insertShelfWithCompartments(
		int $cellarId,
		string $userId,
		string $name,
		int $compartmentCount,
		array $levels,
		string $kind = Shelf::DEFAULT_KIND,
	): Shelf {
		$existingShelves = $this->shelfMapper->findByCellar($cellarId);
		if (count($existingShelves) + 1 > self::MAX_SHELVES_PER_CELLAR) {
			throw new \InvalidArgumentException(
				'A cellar may contain at most ' . self::MAX_SHELVES_PER_CELLAR . ' shelves'
			);
		}
		$sortOrder = count($existingShelves);

		$shelf = new Shelf();
		$shelf->setUuid(Uuid::generate());
		$shelf->setCellarId($cellarId);
		$shelf->setName($name);
		$shelf->setSortOrder($sortOrder);
		$shelf->setKind($kind);
		$shelf = $this->shelfMapper->insert($shelf);
		$this->syncLog?->record($userId, 'shelf', (int)$shelf->getId(), 'create');

		for ($c = 0; $c < $compartmentCount; $c++) {
			$comp = new Compartment();
			$comp->setUuid(Uuid::generate());
			$comp->setShelfId($shelf->getId());
			$comp->setLabel($this->l10n->t('Fach %s', [(string)($c + 1)]));
			$comp->setSortOrder($c);
			$comp = $this->compartmentMapper->insert($comp);
			$this->syncLog?->record($userId, 'compartment', (int)$comp->getId(), 'create');

			foreach ($levels as $idx => $level) {
				$this->insertLevelWithSlots($comp->getId(), $idx, $level['front'], $level['back'], $userId);
			}
		}

		return $shelf;
	}

	/** Renames the active (oldest) cellar of a user. */
	public function updateCellarName(string $userId, string $name): Cellar {
		return $this->updateActiveCellar($userId, $name, null);
	}

	/** Updates name, currency and/or location of the active (oldest) cellar of a user. */
	public function updateActiveCellar(
		string $userId,
		?string $name,
		?string $currency,
		?string $location = null,
		bool $locationProvided = false,
	): Cellar {
		$cellars = $this->cellarMapper->findByOwner($userId);
		if ($cellars === []) {
			throw new NotFoundException('No cellar for user');
		}
		return $this->applyCellarUpdate($cellars[0], $userId, $name, $currency, $location, $locationProvided);
	}

	/** Updates name, currency and/or location of one owned cellar. */
	public function updateCellar(
		int $cellarId,
		string $userId,
		?string $name,
		?string $currency,
		?string $location = null,
		bool $locationProvided = false,
	): Cellar {
		try {
			$cellar = $this->cellarMapper->findOneByOwner($cellarId, $userId);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException("Cellar {$cellarId} not found", 0, $e);
		}
		return $this->applyCellarUpdate($cellar, $userId, $name, $currency, $location, $locationProvided);
	}

	private function applyCellarUpdate(
		Cellar $cellar,
		string $userId,
		?string $name,
		?string $currency,
		?string $location,
		bool $locationProvided,
	): Cellar {
		$newName = $name !== null ? $this->normalizeCellarName($name) : null;
		$newCurrency = $currency !== null ? $this->normalizeCurrency($currency) : null;
		$newLocation = $locationProvided ? $this->normalizeLocation($location) : null;
		if ($newName === null && $newCurrency === null && !$locationProvided) {
			return $cellar;
		}
		if ($newName !== null) {
			$cellar->setName($newName);
		}
		if ($newCurrency !== null) {
			$cellar->setCurrency($newCurrency);
		}
		if ($locationProvided) {
			$cellar->setLocation($newLocation);
		}
		$cellar = $this->cellarMapper->update($cellar);
		$this->syncLog?->record($userId, 'cellar', (int)$cellar->getId(), 'update');
		return $cellar;
	}

	/** Trims a location; empty string and null both mean "no location". */
	private function normalizeLocation(?string $location): ?string {
		if ($location === null) {
			return null;
		}
		$location = trim($location);
		if ($location === '') {
			return null;
		}
		FieldLimits::assertLength($location, 'location', FieldLimits::NAME);
		return $location;
	}

	private function normalizeCellarName(string $name): string {
		$name = trim($name);
		if ($name === '') {
			throw new ValidationException('Name is required');
		}
		FieldLimits::assertLength($name, 'name', FieldLimits::NAME);
		return $name;
	}

	private function normalizeCurrency(?string $currency, ?string $default = null): string {
		if ($currency === null) {
			if ($default !== null) {
				return $default;
			}
			throw new ValidationException('Currency is required');
		}
		$normalized = strtoupper(trim($currency));
		if (preg_match('/^[A-Z]{3}$/', $normalized) !== 1) {
			throw new ValidationException('Currency must be a 3-letter ISO code (e.g. EUR)');
		}
		return $normalized;
	}

	/** Updates name and/or kind of a shelf after verifying ownership. */
	public function updateShelf(int $shelfId, string $userId, ?string $name = null, ?string $kind = null): Shelf {
		if ($name === null && $kind === null) {
			throw new ValidationException('Name or kind is required');
		}
		try {
			$shelf = $this->shelfMapper->find($shelfId);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException('Shelf not found');
		}
		$cellar = $this->cellarMapper->find($shelf->getCellarId());
		if ($cellar->getOwnerUserId() !== $userId) {
			throw new NotFoundException('Shelf not found');
		}
		if ($name !== null) {
			FieldLimits::assertLength($name, 'name', FieldLimits::NAME);
		}
		if ($kind !== null) {
			$kind = $this->normalizeShelfKind($kind);
		}
		if ($name !== null) {
			$shelf->setName($name);
		}
		if ($kind !== null) {
			$shelf->setKind($kind);
		}
		$shelf = $this->shelfMapper->update($shelf);
		$this->syncLog?->record($userId, 'shelf', (int)$shelf->getId(), 'update');
		return $shelf;
	}

	/**
	 * Rewrites the shelf order of a cellar from a complete list of shelf ids.
	 *
	 * Takes the full target order rather than a single moved shelf: reordering
	 * touches several sort_order values at once, and applying them one PATCH at
	 * a time would leave duplicate or gapped values behind if a request failed
	 * midway. Renumbering happens in one transaction, densely from 0.
	 *
	 * @param list<int> $shelfIds the cellar's shelves in their new order
	 * @return Shelf[] the shelves in their new order
	 */
	public function reorderShelves(int $cellarId, string $userId, array $shelfIds): array {
		try {
			$cellar = $this->cellarMapper->find($cellarId);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException("Cellar {$cellarId} not found", 0, $e);
		}
		if ($cellar->getOwnerUserId() !== $userId) {
			throw new NotFoundException("Cellar {$cellarId} not found");
		}
		if (count($shelfIds) > self::MAX_SHELVES_PER_CELLAR) {
			throw new ValidationException(
				'A cellar may contain at most ' . self::MAX_SHELVES_PER_CELLAR . ' shelves'
			);
		}

		$existing = $this->shelfMapper->findByCellar($cellarId);
		$existingIds = array_map(static fn (Shelf $s): int => $s->getId(), $existing);

		// The list has to be a permutation of exactly this cellar's shelves.
		// Anything else — a foreign id, a missing one, a duplicate — would
		// silently drop or reorder shelves the caller never saw.
		$given = array_map('intval', $shelfIds);
		if (count($given) !== count(array_unique($given))) {
			throw new ValidationException('Duplicate shelf id in order');
		}
		sort($given);
		$expected = $existingIds;
		sort($expected);
		if ($given !== $expected) {
			throw new ValidationException('Shelf order must list exactly the shelves of this cellar');
		}

		$byId = [];
		foreach ($existing as $shelf) {
			$byId[$shelf->getId()] = $shelf;
		}

		$this->db->beginTransaction();
		try {
			$ordered = [];
			foreach ($shelfIds as $position => $shelfId) {
				$shelf = $byId[(int)$shelfId];
				$shelf->setSortOrder($position);
				$shelf = $this->shelfMapper->update($shelf);
				$this->syncLog?->record($userId, 'shelf', (int)$shelf->getId(), 'update');
				$ordered[] = $shelf;
			}
			$this->db->commit();
			return $ordered;
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/** Destroys a shelf and all its compartments, levels and slots. Bottles go to Parkzone. */
	public function destroyShelf(int $shelfId, string $userId): int {
		$this->db->beginTransaction();
		try {
			try {
				$shelf = $this->shelfMapper->find($shelfId);
			} catch (DoesNotExistException $e) {
				$this->db->rollBack();
				throw new NotFoundException('Shelf not found');
			}
			$cellar = $this->cellarMapper->find($shelf->getCellarId());
			if ($cellar->getOwnerUserId() !== $userId) {
				throw new NotFoundException('Shelf not found');
			}

			$compartments = $this->compartmentMapper->findByShelf($shelfId);
			$movedBottles = 0;
			foreach ($compartments as $comp) {
				$movedBottles += $this->wipeCompartment($comp->getId(), $userId);
				$compartmentId = (int)$comp->getId();
				$this->compartmentMapper->delete($comp);
				$this->syncLog?->record($userId, 'compartment', $compartmentId, 'delete');
			}
			$shelfIdValue = (int)$shelf->getId();
			$this->shelfMapper->delete($shelf);
			$this->syncLog?->record($userId, 'shelf', $shelfIdValue, 'delete');

			$this->db->commit();
			return $movedBottles;
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/** @return array{cellar: Cellar, shelves: list<array{shelf: Shelf, compartments: list<array{compartment: Compartment, levels: Level[]}>}>} */
	public function getActiveCellar(string $userId): array {
		$cellars = $this->cellarMapper->findByOwner($userId);
		if ($cellars === []) {
			throw new NotFoundException('No cellar for user');
		}
		return $this->buildCellarData($cellars[0]);
	}

	/** @return array{cellar: Cellar, shelves: list<array{shelf: Shelf, compartments: list<array{compartment: Compartment, levels: Level[]}>}>} */
	public function getCellar(int $cellarId, string $userId): array {
		try {
			$cellar = $this->cellarMapper->findOneByOwner($cellarId, $userId);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException("Cellar {$cellarId} not found", 0, $e);
		}
		return $this->buildCellarData($cellar);
	}

	/**
	 * @return array{cellar: Cellar, shelves: list<array{shelf: Shelf, compartments: list<array{compartment: Compartment, levels: Level[]}>}>}
	 */
	private function buildCellarData(Cellar $cellar): array {
		$shelves = $this->shelfMapper->findByCellar($cellar->getId());
		$result = [];
		foreach ($shelves as $shelf) {
			$compartments = $this->compartmentMapper->findByShelf($shelf->getId());
			$compData = [];
			foreach ($compartments as $comp) {
				$compData[] = [
					'compartment' => $comp,
					'levels' => $this->levelMapper->findByCompartment($comp->getId()),
				];
			}
			$result[] = ['shelf' => $shelf, 'compartments' => $compData];
		}

		return ['cellar' => $cellar, 'shelves' => $result];
	}

	/**
	 * Deletes one owned cellar with all its shelves/compartments/levels/slots.
	 * Bottles go to Parkzone (slot cleared, status untouched). Refuses to delete
	 * the owner's last remaining cellar. Shares are grants on the owner's data
	 * space, so any share stored against the deleted cellar is moved to the
	 * oldest remaining cellar first. Returns the number of bottles moved.
	 */
	public function deleteCellar(int $cellarId, string $userId): int {
		$this->db->beginTransaction();
		try {
			// Lock the owner's cellars for the transaction: choosing the share
			// target and deleting the cellar must not interleave with another
			// deletion of the same owner.
			$cellars = $this->cellarMapper->findByOwnerForUpdate($userId);
			$cellar = null;
			$targetCellar = null;
			foreach ($cellars as $candidate) {
				if ((int)$candidate->getId() === $cellarId) {
					$cellar = $candidate;
					continue;
				}
				if ($targetCellar === null) {
					$targetCellar = $candidate;
				}
			}
			if ($cellar === null) {
				throw new NotFoundException("Cellar {$cellarId} not found");
			}
			if ($targetCellar === null) {
				throw new ValidationException('Cannot delete the last cellar');
			}

			$movedBottles = 0;
			foreach ($this->shelfMapper->findByCellar($cellarId) as $shelf) {
				foreach ($this->compartmentMapper->findByShelf((int)$shelf->getId()) as $comp) {
					$movedBottles += $this->wipeCompartment((int)$comp->getId(), $userId);
					$compartmentId = (int)$comp->getId();
					$this->compartmentMapper->delete($comp);
					$this->syncLog?->record($userId, 'compartment', $compartmentId, 'delete');
				}
				$shelfId = (int)$shelf->getId();
				$this->shelfMapper->delete($shelf);
				$this->syncLog?->record($userId, 'shelf', $shelfId, 'delete');
			}

			$this->cellarShareService?->reassignShares($cellarId, (int)$targetCellar->getId());
			$cellarIdValue = (int)$cellar->getId();
			$this->cellarMapper->delete($cellar);
			$this->syncLog?->record($userId, 'cellar', $cellarIdValue, 'delete');

			$this->db->commit();
			return $movedBottles;
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * Appends a new compartment to an existing shelf with the given level config.
	 *
	 * @param array<int, array{columnsFront: int, columnsBack: int|null}> $levelsConfig
	 */
	public function addCompartmentToShelf(
		int $shelfId,
		string $userId,
		array $levelsConfig,
		?string $label = null,
	): Compartment {
		$levels = $this->normalizeLevelsConfig($levelsConfig);
		if ($label !== null && $label !== '') {
			FieldLimits::assertLength($label, 'label', FieldLimits::NAME);
		}

		$this->db->beginTransaction();
		try {
			try {
				$shelf = $this->shelfMapper->find($shelfId);
				$cellar = $this->cellarMapper->find($shelf->getCellarId());
			} catch (DoesNotExistException $e) {
				throw new NotFoundException("Shelf {$shelfId} not found", 0, $e);
			}
			if ($cellar->getOwnerUserId() !== $userId) {
				throw new NotFoundException("Shelf {$shelfId} not found");
			}

			$existing = $this->compartmentMapper->findByShelf($shelfId);
			if (count($existing) + 1 > self::MAX_COMPARTMENTS_PER_SHELF) {
				throw new \InvalidArgumentException(
					'A shelf may contain at most ' . self::MAX_COMPARTMENTS_PER_SHELF . ' compartments'
				);
			}
			$sortOrder = count($existing);

			$comp = new Compartment();
			$comp->setUuid(Uuid::generate());
			$comp->setShelfId($shelfId);
			$comp->setLabel($label !== null && $label !== '' ? $label : $this->nextDefaultLabel($existing));
			$comp->setSortOrder($sortOrder);
			$comp = $this->compartmentMapper->insert($comp);
			$this->syncLog?->record($userId, 'compartment', (int)$comp->getId(), 'create');

			foreach ($levels as $idx => $level) {
				$this->insertLevelWithSlots($comp->getId(), $idx, $level['front'], $level['back'], $userId);
			}

			$this->db->commit();
			return $comp;
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/** Renames a compartment after verifying ownership. */
	public function updateCompartmentLabel(int $compartmentId, string $userId, string $label): Compartment {
		try {
			$comp = $this->compartmentMapper->find($compartmentId);
		} catch (DoesNotExistException $e) {
			throw new NotFoundException("Compartment {$compartmentId} not found", 0, $e);
		}
		$this->assertCompartmentOwnership($comp, $userId);
		FieldLimits::assertLength($label, 'label', FieldLimits::NAME);
		$comp->setLabel($label);
		$comp = $this->compartmentMapper->update($comp);
		$this->syncLog?->record($userId, 'compartment', (int)$comp->getId(), 'update');
		return $comp;
	}

	/**
	 * Destroys a compartment and all its levels/slots. Bottles go to Parkzone.
	 * Returns the number of bottles moved.
	 */
	public function destroyCompartment(int $compartmentId, string $userId): int {
		$this->db->beginTransaction();
		try {
			try {
				$comp = $this->compartmentMapper->find($compartmentId);
			} catch (DoesNotExistException $e) {
				throw new NotFoundException("Compartment {$compartmentId} not found", 0, $e);
			}
			$this->assertCompartmentOwnership($comp, $userId);

			$shelfId = $comp->getShelfId();
			$movedBottles = $this->wipeCompartment($compartmentId, $userId);
			$compartmentIdValue = (int)$comp->getId();
			$this->compartmentMapper->delete($comp);
			$this->syncLog?->record($userId, 'compartment', $compartmentIdValue, 'delete');
			$this->renumberDefaultLabels($shelfId, $userId);

			$this->db->commit();
			return $movedBottles;
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * Returns the next default label ("Fach N" in the user's language) — N is
	 * the highest existing default + 1, fallback to (count + 1) when no
	 * default-labeled compartment exists yet.
	 *
	 * @param Compartment[] $existing
	 */
	private function nextDefaultLabel(array $existing): string {
		$maxN = 0;
		foreach ($existing as $comp) {
			$n = $this->defaultLabelNumber($comp->getLabel());
			if ($n !== null && $n > $maxN) {
				$maxN = $n;
			}
		}
		return $this->formatDefaultLabel($maxN > 0 ? $maxN + 1 : count($existing) + 1);
	}

	/**
	 * Renumbers default-labeled compartments of a shelf sequentially based on
	 * their sort_order ASC. Default labels are recognized in the current
	 * language as well as legacy German `Fach N` and French Android
	 * `Casier N` labels. Custom labels are left untouched but their position
	 * counts toward the index so the visible sequence stays consistent.
	 *
	 * Must be called inside an open transaction.
	 */
	private function renumberDefaultLabels(int $shelfId, string $userId): void {
		$compartments = $this->compartmentMapper->findByShelf($shelfId);
		// findByShelf already orders by sort_order ASC
		$defaultIndex = 0;
		foreach ($compartments as $comp) {
			$defaultIndex++;
			$label = $comp->getLabel();
			if ($this->defaultLabelNumber($label) !== null) {
				$desired = $this->formatDefaultLabel($defaultIndex);
				if ($label !== $desired) {
					$comp->setLabel($desired);
					$comp = $this->compartmentMapper->update($comp);
					$this->syncLog?->record($userId, 'compartment', (int)$comp->getId(), 'update');
				}
			}
		}
	}

	private function formatDefaultLabel(int $number): string {
		return $this->l10n->t('Fach %s', [(string)$number]);
	}

	/**
	 * Number of a default compartment label, or null for a custom label.
	 * Recognizes the localized default pattern, legacy German `Fach N` labels
	 * and French Android `Casier N` labels already stored in existing cellars.
	 */
	private function defaultLabelNumber(?string $label): ?int {
		if ($label === null || $label === '') {
			return null;
		}
		foreach ($this->defaultLabelPatterns() as $pattern) {
			if (preg_match($pattern, $label, $matches) === 1) {
				return (int)$matches[1];
			}
		}
		return null;
	}

	/** @return list<string> */
	private function defaultLabelPatterns(): array {
		$patterns = [];
		// Format the translated template with a sentinel to split prefix and
		// suffix around the number, whatever the language puts around it.
		$localized = $this->l10n->t('Fach %s', ['__VINARIUM_N__']);
		$pos = strpos($localized, '__VINARIUM_N__');
		if ($pos !== false) {
			$prefix = substr($localized, 0, $pos);
			$suffix = substr($localized, $pos + strlen('__VINARIUM_N__'));
			$patterns[] = '/^' . preg_quote($prefix, '/') . '(\d+)' . preg_quote($suffix, '/') . '$/u';
		}
		// Legacy labels created before localization, kept readable in any language.
		$patterns[] = '/^Fach (\d+)$/u';
		// French Android app labels (`Casier %d`).
		$patterns[] = '/^Casier (\d+)$/u';
		return array_values(array_unique($patterns));
	}

	/**
	 * Reconfigures levels for a compartment. Rebuilds all slots.
	 * Returns the number of bottles moved to Parkzone.
	 *
	 * @param array<int, array{columnsFront: int, columnsBack: int|null}> $levelsConfig
	 */
	public function reconfigureCompartment(
		int $compartmentId,
		array $levelsConfig,
		string $userId,
	): int {
		$levels = $this->normalizeLevelsConfig($levelsConfig);

		$this->db->beginTransaction();
		try {
			$comp = $this->compartmentMapper->find($compartmentId);
			$this->assertCompartmentOwnership($comp, $userId);

			$movedBottles = $this->wipeCompartment($compartmentId, $userId);

			foreach ($levels as $idx => $level) {
				$this->insertLevelWithSlots($compartmentId, $idx, $level['front'], $level['back'], $userId);
			}

			$this->db->commit();
			return $movedBottles;
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	// --- private helpers ---

	/**
	 * Validates a wizard level configuration and normalizes it to a list of
	 * front/back column counts.
	 *
	 * @param array<int, mixed> $levelsConfig
	 * @return list<array{front: int, back: ?int}>
	 * @throws \InvalidArgumentException
	 */
	private function normalizeLevelsConfig(array $levelsConfig): array {
		if ($levelsConfig === []) {
			throw new \InvalidArgumentException('levelsConfig must not be empty');
		}
		if (count($levelsConfig) > self::MAX_LEVELS) {
			throw new \InvalidArgumentException(
				'levelsConfig must contain at most ' . self::MAX_LEVELS . ' levels'
			);
		}
		$levels = [];
		$slots = 0;
		foreach (array_values($levelsConfig) as $levelDef) {
			if (!is_array($levelDef)) {
				throw new \InvalidArgumentException('levelsConfig entries must be objects');
			}
			$front = (int)($levelDef['columnsFront'] ?? 0);
			if ($front < 0 || $front > self::MAX_COLUMNS) {
				throw new \InvalidArgumentException('columnsFront must be between 0 and ' . self::MAX_COLUMNS);
			}
			$back = null;
			if (isset($levelDef['columnsBack']) && $levelDef['columnsBack'] !== null) {
				$back = (int)$levelDef['columnsBack'];
				if ($back < 0 || $back > self::MAX_COLUMNS) {
					throw new \InvalidArgumentException('columnsBack must be between 0 and ' . self::MAX_COLUMNS);
				}
			}
			$slots += $front + ($back ?? 0);
			if ($slots > self::MAX_SLOTS_PER_COMPARTMENT) {
				throw new \InvalidArgumentException(
					'A compartment may contain at most ' . self::MAX_SLOTS_PER_COMPARTMENT . ' slots'
				);
			}
			$levels[] = ['front' => $front, 'back' => $back];
		}
		return $levels;
	}

	/** @param list<array{front: int, back: ?int}> $levels */
	private function countSlots(array $levels): int {
		$total = 0;
		foreach ($levels as $level) {
			$total += $level['front'] + ($level['back'] ?? 0);
		}
		return $total;
	}

	private function getOrCreateCellar(string $userId): Cellar {
		$cellars = $this->cellarMapper->findByOwner($userId);
		if ($cellars !== []) {
			return $cellars[0];
		}
		$cellar = new Cellar();
		$cellar->setUuid(Uuid::generate());
		$cellar->setOwnerUserId($userId);
		$cellar->setName($this->l10n->t('Mein Weinkeller'));
		$cellar->setCurrency(self::DEFAULT_CURRENCY);
		$cellar->setLocation(null);
		$cellar->setCreatedAt(new DateTime());
		$cellar = $this->cellarMapper->insert($cellar);
		$this->syncLog?->record($userId, 'cellar', (int)$cellar->getId(), 'create');
		return $cellar;
	}

	private function createShelfInternal(
		int $cellarId,
		string $name,
		int $sortOrder,
		int $compartmentCount,
		int $levels,
		int $columnsFront,
		?int $columnsBack,
		string $userId,
	): Shelf {
		$shelf = new Shelf();
		$shelf->setUuid(Uuid::generate());
		$shelf->setCellarId($cellarId);
		$shelf->setName($name);
		$shelf->setSortOrder($sortOrder);
		$shelf->setKind(Shelf::DEFAULT_KIND);
		$shelf = $this->shelfMapper->insert($shelf);
		$this->syncLog?->record($userId, 'shelf', (int)$shelf->getId(), 'create');

		for ($c = 0; $c < $compartmentCount; $c++) {
			$comp = new Compartment();
			$comp->setUuid(Uuid::generate());
			$comp->setShelfId($shelf->getId());
			$comp->setLabel($this->l10n->t('Fach %s', [(string)($c + 1)]));
			$comp->setSortOrder($c);
			$comp = $this->compartmentMapper->insert($comp);
			$this->syncLog?->record($userId, 'compartment', (int)$comp->getId(), 'create');

			for ($l = 0; $l < $levels; $l++) {
				$this->insertLevelWithSlots($comp->getId(), $l, $columnsFront, $columnsBack, $userId);
			}
		}

		return $shelf;
	}

	private function insertLevelWithSlots(int $compId, int $levelNumber, int $front, ?int $back, string $userId): void {
		$level = new Level();
		$level->setUuid(Uuid::generate());
		$level->setCompartmentId($compId);
		$level->setLevelNumber($levelNumber);
		$level->setColumnsFront($front);
		$level->setColumnsBack($back);
		$level->setSortOrder($levelNumber);
		$level = $this->levelMapper->insert($level);
		$this->syncLog?->record($userId, 'level', (int)$level->getId(), 'create');

		for ($col = 0; $col < $front; $col++) {
			$this->insertSlot($compId, $levelNumber, 'front', $col, $userId);
		}
		if ($back !== null) {
			for ($col = 0; $col < $back; $col++) {
				$this->insertSlot($compId, $levelNumber, 'back', $col, $userId);
			}
		}
	}

	/** Clears all slots and levels for a compartment, moves bottles to Parkzone. */
	private function wipeCompartment(int $compartmentId, string $userId): int {
		$slots = $this->slotMapper->findByCompartment($compartmentId);
		$slotIds = array_map(static fn (Slot $s): int => (int)$s->getId(), $slots);
		$levels = $this->levelMapper->findByCompartment($compartmentId);
		$bottles = $slotIds !== [] ? $this->bottleMapper->findBySlotIds($slotIds) : [];
		$moved = $slotIds !== [] ? $this->bottleMapper->clearSlotForSlotIds($slotIds) : 0;
		foreach ($bottles as $bottle) {
			$this->syncLog?->record($userId, 'bottle', (int)$bottle->getId(), 'update');
		}
		$this->slotMapper->deleteByCompartment($compartmentId);
		foreach ($slots as $slot) {
			$this->syncLog?->record($userId, 'slot', (int)$slot->getId(), 'delete');
		}
		$this->levelMapper->deleteByCompartment($compartmentId);
		foreach ($levels as $level) {
			$this->syncLog?->record($userId, 'level', (int)$level->getId(), 'delete');
		}
		return $moved;
	}

	private function insertSlot(int $compartmentId, int $level, string $row, int $col, string $userId): void {
		$slot = new Slot();
		$slot->setUuid(Uuid::generate());
		$slot->setCompartmentId($compartmentId);
		$slot->setLevel($level);
		$slot->setRow($row);
		$slot->setColumn($col);
		$slot = $this->slotMapper->insert($slot);
		$this->syncLog?->record($userId, 'slot', (int)$slot->getId(), 'create');
	}

	private function assertCompartmentOwnership(Compartment $comp, string $userId): void {
		try {
			$shelf = $this->shelfMapper->find($comp->getShelfId());
			$cellar = $this->cellarMapper->find($shelf->getCellarId());
		} catch (DoesNotExistException $e) {
			throw new NotFoundException('Compartment hierarchy incomplete', 0, $e);
		}
		if ($cellar->getOwnerUserId() !== $userId) {
			throw new NotFoundException("Compartment {$comp->getId()} not found");
		}
	}
}
