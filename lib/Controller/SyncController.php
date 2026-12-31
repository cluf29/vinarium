<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Controller;

use OCA\Vinarium\AppInfo\Application;
use OCA\Vinarium\Service\CellarShareService;
use OCA\Vinarium\Service\SyncService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/**
 * Delta sync endpoint for the mobile client.
 *
 * Deliberately keeps the CSRF check (no NoCSRFRequired attribute): API clients
 * authenticate with Basic auth and send `OCS-APIRequest: true`, which passes
 * the check while browser sessions still require a token.
 */
class SyncController extends Controller {

	public const DEFAULT_LIMIT = 500;
	public const MAX_LIMIT = 1000;

	public function __construct(
		IRequest $request,
		private readonly ?string $userId,
		private readonly SyncService $syncService,
		private readonly CellarShareService $cellarShareService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function changes(int $since = 0, $limit = self::DEFAULT_LIMIT): DataResponse {
		if ($this->userId === null) {
			return new DataResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}
		$since = max(0, $since);
		$limit = (int)$limit;
		if ($limit < 1) {
			$limit = 1;
		}
		if ($limit > self::MAX_LIMIT) {
			$limit = self::MAX_LIMIT;
		}

		$ownerId = $this->cellarShareService->resolveDataOwner($this->userId);
		return new DataResponse($this->syncService->changes($ownerId, $since, $limit));
	}
}
