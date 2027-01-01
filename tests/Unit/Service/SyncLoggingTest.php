<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Db\Bottle;
use OCA\Vinarium\Db\BottleMapper;
use OCA\Vinarium\Db\Cellar;
use OCA\Vinarium\Db\CellarMapper;
use OCA\Vinarium\Db\Compartment;
use OCA\Vinarium\Db\CompartmentMapper;
use OCA\Vinarium\Db\Level;
use OCA\Vinarium\Db\LevelMapper;
use OCA\Vinarium\Db\Producer;
use OCA\Vinarium\Db\ProducerMapper;
use OCA\Vinarium\Db\Purchase;
use OCA\Vinarium\Db\PurchaseMapper;
use OCA\Vinarium\Db\Shelf;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\Slot;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Db\Tasting;
use OCA\Vinarium\Db\TastingMapper;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\BottleService;
use OCA\Vinarium\Service\CellarService;
use OCA\Vinarium\Service\ProducerService;
use OCA\Vinarium\Service\PurchaseService;
use OCA\Vinarium\Service\SyncLogService;
use OCA\Vinarium\Service\TastingService;
use OCA\Vinarium\Util\Uuid;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SyncLoggingTest extends TestCase {
	private const UUID_A = '11111111-1111-4111-8111-111111111111';
	private const UUID_B = '22222222-2222-4222-a222-222222222222';

	public function testProducerCreateStoresUuidAndLogs(): void {
		$mapper = $this->createMock(ProducerMapper::class);
		$mapper->method('insert')->willReturnCallback(function (Producer $p): Producer {
			$p->setId(5);
			return $p;
		});
		$log = $this->createMock(SyncLogService::class);
		$log->expects($this->once())->method('record')
			->with('alice', 'producer', 5, 'create');

		$service = new ProducerService($mapper, $log);
		$producer = $service->create('alice', 'Domaine', uuid: self::UUID_A);

		$this->assertSame(self::UUID_A, $producer->getUuid());
	}

	public function testProducerCreateRejectsInvalidUuid(): void {
		$mapper = $this->createMock(ProducerMapper::class);
		$mapper->expects($this->never())->method('insert');
		$service = new ProducerService($mapper);

		$this->expectException(ValidationException::class);
		$service->create('alice', 'Domaine', uuid: 'nope');
	}

	public function testProducerCreateGeneratesUuidWhenAbsent(): void {
		$mapper = $this->createMock(ProducerMapper::class);
		$mapper->method('insert')->willReturnArgument(0);
		$service = new ProducerService($mapper);

		$producer = $service->create('alice', 'Domaine');

		$this->assertNotNull($producer->getUuid());
		$this->assertTrue(Uuid::isValidV4($producer->getUuid()));
	}

	public function testCellarCreateShelfLogsAllCreatedStructure(): void {
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('alice');

		$cellarMapper = $this->createMock(CellarMapper::class);
		$cellarMapper->method('findByOwner')->willReturn([$cellar]);
		$shelfMapper = $this->createMock(ShelfMapper::class);
		$shelfMapper->method('findByCellar')->willReturn([]);
		$shelfMapper->method('insert')->willReturnCallback(function (Shelf $s): Shelf {
			$s->setId(11);
			return $s;
		});
		$compartmentMapper = $this->createMock(CompartmentMapper::class);
		$compartmentMapper->method('insert')->willReturnCallback(function (Compartment $c): Compartment {
			$c->setId(21);
			return $c;
		});
		$levelMapper = $this->createMock(LevelMapper::class);
		$levelMapper->method('insert')->willReturnCallback(function (Level $l): Level {
			$l->setId(31);
			return $l;
		});
		$slotMapper = $this->createMock(SlotMapper::class);
		$slotMapper->method('insert')->willReturnCallback(function (Slot $s): Slot {
			$s->setId(41);
			return $s;
		});
		$db = $this->createMock(IDBConnection::class);

		$calls = [];
		$log = $this->createMock(SyncLogService::class);
		$log->method('record')->willReturnCallback(
			function (string $owner, string $entity, int $id, string $action) use (&$calls): void {
				$calls[] = [$owner, $entity, $id, $action];
			}
		);

		$service = new CellarService(
			$cellarMapper, $shelfMapper, $compartmentMapper, $levelMapper,
			$slotMapper, $this->createMock(BottleMapper::class), $db,
			$this->createMock(IL10N::class), $log
		);
		$shelf = $service->createShelf('alice', 'Regal', 1, [
			['columnsFront' => 1, 'columnsBack' => null],
		]);

		$this->assertTrue(Uuid::isValidV4($shelf->getUuid()));
		$this->assertSame([
			['alice', 'shelf', 11, 'create'],
			['alice', 'compartment', 21, 'create'],
			['alice', 'level', 31, 'create'],
			['alice', 'slot', 41, 'create'],
		], $calls);
	}

	public function testCreateBottlesUsesClientUuidsInOrderAndLogsCreates(): void {
		$bottleMapper = $this->createMock(BottleMapper::class);
		$nextId = 101;
		$bottleMapper->method('insert')->willReturnCallback(
			function (Bottle $b) use (&$nextId): Bottle {
				$b->setId($nextId++);
				return $b;
			}
		);
		$purchase = new Purchase();
		$purchase->setId(42);
		$purchase->setQuantity(2);
		$purchaseService = $this->createMock(PurchaseService::class);
		$purchaseService->method('get')->with(42, 'alice')->willReturn($purchase);

		$calls = [];
		$log = $this->createMock(SyncLogService::class);
		$log->method('record')->willReturnCallback(
			function (string $owner, string $entity, int $id, string $action) use (&$calls): void {
				$calls[] = [$owner, $entity, $id, $action];
			}
		);

		$service = new BottleService(
			$bottleMapper,
			$this->createMock(SlotMapper::class),
			$this->createMock(CompartmentMapper::class),
			$this->createMock(ShelfMapper::class),
			$this->createMock(CellarMapper::class),
			$purchaseService,
			$this->createMock(IDBConnection::class),
			UserClockTest::clock($this, '2026-01-15T12:00:00Z'),
			$log,
		);
		$bottles = $service->createBottlesForPurchase(42, 'alice', [self::UUID_A, self::UUID_B]);

		$this->assertSame(2, count($bottles));
		$this->assertSame(self::UUID_A, $bottles[0]->getUuid());
		$this->assertSame(self::UUID_B, $bottles[1]->getUuid());
		$this->assertSame([
			['alice', 'bottle', 101, 'create'],
			['alice', 'bottle', 102, 'create'],
		], $calls);
	}

	public function testCreateBottlesRejectsWrongUuidCountBeforeInsert(): void {
		$bottleMapper = $this->createMock(BottleMapper::class);
		$bottleMapper->expects($this->never())->method('insert');
		$purchase = new Purchase();
		$purchase->setQuantity(2);
		$purchaseService = $this->createMock(PurchaseService::class);
		$purchaseService->method('get')->willReturn($purchase);

		$service = new BottleService(
			$bottleMapper,
			$this->createMock(SlotMapper::class),
			$this->createMock(CompartmentMapper::class),
			$this->createMock(ShelfMapper::class),
			$this->createMock(CellarMapper::class),
			$purchaseService,
			$this->createMock(IDBConnection::class),
			UserClockTest::clock($this, '2026-01-15T12:00:00Z'),
		);

		$this->expectException(ValidationException::class);
		$service->createBottlesForPurchase(42, 'alice', [self::UUID_A]);
	}

	public function testTastingCreateStoresUuidAndLogs(): void {
		$tastingMapper = $this->createMock(TastingMapper::class);
		$tastingMapper->method('insert')->willReturnCallback(function (Tasting $t): Tasting {
			$t->setId(7);
			return $t;
		});
		$bottleService = $this->createMock(BottleService::class);
		$bottleService->method('get')->willReturn(new Bottle());
		$log = $this->createMock(SyncLogService::class);
		$log->expects($this->once())->method('record')
			->with('alice', 'tasting', 7, 'create');

		$service = new TastingService(
			$tastingMapper,
			$bottleService,
			$this->createMock(IDBConnection::class),
			UserClockTest::clock($this, '2026-01-15T12:00:00Z'),
			$log,
		);
		$tasting = $service->create('alice', 42, ['tastedAt' => '2020-01-01'], self::UUID_A);

		$this->assertSame(self::UUID_A, $tasting->getUuid());
	}
}
