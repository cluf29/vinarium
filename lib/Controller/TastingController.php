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
use OCA\Vinarium\Service\PhotoService;
use OCA\Vinarium\Service\TastingService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

class TastingController extends Controller {

	public const MAX_PHOTOS_PER_TASTING = 20;

	public function __construct(
		IRequest $request,
		private readonly ?string $userId,
		private readonly TastingService $tastingService,
		private readonly PhotoService $photoService,
		private readonly CellarShareService $cellarShareService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function details(int $id): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			return new DataResponse($this->tastingService->getDetails($id, $ownerId));
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	public function all(): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		return new DataResponse($this->tastingService->listAll($ownerId));
	}

	#[NoAdminRequired]
	public function stats(): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		return new DataResponse($this->tastingService->getStats($ownerId));
	}

	#[NoAdminRequired]
	public function byBottle(int $bottleId): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			return new DataResponse($this->tastingService->listByBottle($bottleId, $ownerId));
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	public function create(int $bottleId, array $data = []): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$tasting = $this->tastingService->create($ownerId, $bottleId, $data);
			return new DataResponse($tasting, Http::STATUS_CREATED);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	/** Consume bottle + create tasting in one call */
	#[NoAdminRequired]
	public function consume(int $bottleId, array $data = []): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$result = $this->tastingService->consumeWithTasting($ownerId, $bottleId, $data);
			return new DataResponse($result, Http::STATUS_CREATED);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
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
			$tasting = $this->tastingService->update($id, $ownerId, $data);
			return new DataResponse($tasting);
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
			$this->tastingService->delete($id, $ownerId);
			$this->photoService->deleteTastingFolder($ownerId, $id);
			return new DataResponse(null, Http::STATUS_NO_CONTENT);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	public function uploadPhoto(int $id): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		$file = $this->request->getUploadedFile('photo');
		if (empty($file) || !isset($file['tmp_name'])) {
			return new DataResponse(['error' => 'Keine Datei hochgeladen'], Http::STATUS_BAD_REQUEST);
		}
		if ($file['error'] !== UPLOAD_ERR_OK) {
			return new DataResponse(['error' => 'Upload-Fehler'], Http::STATUS_BAD_REQUEST);
		}
		if (($file['size'] ?? 0) > 10 * 1024 * 1024) {
			return new DataResponse(['error' => 'Datei zu groß. Maximum: 10 MB.'], Http::STATUS_BAD_REQUEST);
		}
		try {
			$tasting = $this->tastingService->get($id, $ownerId);
			$existing = $tasting->getPhotoFileIds() ?? [];
			if (count($existing) >= self::MAX_PHOTOS_PER_TASTING) {
				return new DataResponse(
					['error' => 'Maximal ' . self::MAX_PHOTOS_PER_TASTING . ' Fotos pro Verkostung.'],
					Http::STATUS_BAD_REQUEST
				);
			}
			if (!is_uploaded_file($file['tmp_name'])) {
				return new DataResponse(['error' => 'Ungültiger Upload'], Http::STATUS_BAD_REQUEST);
			}
			$mimeType = mime_content_type($file['tmp_name']) ?: 'application/octet-stream';
			$content = file_get_contents($file['tmp_name']);
			if ($content === false) {
				return new DataResponse(['error' => 'Datei konnte nicht gelesen werden'], Http::STATUS_INTERNAL_SERVER_ERROR);
			}
			$fileId = $this->photoService->saveTastingPhoto($ownerId, $id, $content, $mimeType);
			$existing[] = $fileId;
			$tasting->setPhotoFileIds($existing);
			$this->tastingService->save($tasting);
			return new DataResponse(['photo_file_ids' => $existing], Http::STATUS_CREATED);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function deletePhoto(int $id, int $fileId): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		try {
			$tasting = $this->tastingService->get($id, $ownerId);
			$ids = array_map(static fn($fid) => (int)$fid, $tasting->getPhotoFileIds() ?? []);
			if (!in_array($fileId, $ids, true)) {
				return new DataResponse(['error' => 'Foto nicht gefunden'], Http::STATUS_NOT_FOUND);
			}
			$this->photoService->deleteTastingPhoto($ownerId, $id, $fileId);
			$existing = array_values(array_filter(
				$tasting->getPhotoFileIds() ?? [],
				fn($fid) => (int)$fid !== $fileId
			));
			$tasting->setPhotoFileIds($existing ?: null);
			$this->tastingService->save($tasting);
			return new DataResponse(['photo_file_ids' => $existing]);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}
}
