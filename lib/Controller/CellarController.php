<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Controller;

use DateTime;
use OCA\Vinarium\AppInfo\Application;
use OCA\Vinarium\Db\Cellar;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\CellarService;
use OCA\Vinarium\Service\CellarShareService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

class CellarController extends Controller {

	public function __construct(
		IRequest $request,
		private readonly ?string $userId,
		private readonly CellarService $cellarService,
		private readonly SlotMapper $slotMapper,
		private readonly CellarShareService $cellarShareService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function show(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$data = $this->cellarService->getActiveCellar($ownerId);
			$data['isShared'] = $ownerId !== $this->userId;
			$data['canManageShares'] = $ownerId === $this->userId;
			return new DataResponse($data);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	/** Creates the first default cellar+shelf for a new user. */
	#[NoAdminRequired]
	public function create(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$cellar = $this->cellarService->createDefaultCellar($ownerId);
		return new DataResponse($cellar, Http::STATUS_CREATED);
	}

	/** Renames and/or sets the currency of the active (oldest) cellar. */
	#[NoAdminRequired]
	public function update(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$nameParam = $this->requestString('name');
		$currency = $this->requestString('currency');
		$location = $this->parseLocation();
		if (!$location['ok']) {
			return new DataResponse(['error' => 'location must be a string'], Http::STATUS_BAD_REQUEST);
		}
		$name = null;
		if ($nameParam !== null) {
			$name = trim($nameParam);
			if ($name === '') {
				return new DataResponse(['error' => 'Name is required'], Http::STATUS_BAD_REQUEST);
			}
			if (strlen($name) > 255) {
				return new DataResponse(['error' => 'Name too long (max 255 characters)'], Http::STATUS_BAD_REQUEST);
			}
		}
		if ($name === null && $currency === null && !$location['provided']) {
			return new DataResponse(['error' => 'Name is required'], Http::STATUS_BAD_REQUEST);
		}
		try {
			$cellar = ($currency === null && !$location['provided'])
				? $this->cellarService->updateCellarName($ownerId, (string)$name)
				: $this->cellarService->updateActiveCellar(
					$ownerId,
					$name,
					$currency,
					$location['value'],
					$location['provided'],
				);
			return new DataResponse($cellar);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/** Lists all cellars of the resolved data owner, oldest first. */
	#[NoAdminRequired]
	public function listCellars(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$cellars = array_map(
			static fn (Cellar $cellar): array => [
				'id' => $cellar->getId(),
				'uuid' => $cellar->getUuid(),
				'name' => $cellar->getName(),
				'currency' => $cellar->getCurrency(),
				'location' => $cellar->getLocation(),
				'createdAt' => $cellar->getCreatedAt()?->format(DateTime::ATOM),
			],
			$this->cellarService->listCellars($ownerId),
		);
		return new DataResponse(['cellars' => $cellars]);
	}

	/** Creates an additional cellar with its default shelf. */
	#[NoAdminRequired]
	public function createCellar(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$name = trim($this->requestString('name') ?? '');
		$currency = $this->requestString('currency');
		$location = $this->parseLocation();
		if (!$location['ok']) {
			return new DataResponse(['error' => 'location must be a string'], Http::STATUS_BAD_REQUEST);
		}
		if ($name === '') {
			return new DataResponse(['error' => 'Name is required'], Http::STATUS_BAD_REQUEST);
		}
		if (strlen($name) > 255) {
			return new DataResponse(['error' => 'Name too long (max 255 characters)'], Http::STATUS_BAD_REQUEST);
		}
		try {
			$cellar = $this->cellarService->createCellar($ownerId, $name, $currency, $location['value']);
			return new DataResponse($cellar, Http::STATUS_CREATED);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/** Shows one cellar with its shelves (same shape as the legacy show route). */
	#[NoAdminRequired]
	public function showCellar(int $cellarId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$data = $this->cellarService->getCellar($cellarId, $ownerId);
			$data['isShared'] = $ownerId !== $this->userId;
			$data['canManageShares'] = $ownerId === $this->userId;
			return new DataResponse($data);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	/** Updates name and/or currency of one cellar. */
	#[NoAdminRequired]
	public function updateCellar(int $cellarId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$nameParam = $this->requestString('name');
		$currency = $this->requestString('currency');
		$location = $this->parseLocation();
		if (!$location['ok']) {
			return new DataResponse(['error' => 'location must be a string'], Http::STATUS_BAD_REQUEST);
		}
		$name = null;
		if ($nameParam !== null) {
			$name = trim($nameParam);
			if ($name === '') {
				return new DataResponse(['error' => 'Name is required'], Http::STATUS_BAD_REQUEST);
			}
			if (strlen($name) > 255) {
				return new DataResponse(['error' => 'Name too long (max 255 characters)'], Http::STATUS_BAD_REQUEST);
			}
		}
		try {
			$cellar = $this->cellarService->updateCellar(
				$cellarId,
				$ownerId,
				$name,
				$currency,
				$location['value'],
				$location['provided'],
			);
			return new DataResponse($cellar);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/** Deletes one cellar (bottles to Parkzone); refuses the last cellar. */
	#[NoAdminRequired]
	public function destroyCellar(int $cellarId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$this->cellarService->deleteCellar($cellarId, $ownerId);
			return new DataResponse(null, Http::STATUS_NO_CONTENT);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	/** Wizard: creates a new shelf with custom level config. */
	#[NoAdminRequired]
	public function createShelf(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		return $this->createShelfResponse($ownerId, null);
	}

	/** Wizard: creates a new shelf in one specific cellar. */
	#[NoAdminRequired]
	public function createShelfInCellar(int $cellarId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		return $this->createShelfResponse($ownerId, $cellarId);
	}

	private function createShelfResponse(string $ownerId, ?int $cellarId): DataResponse {
		$name = trim($this->requestString('name') ?? '');
		$compartmentCount = (int)($this->request->getParam('compartmentCount') ?? 4);
		$levelsConfig = $this->request->getParam('levelsConfig') ?? [];
		$kind = $this->requestString('kind');

		if ($name === '') {
			return new DataResponse(['error' => 'Name is required'], Http::STATUS_BAD_REQUEST);
		}
		if (strlen($name) > 255) {
			return new DataResponse(['error' => 'Name too long (max 255 characters)'], Http::STATUS_BAD_REQUEST);
		}
		if (!is_array($levelsConfig) || $levelsConfig === []) {
			return new DataResponse(['error' => 'levelsConfig is required'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$shelf = $cellarId === null
				? $this->cellarService->createShelf($ownerId, $name, $compartmentCount, $levelsConfig, $kind)
				: $this->cellarService->createShelfInCellar($cellarId, $ownerId, $name, $compartmentCount, $levelsConfig, $kind);
			return new DataResponse($shelf, Http::STATUS_CREATED);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/** Renames and/or re-types a shelf. */
	#[NoAdminRequired]
	public function updateShelf(int $shelfId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$nameParam = $this->requestString('name');
		$kind = $this->requestString('kind');
		$name = null;
		if ($nameParam !== null) {
			$name = trim($nameParam);
			if ($name === '') {
				return new DataResponse(['error' => 'Name is required'], Http::STATUS_BAD_REQUEST);
			}
			if (strlen($name) > 255) {
				return new DataResponse(['error' => 'Name too long (max 255 characters)'], Http::STATUS_BAD_REQUEST);
			}
		}
		if ($name === null && $kind === null) {
			return new DataResponse(['error' => 'Name is required'], Http::STATUS_BAD_REQUEST);
		}
		try {
			$shelf = $this->cellarService->updateShelf($shelfId, $ownerId, $name, $kind);
			return new DataResponse($shelf);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/**
	 * Rewrites the shelf order of a cellar. Expects the complete target order
	 * as `shelfIds`, not a single moved shelf — see CellarService::reorderShelves.
	 */
	#[NoAdminRequired]
	public function reorderShelves(int $cellarId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$shelfIds = $this->request->getParam('shelfIds');
		if (!is_array($shelfIds)) {
			return new DataResponse(['error' => 'shelfIds must be an array'], Http::STATUS_BAD_REQUEST);
		}
		foreach ($shelfIds as $shelfId) {
			if (!is_numeric($shelfId)) {
				return new DataResponse(['error' => 'shelfIds must contain only numbers'], Http::STATUS_BAD_REQUEST);
			}
		}
		try {
			$shelves = $this->cellarService->reorderShelves($cellarId, $ownerId, array_map('intval', array_values($shelfIds)));
			return new DataResponse($shelves);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/** Destroys a shelf and all its data. Bottles go to Parkzone. */
	#[NoAdminRequired]
	public function destroyShelf(int $shelfId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$moved = $this->cellarService->destroyShelf($shelfId, $ownerId);
			return new DataResponse(['movedToParkzone' => $moved]);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	/** Appends a new compartment to an existing shelf. */
	#[NoAdminRequired]
	public function addCompartment(int $shelfId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$levelsConfig = $this->request->getParam('levelsConfig') ?? [];
		$label = $this->request->getParam('label');
		$label = is_string($label) ? trim($label) : null;
		if (!is_array($levelsConfig) || $levelsConfig === []) {
			return new DataResponse(['error' => 'levelsConfig is required'], Http::STATUS_BAD_REQUEST);
		}
		if ($label !== null && strlen($label) > 255) {
			return new DataResponse(['error' => 'Label too long (max 255 characters)'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$comp = $this->cellarService->addCompartmentToShelf(
				$shelfId,
				$ownerId,
				$levelsConfig,
				$label,
			);
			return new DataResponse($comp, Http::STATUS_CREATED);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	/** Renames a compartment. */
	#[NoAdminRequired]
	public function updateCompartment(int $compartmentId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$label = trim((string)($this->request->getParam('label') ?? ''));
		if ($label === '') {
			return new DataResponse(['error' => 'Label is required'], Http::STATUS_BAD_REQUEST);
		}
		if (strlen($label) > 255) {
			return new DataResponse(['error' => 'Label too long (max 255 characters)'], Http::STATUS_BAD_REQUEST);
		}
		try {
			$comp = $this->cellarService->updateCompartmentLabel($compartmentId, $ownerId, $label);
			return new DataResponse($comp);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/** Deletes a compartment and its slots. Bottles go to Parkzone. */
	#[NoAdminRequired]
	public function destroyCompartment(int $compartmentId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$moved = $this->cellarService->destroyCompartment($compartmentId, $ownerId);
			return new DataResponse(['movedToParkzone' => $moved]);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	/** Returns slots for a compartment (used by frontend to render shelf). */
	#[NoAdminRequired]
	public function slots(int $compartmentId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$active = $this->cellarService->getActiveCellar($ownerId);
		} catch (NotFoundException) {
			return new DataResponse(['error' => 'No cellar'], Http::STATUS_NOT_FOUND);
		}

		if (!$this->compartmentBelongsToCellar($compartmentId, $active)) {
			return new DataResponse(['error' => 'Compartment not owned'], Http::STATUS_FORBIDDEN);
		}

		return new DataResponse($this->slotMapper->findByCompartment($compartmentId));
	}

	/** Reconfigures levels+slots for a compartment. Bottles go to Parkzone. */
	#[NoAdminRequired]
	public function reconfigure(int $compartmentId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$levelsConfig = $this->request->getParam('levelsConfig') ?? [];
		if (!is_array($levelsConfig) || $levelsConfig === []) {
			return new DataResponse(['error' => 'levelsConfig is required'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$moved = $this->cellarService->reconfigureCompartment($compartmentId, $levelsConfig, $ownerId);
			return new DataResponse(['movedToParkzone' => $moved]);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	private function compartmentBelongsToCellar(int $compartmentId, array $cellarData): bool {
		foreach ($cellarData['shelves'] as $entry) {
			foreach ($entry['compartments'] as $compData) {
				if ($compData['compartment']->getId() === $compartmentId) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Absent key, explicit null and empty string are distinct for `location`:
	 * `getParam()` cannot tell an absent key from a null value, so presence is
	 * checked on the full parameter array.
	 *
	 * @return array{ok: bool, provided: bool, value: ?string}
	 */
	private function parseLocation(): array {
		if (!array_key_exists('location', $this->request->getParams())) {
			return ['ok' => true, 'provided' => false, 'value' => null];
		}
		$value = $this->request->getParam('location');
		if ($value !== null && !is_string($value)) {
			return ['ok' => false, 'provided' => true, 'value' => null];
		}
		return ['ok' => true, 'provided' => true, 'value' => $value];
	}

	/** Returns a scalar request param as string; null when absent, '' for non-scalar input. */
	private function requestString(string $key): ?string {
		$value = $this->request->getParam($key);
		if ($value === null) {
			return null;
		}
		return is_string($value) ? $value : '';
	}

	private function unauthorized(): DataResponse {
		return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
	}
}
