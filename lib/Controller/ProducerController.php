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
use OCA\Vinarium\Service\CellarShareService;
use OCA\Vinarium\Service\ProducerService;
use OCA\Vinarium\Util\Uuid;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

class ProducerController extends Controller {

	public function __construct(
		IRequest $request,
		private readonly ?string $userId,
		private readonly ProducerService $producerService,
		private readonly CellarShareService $cellarShareService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		return new DataResponse($this->producerService->list($ownerId));
	}

	#[NoAdminRequired]
	public function show(int $id): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			return new DataResponse($this->producerService->get($id, $ownerId));
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	public function create(
		string $name,
		?string $country = null,
		?string $region = null,
		?string $website = null,
		?string $notes = null,
		?string $uuid = null,
	): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		if (trim($name) === '') {
			return new DataResponse(['error' => 'Name is required'], Http::STATUS_BAD_REQUEST);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$normalizedUuid = null;
		if ($uuid !== null) {
			$normalizedUuid = Uuid::normalize($uuid);
			if ($normalizedUuid === null) {
				return new DataResponse(['error' => 'Invalid UUID (expected UUID v4)'], Http::STATUS_BAD_REQUEST);
			}
			$existing = $this->producerService->findByUuid($normalizedUuid, $ownerId);
			if ($existing !== null) {
				return new DataResponse($existing);
			}
		}
		try {
			$producer = $normalizedUuid !== null
				? $this->producerService->create($ownerId, $name, $country, $region, $website, $notes, $normalizedUuid)
				: $this->producerService->create($ownerId, $name, $country, $region, $website, $notes);
			return new DataResponse($producer, Http::STATUS_CREATED);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function update(int $id, array $data = []): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			return new DataResponse($this->producerService->update($id, $ownerId, $data));
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$this->producerService->delete($id, $ownerId);
			return new DataResponse(null, Http::STATUS_NO_CONTENT);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}
}
