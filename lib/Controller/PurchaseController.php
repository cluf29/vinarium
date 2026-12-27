<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Controller;

use OCA\Vinarium\AppInfo\Application;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\BottleService;
use OCA\Vinarium\Service\CellarShareService;
use OCA\Vinarium\Service\PurchaseService;
use OCA\Vinarium\Service\PurchaseWizardService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

class PurchaseController extends Controller {

	public function __construct(
		IRequest $request,
		private readonly ?string $userId,
		private readonly PurchaseService $purchaseService,
		private readonly BottleService $bottleService,
		private readonly PurchaseWizardService $purchaseWizardService,
		private readonly CellarShareService $cellarShareService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Creates producer/wine/vintage (as needed) plus the purchase and its
	 * bottles in a single transaction. Used by the purchase wizard so nothing
	 * is persisted until the wizard is completed.
	 */
	#[NoAdminRequired]
	public function createFromWizard(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$result = $this->purchaseWizardService->create($ownerId, [
				'producer' => $this->request->getParam('producer'),
				'wine' => $this->request->getParam('wine'),
				'vintage' => $this->request->getParam('vintage'),
				'purchase' => $this->request->getParam('purchase'),
			]);
			return new DataResponse($result, Http::STATUS_CREATED);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function all(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		return new DataResponse($this->purchaseService->listAll($ownerId));
	}

	#[NoAdminRequired]
	public function vendors(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		return new DataResponse($this->purchaseService->listVendors($ownerId));
	}

	#[NoAdminRequired]
	public function index(int $vintageId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			return new DataResponse($this->purchaseService->listByVintage($vintageId, $ownerId));
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	public function show(int $id): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			return new DataResponse($this->purchaseService->get($id, $ownerId));
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Creates a purchase AND bulk-creates the matching bottles in the parkzone.
	 */
	#[NoAdminRequired]
	public function create(int $vintageId, array $data = []): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$purchase = $this->purchaseService->create($ownerId, $vintageId, $data);
			$bottles = $this->bottleService->createBottlesForPurchase($purchase->getId(), $ownerId);
			return new DataResponse([
				'purchase' => $purchase,
				'bottles' => $bottles,
			], Http::STATUS_CREATED);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function update(int $id, array $data = []): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			return new DataResponse($this->purchaseService->update($id, $ownerId, $data));
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$this->purchaseService->delete($id, $ownerId);
			return new DataResponse(null, Http::STATUS_NO_CONTENT);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_CONFLICT);
		}
	}

	private function unauthorized(): DataResponse {
		return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
	}
}
