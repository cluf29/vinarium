<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use DateTime;
use OCA\Vinarium\Db\BottleMapper;
use OCA\Vinarium\Db\Cellar;
use OCA\Vinarium\Db\CellarMapper;
use OCA\Vinarium\Db\CellarShare;
use OCA\Vinarium\Db\CellarShareMapper;
use OCA\Vinarium\Db\CompartmentMapper;
use OCA\Vinarium\Db\LevelMapper;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\CellarService;
use OCA\Vinarium\Service\CellarShareService;
use OCA\Vinarium\Service\SyncLogService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end unit scenario for cellar deletion with shares: the mappers are
 * backed by in-memory arrays so both services run against the same state.
 */
class CellarShareCellarDeletionTest extends TestCase {
	/** @var array<int, Cellar> */
	private array $cellars = [];

	/** @var array<int, CellarShare> */
	private array $shares = [];

	private int $nextShareId = 100;

	private CellarService $cellarService;
	private CellarShareService $cellarShareService;

	protected function setUp(): void {
		$this->cellars = [];
		$this->shares = [];
		$this->nextShareId = 100;

		$cellarMapper = $this->createMock(CellarMapper::class);
		$findByOwner = fn (string $owner): array => $this->cellarsOf($owner);
		$cellarMapper->method('findByOwner')->willReturnCallback($findByOwner);
		$cellarMapper->method('findByOwnerForUpdate')->willReturnCallback($findByOwner);
		$cellarMapper->method('find')->willReturnCallback(
			function (int $id): Cellar {
				if (!isset($this->cellars[$id])) {
					throw new DoesNotExistException('Cellar gone');
				}
				return $this->cellars[$id];
			}
		);
		$cellarMapper->method('delete')->willReturnCallback(
			function (Cellar $cellar): Cellar {
				unset($this->cellars[$cellar->getId()]);
				return $cellar;
			}
		);

		$shareMapper = $this->createMock(CellarShareMapper::class);
		$shareMapper->method('findByCellar')->willReturnCallback(function (int $cellarId): array {
			$rows = array_values(array_filter(
				$this->shares,
				static fn (CellarShare $s): bool => $s->getCellarId() === $cellarId,
			));
			usort($rows, static fn (CellarShare $a, CellarShare $b): int => $a->getId() <=> $b->getId());
			return $rows;
		});
		$shareMapper->method('findBySharedUser')->willReturnCallback(function (string $userId): array {
			$rows = array_values(array_filter(
				$this->shares,
				static fn (CellarShare $s): bool => $s->getSharedWithUserId() === $userId,
			));
			usort($rows, static fn (CellarShare $a, CellarShare $b): int => $a->getId() <=> $b->getId());
			return $rows;
		});
		$shareMapper->method('findOneByCellarAndUser')->willReturnCallback(
			function (int $cellarId, string $userId): ?CellarShare {
				foreach ($this->shares as $share) {
					if ($share->getCellarId() === $cellarId && $share->getSharedWithUserId() === $userId) {
						return $share;
					}
				}
				return null;
			}
		);
		$shareMapper->method('insert')->willReturnCallback(function (CellarShare $share): CellarShare {
			$share->setId($this->nextShareId++);
			$this->shares[$share->getId()] = $share;
			return $share;
		});
		$shareMapper->method('update')->willReturnCallback(function (CellarShare $share): CellarShare {
			$this->shares[$share->getId()] = $share;
			return $share;
		});
		$shareMapper->method('delete')->willReturnCallback(function (CellarShare $share): CellarShare {
			unset($this->shares[$share->getId()]);
			return $share;
		});
		$shareMapper->method('deleteByCellarAndUser')->willReturnCallback(
			function (int $cellarId, string $userId): int {
				$deleted = 0;
				foreach ($this->shares as $id => $share) {
					if ($share->getCellarId() === $cellarId && $share->getSharedWithUserId() === $userId) {
						unset($this->shares[$id]);
						$deleted++;
					}
				}
				return $deleted;
			}
		);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => in_array($uid, ['lucas', 'marina'], true)
		);
		$userManager->method('get')->willReturnCallback(function (string $uid): ?IUser {
			if ($uid !== 'lucas' && $uid !== 'marina') {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('getDisplayName')->willReturn(ucfirst($uid));
			return $user;
		});

		$this->cellarShareService = new CellarShareService($cellarMapper, $shareMapper, $userManager);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => $parameters === []
				? $text
				: vsprintf($text, $parameters)
		);
		$this->cellarService = new CellarService(
			$cellarMapper,
			$this->createMock(ShelfMapper::class),
			$this->createMock(CompartmentMapper::class),
			$this->createMock(LevelMapper::class),
			$this->createMock(SlotMapper::class),
			$this->createMock(BottleMapper::class),
			$this->createMock(IDBConnection::class),
			$l10n,
			$this->createMock(SyncLogService::class),
			$this->cellarShareService,
		);
	}

	/** @return Cellar[] */
	private function cellarsOf(string $owner): array {
		$rows = array_values(array_filter(
			$this->cellars,
			static fn (Cellar $c): bool => $c->getOwnerUserId() === $owner,
		));
		usort($rows, static fn (Cellar $a, Cellar $b): int => $a->getId() <=> $b->getId());
		return $rows;
	}

	private function cellar(int $id, string $owner): Cellar {
		$cellar = new Cellar();
		$cellar->setId($id);
		$cellar->setOwnerUserId($owner);
		$cellar->setName('Cave ' . $id);
		$cellar->setCurrency('EUR');
		return $cellar;
	}

	private function share(int $id, int $cellarId, string $userId): CellarShare {
		$share = new CellarShare();
		$share->setId($id);
		$share->setCellarId($cellarId);
		$share->setSharedWithUserId($userId);
		$share->setCreatedAt(new DateTime());
		return $share;
	}

	public function testDeletingOldestCellarKeepsShareResolvableAndVisibleToOwner(): void {
		$this->cellars[1] = $this->cellar(1, 'lucas');
		$this->cellars[2] = $this->cellar(2, 'lucas');
		$this->shares[10] = $this->share(10, 1, 'marina');

		$moved = $this->cellarService->deleteCellar(1, 'lucas');

		$this->assertSame(0, $moved);
		$this->assertArrayNotHasKey(1, $this->cellars);
		$this->assertSame(2, $this->shares[10]->getCellarId());
		$this->assertSame('lucas', $this->cellarShareService->resolveDataOwner('marina'));
		$this->assertSame(
			[['userId' => 'marina', 'displayName' => 'Marina']],
			$this->cellarShareService->listShares('lucas'),
		);

		// Revoking the share keeps working against the remaining cellar.
		$this->cellarShareService->removeShare('lucas', 'marina');
		$this->assertSame([], $this->shares);
		$this->assertSame('marina', $this->cellarShareService->resolveDataOwner('marina'));
	}

	public function testDeletingOldestCellarCollapsesDuplicateGrantOnRemainingCellar(): void {
		$this->cellars[1] = $this->cellar(1, 'lucas');
		$this->cellars[2] = $this->cellar(2, 'lucas');
		$this->shares[10] = $this->share(10, 1, 'marina');
		$this->shares[11] = $this->share(11, 2, 'marina');

		$this->cellarService->deleteCellar(1, 'lucas');

		$this->assertArrayNotHasKey(1, $this->cellars);
		$this->assertSame([11], array_keys($this->shares));
		$this->assertSame(2, $this->shares[11]->getCellarId());
		$this->assertSame('lucas', $this->cellarShareService->resolveDataOwner('marina'));
	}

	public function testDeletingMiddleCellarMovesItsSharesToOldestRemainingCellar(): void {
		$this->cellars[1] = $this->cellar(1, 'lucas');
		$this->cellars[2] = $this->cellar(2, 'lucas');
		$this->cellars[3] = $this->cellar(3, 'lucas');
		$this->shares[10] = $this->share(10, 2, 'marina');

		$this->cellarService->deleteCellar(2, 'lucas');

		$this->assertArrayNotHasKey(2, $this->cellars);
		$this->assertSame(1, $this->shares[10]->getCellarId());
		$this->assertSame('lucas', $this->cellarShareService->resolveDataOwner('marina'));
	}

	public function testDeletingLastCellarRefusesAndLeavesShareIntact(): void {
		$this->cellars[1] = $this->cellar(1, 'lucas');
		$this->shares[10] = $this->share(10, 1, 'marina');

		try {
			$this->cellarService->deleteCellar(1, 'lucas');
			$this->fail('Deleting the last cellar must be refused');
		} catch (ValidationException) {
		}

		$this->assertArrayHasKey(1, $this->cellars);
		$this->assertSame(1, $this->shares[10]->getCellarId());
		$this->assertSame('lucas', $this->cellarShareService->resolveDataOwner('marina'));
	}
}
