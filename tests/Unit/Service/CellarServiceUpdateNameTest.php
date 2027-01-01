<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Db\BottleMapper;
use OCA\Vinarium\Db\Cellar;
use OCA\Vinarium\Db\CellarMapper;
use OCA\Vinarium\Db\CompartmentMapper;
use OCA\Vinarium\Db\LevelMapper;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\CellarService;
use OCA\Vinarium\Service\SyncLogService;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CellarServiceUpdateNameTest extends TestCase {
	private CellarMapper&MockObject $cellarMapper;
	private SyncLogService&MockObject $syncLog;
	private CellarService $service;

	protected function setUp(): void {
		$this->cellarMapper = $this->createMock(CellarMapper::class);
		$this->syncLog = $this->createMock(SyncLogService::class);
		$this->service = new CellarService(
			$this->cellarMapper,
			$this->createMock(ShelfMapper::class),
			$this->createMock(CompartmentMapper::class),
			$this->createMock(LevelMapper::class),
			$this->createMock(SlotMapper::class),
			$this->createMock(BottleMapper::class),
			$this->createMock(IDBConnection::class),
			$this->createMock(IL10N::class),
			$this->syncLog,
		);
	}

	private function givenCellarOwnedBy(string $userId, string $name = 'Ma cave à vin'): Cellar {
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId($userId);
		$cellar->setName($name);
		$this->cellarMapper->method('findByOwner')->with($userId)->willReturn([$cellar]);
		return $cellar;
	}

	public function testRenamesCellarAndRecordsSyncLog(): void {
		$this->givenCellarOwnedBy('alice');
		$this->cellarMapper->expects($this->once())->method('update')
			->willReturnArgument(0);
		$this->syncLog->expects($this->once())->method('record')
			->with('alice', 'cellar', 1, 'update');

		$cellar = $this->service->updateCellarName('alice', '  Cave du salon  ');

		$this->assertSame('Cave du salon', $cellar->getName());
	}

	public function testRejectsEmptyName(): void {
		$this->givenCellarOwnedBy('alice');
		$this->cellarMapper->expects($this->never())->method('update');
		$this->syncLog->expects($this->never())->method('record');

		$this->expectException(ValidationException::class);
		$this->service->updateCellarName('alice', '   ');
	}

	public function testRejectsNameLongerThan255Characters(): void {
		$this->givenCellarOwnedBy('alice');
		$this->cellarMapper->expects($this->never())->method('update');
		$this->syncLog->expects($this->never())->method('record');

		$this->expectException(ValidationException::class);
		$this->service->updateCellarName('alice', str_repeat('a', 256));
	}

	public function testThrowsNotFoundWhenUserHasNoCellar(): void {
		$this->cellarMapper->method('findByOwner')->with('alice')->willReturn([]);
		$this->cellarMapper->expects($this->never())->method('update');
		$this->syncLog->expects($this->never())->method('record');

		$this->expectException(NotFoundException::class);
		$this->service->updateCellarName('alice', 'Cave du salon');
	}
}
