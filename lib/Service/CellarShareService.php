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
use OCA\Vinarium\Db\CellarShare;
use OCA\Vinarium\Db\CellarShareMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUserManager;

/**
 * Manages write grants on a cellar and resolves which data owner a session
 * user acts for.
 *
 * Vinarium keeps a single data space per user (owner_user_id on cellars and
 * producers). A user without a cellar of their own acts as the owner of the
 * cellar shared with them; every service call is then scoped to that owner,
 * so all existing ownership checks keep working unchanged. Share management
 * always verifies against the real, authenticated user id.
 */
class CellarShareService {

	public const MAX_SHARES_PER_CELLAR = 20;
	public const MAX_USER_ID_LENGTH = 64;

	public function __construct(
		private readonly CellarMapper $cellarMapper,
		private readonly CellarShareMapper $cellarShareMapper,
		private readonly IUserManager $userManager,
	) {
	}

	/**
	 * Returns the user id whose data the given session user acts on.
	 *
	 * A user owning a cellar always uses their own. Otherwise the owner of the
	 * oldest share whose cellar still exists wins; orphaned shares are skipped.
	 */
	public function resolveDataOwner(string $userId): string {
		if ($this->cellarMapper->findByOwner($userId) !== []) {
			return $userId;
		}
		foreach ($this->cellarShareMapper->findBySharedUser($userId) as $share) {
			try {
				$cellar = $this->cellarMapper->find($share->getCellarId());
			} catch (DoesNotExistException) {
				continue;
			}
			if (!$this->userManager->userExists($cellar->getOwnerUserId())) {
				continue;
			}
			return $cellar->getOwnerUserId();
		}
		return $userId;
	}

	/**
	 * Lists the shares of the caller's own cellar.
	 *
	 * @return list<array{userId: string, displayName: string}>
	 * @throws NotFoundException when the caller owns no cellar
	 */
	public function listShares(string $ownerUserId): array {
		$cellar = $this->getOwnedCellar($ownerUserId);
		$result = [];
		foreach ($this->cellarShareMapper->findByCellar($cellar->getId()) as $share) {
			$result[] = $this->toShareEntry($share->getSharedWithUserId());
		}
		return $result;
	}

	/**
	 * Grants write access on the owner's cellar to another Nextcloud user.
	 *
	 * Idempotent: sharing with an already granted user returns the existing
	 * entry instead of failing or inserting a duplicate.
	 *
	 * @return array{userId: string, displayName: string}
	 * @throws NotFoundException when the caller owns no cellar
	 * @throws ValidationException on invalid input or when the cap is reached
	 */
	public function addShare(string $ownerUserId, string $shareeUserId): array {
		$ownerUserId = trim($ownerUserId);
		$shareeUserId = trim($shareeUserId);
		if ($shareeUserId === '') {
			throw new ValidationException('User id is required');
		}
		if (mb_strlen($shareeUserId) > self::MAX_USER_ID_LENGTH) {
			throw new ValidationException(
				sprintf('User id must be at most %d characters', self::MAX_USER_ID_LENGTH)
			);
		}
		if ($shareeUserId === $ownerUserId) {
			throw new ValidationException('Cannot share a cellar with yourself');
		}

		$cellar = $this->getOwnedCellar($ownerUserId);

		if (!$this->userManager->userExists($shareeUserId)) {
			throw new ValidationException('User not found');
		}
		if ($this->cellarMapper->findByOwner($shareeUserId) !== []) {
			throw new ValidationException('User already has their own cellar');
		}

		$existing = $this->cellarShareMapper->findOneByCellarAndUser($cellar->getId(), $shareeUserId);
		if ($existing !== null) {
			return $this->toShareEntry($shareeUserId);
		}

		$shares = $this->cellarShareMapper->findByCellar($cellar->getId());
		if (count($shares) >= self::MAX_SHARES_PER_CELLAR) {
			throw new ValidationException(
				sprintf('At most %d shares per cellar', self::MAX_SHARES_PER_CELLAR)
			);
		}

		$share = new CellarShare();
		$share->setCellarId($cellar->getId());
		$share->setSharedWithUserId($shareeUserId);
		$share->setCreatedAt(new DateTime());
		$this->cellarShareMapper->insert($share);

		return $this->toShareEntry($shareeUserId);
	}

	/**
	 * Revokes a share on the owner's cellar.
	 *
	 * @throws NotFoundException when the caller owns no cellar or the share does not exist
	 */
	public function removeShare(string $ownerUserId, string $shareeUserId): void {
		$ownerUserId = trim($ownerUserId);
		$shareeUserId = trim($shareeUserId);
		$cellar = $this->getOwnedCellar($ownerUserId);

		$deleted = $this->cellarShareMapper->deleteByCellarAndUser($cellar->getId(), $shareeUserId);
		if ($deleted === 0) {
			throw new NotFoundException('Share not found');
		}
	}

	/**
	 * @throws NotFoundException
	 */
	private function getOwnedCellar(string $ownerUserId): Cellar {
		$cellars = $this->cellarMapper->findByOwner($ownerUserId);
		if ($cellars === []) {
			throw new NotFoundException('No cellar for user');
		}
		return $cellars[0];
	}

	/** @return array{userId: string, displayName: string} */
	private function toShareEntry(string $userId): array {
		$displayName = $this->userManager->get($userId)?->getDisplayName() ?? $userId;
		return [
			'userId' => $userId,
			'displayName' => $displayName,
		];
	}
}
