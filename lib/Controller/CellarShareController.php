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
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/**
 * Share management for the caller's own cellar.
 *
 * Deliberately uses the real session user id, never a resolved effective
 * owner: a sharee must not be able to list, add or revoke shares.
 */
class CellarShareController extends Controller {

	public function __construct(
		IRequest $request,
		private readonly ?string $userId,
		private readonly CellarShareService $cellarShareService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function listShares(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		try {
			return new DataResponse($this->cellarShareService->listShares($this->userId));
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}

	#[NoAdminRequired]
	public function addShare(): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		$sharee = $this->request->getParam('userId');
		$sharee = is_string($sharee) ? $sharee : '';
		try {
			$share = $this->cellarShareService->addShare($this->userId, $sharee);
			return new DataResponse($share, Http::STATUS_CREATED);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	#[NoAdminRequired]
	public function removeShare(string $userId): DataResponse {
		if ($this->userId === null) {
			return $this->unauthorized();
		}
		try {
			$this->cellarShareService->removeShare($this->userId, $userId);
			return new DataResponse(null, Http::STATUS_NO_CONTENT);
		} catch (ValidationException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (NotFoundException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	private function unauthorized(): DataResponse {
		return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
	}
}
