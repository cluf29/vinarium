<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use DateTime;
use OCA\Vinarium\Db\Cellar;
use OCA\Vinarium\Db\CellarMapper;
use OCA\Vinarium\Db\CellarShare;
use OCA\Vinarium\Db\CellarShareMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\CellarShareService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CellarShareServiceTest extends TestCase {
	private CellarMapper&MockObject $cellarMapper;
	private CellarShareMapper&MockObject $shareMapper;
	private IUserManager&MockObject $userManager;
	private CellarShareService $service;

	protected function setUp(): void {
		$this->cellarMapper = $this->createMock(CellarMapper::class);
		$this->shareMapper = $this->createMock(CellarShareMapper::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->service = new CellarShareService($this->cellarMapper, $this->shareMapper, $this->userManager);
	}

	private function cellar(int $id, string $owner): Cellar {
		$cellar = new Cellar();
		$cellar->setId($id);
		$cellar->setOwnerUserId($owner);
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

	private function user(string $uid, ?string $displayName): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getDisplayName')->willReturn($displayName);
		return $user;
	}

	// --- resolveDataOwner ---

	public function testOwnerResolvesToSelfEvenWhenSharedWith(): void {
		$this->cellarMapper->method('findByOwner')->with('lucas')->willReturn([$this->cellar(1, 'lucas')]);
		$this->shareMapper->expects($this->never())->method('findBySharedUser');

		$this->assertSame('lucas', $this->service->resolveDataOwner('lucas'));
	}

	public function testShareeResolvesToCellarOwner(): void {
		$this->cellarMapper->method('findByOwner')->with('marina')->willReturn([]);
		$this->shareMapper->method('findBySharedUser')->with('marina')->willReturn([$this->share(1, 7, 'marina')]);
		$this->cellarMapper->method('find')->with(7)->willReturn($this->cellar(7, 'lucas'));
		$this->userManager->method('userExists')->with('lucas')->willReturn(true);

		$this->assertSame('lucas', $this->service->resolveDataOwner('marina'));
	}

	public function testShareToDeletedOwnerIsSkipped(): void {
		$this->cellarMapper->method('findByOwner')->willReturn([]);
		$this->shareMapper->method('findBySharedUser')->with('marina')->willReturn([
			$this->share(1, 8, 'marina'),
			$this->share(2, 7, 'marina'),
		]);
		$this->cellarMapper->method('find')->willReturnMap([
			[8, $this->cellar(8, 'ghost')],
			[7, $this->cellar(7, 'lucas')],
		]);
		$this->userManager->method('userExists')->willReturnMap([
			['ghost', false],
			['lucas', true],
		]);

		$this->assertSame('lucas', $this->service->resolveDataOwner('marina'));
	}

	public function testOnlyShareWithDeletedOwnerFallsBackToSelf(): void {
		$this->cellarMapper->method('findByOwner')->willReturn([]);
		$this->shareMapper->method('findBySharedUser')->with('marina')->willReturn([$this->share(1, 8, 'marina')]);
		$this->cellarMapper->method('find')->with(8)->willReturn($this->cellar(8, 'ghost'));
		$this->userManager->method('userExists')->with('ghost')->willReturn(false);

		$this->assertSame('marina', $this->service->resolveDataOwner('marina'));
	}

	public function testUserWithoutShareResolvesToSelf(): void {
		$this->cellarMapper->method('findByOwner')->willReturn([]);
		$this->shareMapper->method('findBySharedUser')->willReturn([]);

		$this->assertSame('marina', $this->service->resolveDataOwner('marina'));
	}

	public function testOrphanShareFallsBackToSelf(): void {
		$this->cellarMapper->method('findByOwner')->willReturn([]);
		$this->shareMapper->method('findBySharedUser')->willReturn([$this->share(1, 99, 'marina')]);
		$this->cellarMapper->method('find')->with(99)->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame('marina', $this->service->resolveDataOwner('marina'));
	}

	public function testFirstExistingShareWinsOverOrphan(): void {
		$this->cellarMapper->method('findByOwner')->willReturn([]);
		$this->shareMapper->method('findBySharedUser')->willReturn([
			$this->share(1, 99, 'marina'),
			$this->share(2, 7, 'marina'),
		]);
		$this->cellarMapper->method('find')->willReturnCallback(
			function (int $id): Cellar {
				if ($id === 99) {
					throw new DoesNotExistException('gone');
				}
				return $this->cellar($id, 'lucas');
			}
		);
		$this->userManager->method('userExists')->with('lucas')->willReturn(true);

		$this->assertSame('lucas', $this->service->resolveDataOwner('marina'));
	}

	// --- listShares ---

	public function testListSharesNeedsOwnCellar(): void {
		$this->cellarMapper->method('findByOwner')->with('marina')->willReturn([]);

		$this->expectException(NotFoundException::class);
		$this->service->listShares('marina');
	}

	public function testListSharesUsesOldestCellarWhenOwnerHasSeveralCellars(): void {
		$this->cellarMapper->method('findByOwner')->with('lucas')->willReturn([
			$this->cellar(1, 'lucas'),
			$this->cellar(2, 'lucas'),
		]);
		$this->shareMapper->expects($this->once())->method('findByCellar')->with(1)->willReturn([
			$this->share(5, 1, 'marina'),
		]);
		$this->userManager->method('get')->with('marina')->willReturn($this->user('marina', 'Marina'));

		$this->assertSame(
			[['userId' => 'marina', 'displayName' => 'Marina']],
			$this->service->listShares('lucas')
		);
	}

	public function testListSharesReturnsDisplayNameAndFallback(): void {
		$this->cellarMapper->method('findByOwner')->with('lucas')->willReturn([$this->cellar(1, 'lucas')]);
		$this->shareMapper->method('findByCellar')->with(1)->willReturn([
			$this->share(1, 1, 'marina'),
			$this->share(2, 1, 'ghost'),
		]);
		$this->userManager->method('get')->willReturnCallback(
			fn (string $uid): ?IUser => $uid === 'marina' ? $this->user('marina', 'Marina') : null
		);

		$this->assertSame([
			['userId' => 'marina', 'displayName' => 'Marina'],
			['userId' => 'ghost', 'displayName' => 'ghost'],
		], $this->service->listShares('lucas'));
	}

	// --- addShare ---

	public function testAddShareRejectsEmptyUserId(): void {
		$this->expectException(ValidationException::class);
		$this->service->addShare('lucas', '   ');
	}

	public function testAddShareRejectsOverlongUserId(): void {
		$this->expectException(ValidationException::class);
		$this->service->addShare('lucas', str_repeat('a', 65));
	}

	public function testAddShareRejectsSelf(): void {
		$this->expectException(ValidationException::class);
		$this->service->addShare('lucas', 'lucas');
	}

	public function testAddShareRequiresOwnCellar(): void {
		$this->cellarMapper->method('findByOwner')->with('marina')->willReturn([]);

		$this->expectException(NotFoundException::class);
		$this->service->addShare('marina', 'bob');
	}

	public function testAddShareRejectsUnknownUser(): void {
		$this->cellarMapper->method('findByOwner')->with('lucas')->willReturn([$this->cellar(1, 'lucas')]);
		$this->userManager->method('userExists')->with('nobody')->willReturn(false);
		$this->shareMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->addShare('lucas', 'nobody');
	}

	public function testAddShareRejectsUserWithOwnCellar(): void {
		$this->cellarMapper->method('findByOwner')->willReturnMap([
			['lucas', [$this->cellar(1, 'lucas')]],
			['marina', [$this->cellar(2, 'marina')]],
		]);
		$this->userManager->method('userExists')->with('marina')->willReturn(true);
		$this->shareMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->addShare('lucas', 'marina');
	}

	public function testAddShareIsIdempotent(): void {
		$this->cellarMapper->method('findByOwner')->willReturnMap([
			['lucas', [$this->cellar(1, 'lucas')]],
			['marina', []],
		]);
		$this->userManager->method('userExists')->with('marina')->willReturn(true);
		$this->shareMapper->method('findOneByCellarAndUser')->with(1, 'marina')
			->willReturn($this->share(5, 1, 'marina'));
		$this->userManager->method('get')->with('marina')->willReturn($this->user('marina', 'Marina'));
		$this->shareMapper->expects($this->never())->method('insert');

		$this->assertSame(
			['userId' => 'marina', 'displayName' => 'Marina'],
			$this->service->addShare('lucas', 'marina')
		);
	}

	public function testAddShareCapsAtTwenty(): void {
		$this->cellarMapper->method('findByOwner')->willReturnMap([
			['lucas', [$this->cellar(1, 'lucas')]],
			['marina', []],
		]);
		$this->userManager->method('userExists')->with('marina')->willReturn(true);
		$this->shareMapper->method('findOneByCellarAndUser')->with(1, 'marina')->willReturn(null);
		$existing = [];
		for ($i = 0; $i < CellarShareService::MAX_SHARES_PER_CELLAR; $i++) {
			$existing[] = $this->share($i + 1, 1, 'user' . $i);
		}
		$this->shareMapper->method('findByCellar')->with(1)->willReturn($existing);
		$this->shareMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->addShare('lucas', 'marina');
	}

	public function testAddShareTrimsAndInserts(): void {
		$this->cellarMapper->method('findByOwner')->willReturnMap([
			['lucas', [$this->cellar(1, 'lucas')]],
			['marina', []],
		]);
		$this->userManager->method('userExists')->with('marina')->willReturn(true);
		$this->userManager->method('get')->with('marina')->willReturn($this->user('marina', 'Marina'));
		$this->shareMapper->method('findOneByCellarAndUser')->with(1, 'marina')->willReturn(null);
		$this->shareMapper->method('findByCellar')->with(1)->willReturn([]);
		$inserted = null;
		$this->shareMapper->expects($this->once())->method('insert')->willReturnCallback(
			function (CellarShare $share) use (&$inserted): CellarShare {
				$inserted = $share;
				$share->setId(9);
				return $share;
			}
		);

		$result = $this->service->addShare('lucas', '  marina  ');

		$this->assertSame(['userId' => 'marina', 'displayName' => 'Marina'], $result);
		$this->assertInstanceOf(CellarShare::class, $inserted);
		$this->assertSame(1, $inserted->getCellarId());
		$this->assertSame('marina', $inserted->getSharedWithUserId());
		$this->assertInstanceOf(DateTime::class, $inserted->getCreatedAt());
	}

	// --- reassignShares ---

	public function testReassignSharesMovesRowsToTargetCellar(): void {
		$share = $this->share(5, 1, 'marina');
		$this->shareMapper->expects($this->once())->method('findByCellar')->with(1)->willReturn([$share]);
		$this->shareMapper->method('findOneByCellarAndUser')->with(2, 'marina')->willReturn(null);
		$updated = null;
		$this->shareMapper->expects($this->once())->method('update')->willReturnCallback(
			static function (CellarShare $row) use (&$updated): CellarShare {
				$updated = $row;
				return $row;
			}
		);
		$this->shareMapper->expects($this->never())->method('delete');

		$this->service->reassignShares(1, 2);

		$this->assertSame(2, $updated?->getCellarId());
		$this->assertSame('marina', $updated?->getSharedWithUserId());
	}

	public function testReassignSharesDropsDuplicateGrantAlreadyOnTarget(): void {
		$source = $this->share(5, 1, 'marina');
		$target = $this->share(7, 2, 'marina');
		$this->shareMapper->method('findByCellar')->with(1)->willReturn([$source]);
		$this->shareMapper->method('findOneByCellarAndUser')->with(2, 'marina')->willReturn($target);
		$this->shareMapper->expects($this->once())->method('delete')->with($source);
		$this->shareMapper->expects($this->never())->method('update');

		$this->service->reassignShares(1, 2);
		$this->addToAssertionCount(1);
	}

	public function testReassignSharesToSameCellarIsNoOp(): void {
		$this->shareMapper->expects($this->never())->method('findByCellar');
		$this->shareMapper->expects($this->never())->method('update');
		$this->shareMapper->expects($this->never())->method('delete');

		$this->service->reassignShares(2, 2);
		$this->addToAssertionCount(1);
	}

	// --- removeShare ---

	public function testRemoveShareRequiresOwnCellar(): void {
		$this->cellarMapper->method('findByOwner')->with('marina')->willReturn([]);

		$this->expectException(NotFoundException::class);
		$this->service->removeShare('marina', 'bob');
	}

	public function testRemoveShareThrowsWhenNothingDeleted(): void {
		$this->cellarMapper->method('findByOwner')->with('lucas')->willReturn([$this->cellar(1, 'lucas')]);
		$this->shareMapper->method('deleteByCellarAndUser')->with(1, 'marina')->willReturn(0);

		$this->expectException(NotFoundException::class);
		$this->service->removeShare('lucas', 'marina');
	}

	public function testRemoveShareDeletesRow(): void {
		$this->cellarMapper->method('findByOwner')->with('lucas')->willReturn([$this->cellar(1, 'lucas')]);
		$this->shareMapper->expects($this->once())->method('deleteByCellarAndUser')
			->with(1, 'marina')->willReturn(1);

		$this->service->removeShare('lucas', 'marina');
		$this->addToAssertionCount(1);
	}
}
