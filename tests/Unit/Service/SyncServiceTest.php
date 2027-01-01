<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Db\BottleMapper;
use OCA\Vinarium\Db\CellarMapper;
use OCA\Vinarium\Db\Compartment;
use OCA\Vinarium\Db\CompartmentMapper;
use OCA\Vinarium\Db\Level;
use OCA\Vinarium\Db\LevelMapper;
use OCA\Vinarium\Db\Producer;
use OCA\Vinarium\Db\ProducerMapper;
use OCA\Vinarium\Db\PurchaseMapper;
use OCA\Vinarium\Db\Shelf;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\Slot;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Db\TastingMapper;
use OCA\Vinarium\Db\VintageMapper;
use OCA\Vinarium\Db\WineMapper;
use OCA\Vinarium\Service\SyncLogService;
use OCA\Vinarium\Service\SyncService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SyncServiceTest extends TestCase {
	private SyncLogService&MockObject $log;
	private CellarMapper&MockObject $cellarMapper;
	private ShelfMapper&MockObject $shelfMapper;
	private CompartmentMapper&MockObject $compartmentMapper;
	private LevelMapper&MockObject $levelMapper;
	private SlotMapper&MockObject $slotMapper;
	private ProducerMapper&MockObject $producerMapper;
	private WineMapper&MockObject $wineMapper;
	private VintageMapper&MockObject $vintageMapper;
	private PurchaseMapper&MockObject $purchaseMapper;
	private BottleMapper&MockObject $bottleMapper;
	private TastingMapper&MockObject $tastingMapper;
	private SyncService $service;

	protected function setUp(): void {
		$this->log = $this->createMock(SyncLogService::class);
		$this->cellarMapper = $this->createMock(CellarMapper::class);
		$this->shelfMapper = $this->createMock(ShelfMapper::class);
		$this->compartmentMapper = $this->createMock(CompartmentMapper::class);
		$this->levelMapper = $this->createMock(LevelMapper::class);
		$this->slotMapper = $this->createMock(SlotMapper::class);
		$this->producerMapper = $this->createMock(ProducerMapper::class);
		$this->wineMapper = $this->createMock(WineMapper::class);
		$this->vintageMapper = $this->createMock(VintageMapper::class);
		$this->purchaseMapper = $this->createMock(PurchaseMapper::class);
		$this->bottleMapper = $this->createMock(BottleMapper::class);
		$this->tastingMapper = $this->createMock(TastingMapper::class);
		$this->service = new SyncService(
			$this->log,
			$this->cellarMapper,
			$this->shelfMapper,
			$this->compartmentMapper,
			$this->levelMapper,
			$this->slotMapper,
			$this->producerMapper,
			$this->wineMapper,
			$this->vintageMapper,
			$this->purchaseMapper,
			$this->bottleMapper,
			$this->tastingMapper,
		);
	}

	public function testEmptyLogReturnsSinceAsCursor(): void {
		$this->log->expects($this->once())->method('findSince')
			->with('alice', 42, 11)
			->willReturn([]);

		$result = $this->service->changes('alice', 42, 10);

		$this->assertSame(['cursor' => 42, 'hasMore' => false, 'changes' => []], $result);
	}

	public function testPaginatesAndSetsHasMoreWhenExtraRowExists(): void {
		$this->log->method('findSince')->with('alice', 0, 3)->willReturn([
			['id' => 10, 'entity' => 'shelf', 'entity_id' => 1, 'action' => 'delete'],
			['id' => 11, 'entity' => 'slot', 'entity_id' => 2, 'action' => 'delete'],
			['id' => 12, 'entity' => 'cellar', 'entity_id' => 3, 'action' => 'delete'],
		]);

		$result = $this->service->changes('alice', 0, 2);

		$this->assertTrue($result['hasMore']);
		$this->assertSame(11, $result['cursor']);
		$this->assertCount(2, $result['changes']);
		$this->assertSame(10, $result['changes'][0]['seq']);
		$this->assertSame(11, $result['changes'][1]['seq']);
	}

	public function testCreateEntrySerializesCurrentEntityWithUuid(): void {
		$producer = new Producer();
		$producer->setId(5);
		$producer->setUuid('123e4567-e89b-42d3-a456-426614174000');
		$producer->setOwnerUserId('alice');
		$producer->setName('Domaine');
		$this->producerMapper->expects($this->once())->method('findOneByOwner')
			->with(5, 'alice')->willReturn($producer);
		$this->log->method('findSince')->willReturn([
			['id' => 33, 'entity' => 'producer', 'entity_id' => 5, 'action' => 'create'],
		]);

		$result = $this->service->changes('alice', 0, 10);

		$this->assertSame(33, $result['cursor']);
		$this->assertFalse($result['hasMore']);
		$this->assertSame('create', $result['changes'][0]['action']);
		$this->assertSame('123e4567-e89b-42d3-a456-426614174000', $result['changes'][0]['data']['uuid']);
		$this->assertSame('Domaine', $result['changes'][0]['data']['name']);
	}

	public function testCellarChangesExposeCurrencyForAllOwnerCellars(): void {
		$first = new \OCA\Vinarium\Db\Cellar();
		$first->setId(1);
		$first->setUuid('123e4567-e89b-42d3-a456-426614174010');
		$first->setOwnerUserId('alice');
		$first->setName('Suisse');
		$first->setCurrency('CHF');
		$first->setLocation('Venthône');
		$second = new \OCA\Vinarium\Db\Cellar();
		$second->setId(2);
		$second->setUuid('123e4567-e89b-42d3-a456-426614174011');
		$second->setOwnerUserId('alice');
		$second->setName('Espagne');
		$second->setCurrency('EUR');

		$this->cellarMapper->method('findOneByOwner')->willReturnMap([
			[1, 'alice', $first],
			[2, 'alice', $second],
		]);
		$this->log->method('findSince')->willReturn([
			['id' => 41, 'entity' => 'cellar', 'entity_id' => 1, 'action' => 'create'],
			['id' => 42, 'entity' => 'cellar', 'entity_id' => 2, 'action' => 'update'],
		]);

		$result = $this->service->changes('alice', 0, 10);

		$this->assertCount(2, $result['changes']);
		$this->assertSame('CHF', $result['changes'][0]['data']['currency']);
		$this->assertSame('Venthône', $result['changes'][0]['data']['location']);
		$this->assertSame('EUR', $result['changes'][1]['data']['currency']);
		$this->assertNull($result['changes'][1]['data']['location']);
	}

	public function testShelfChangesExposeKind(): void {
		$fridge = new Shelf();
		$fridge->setId(7);
		$fridge->setUuid('123e4567-e89b-42d3-a456-426614174020');
		$fridge->setCellarId(1);
		$fridge->setName('Frigo 1');
		$fridge->setSortOrder(0);
		$fridge->setKind('fridge');
		$shelf = new Shelf();
		$shelf->setId(8);
		$shelf->setUuid('123e4567-e89b-42d3-a456-426614174021');
		$shelf->setCellarId(1);
		$shelf->setName('Regal 1');
		$shelf->setSortOrder(1);

		$this->shelfMapper->method('findOneByOwner')->willReturnMap([
			[7, 'alice', $fridge],
			[8, 'alice', $shelf],
		]);
		$this->log->method('findSince')->willReturn([
			['id' => 51, 'entity' => 'shelf', 'entity_id' => 7, 'action' => 'create'],
			['id' => 52, 'entity' => 'shelf', 'entity_id' => 8, 'action' => 'create'],
		]);

		$result = $this->service->changes('alice', 0, 10);

		$this->assertSame('fridge', $result['changes'][0]['data']['kind']);
		$this->assertSame('shelf', $result['changes'][1]['data']['kind']);
	}

	public function testMissingEntityOnNonDeleteEntryBecomesDelete(): void {
		$this->producerMapper->method('findOneByOwner')
			->willThrowException(new DoesNotExistException('gone'));
		$this->log->method('findSince')->willReturn([
			['id' => 4, 'entity' => 'producer', 'entity_id' => 99, 'action' => 'update'],
		]);

		$result = $this->service->changes('alice', 0, 10);

		$this->assertSame('delete', $result['changes'][0]['action']);
		$this->assertNull($result['changes'][0]['data']);
	}

	public function testExplicitDeleteSkipsLoading(): void {
		$this->producerMapper->expects($this->never())->method('findOneByOwner');
		$this->log->method('findSince')->willReturn([
			['id' => 7, 'entity' => 'producer', 'entity_id' => 99, 'action' => 'delete'],
		]);

		$result = $this->service->changes('alice', 0, 10);

		$this->assertSame([
			'seq' => 7, 'entity' => 'producer', 'action' => 'delete', 'id' => 99, 'data' => null,
		], $result['changes'][0]);
	}

	public function testStructureEntitiesLoadWithOwnerScope(): void {
		$shelf = new Shelf();
		$shelf->setId(8);
		$shelf->setUuid('123e4567-e89b-42d3-a456-426614174001');
		$shelf->setCellarId(1);
		$shelf->setName('Regal');
		$shelf->setSortOrder(0);
		$this->shelfMapper->expects($this->once())->method('findOneByOwner')
			->with(8, 'alice')->willReturn($shelf);
		$this->shelfMapper->expects($this->never())->method('find');
		$this->log->method('findSince')->willReturn([
			['id' => 1, 'entity' => 'shelf', 'entity_id' => 8, 'action' => 'create'],
		]);

		$result = $this->service->changes('alice', 0, 10);

		$this->assertSame('Regal', $result['changes'][0]['data']['name']);
		$this->assertSame('123e4567-e89b-42d3-a456-426614174001', $result['changes'][0]['data']['uuid']);
	}

	/** @return array<string, array{string, string}> */
	public static function structureEntityProvider(): array {
		return [
			'shelf' => ['shelf', Shelf::class],
			'compartment' => ['compartment', Compartment::class],
			'level' => ['level', Level::class],
			'slot' => ['slot', Slot::class],
		];
	}

	/**
	 * @dataProvider structureEntityProvider
	 */
	public function testAllStructureEntitiesAreLoadedThroughOwnerScopedMapper(string $entityName, string $entityClass): void {
		$entity = new $entityClass();
		$entity->setId(8);
		$entity->setUuid('123e4567-e89b-42d3-a456-426614174001');
		$mapper = match ($entityName) {
			'shelf' => $this->shelfMapper,
			'compartment' => $this->compartmentMapper,
			'level' => $this->levelMapper,
			'slot' => $this->slotMapper,
		};
		$mapper->expects($this->once())->method('findOneByOwner')
			->with(8, 'alice')->willReturn($entity);
		$mapper->expects($this->never())->method('find');
		$this->log->method('findSince')->willReturn([
			['id' => 1, 'entity' => $entityName, 'entity_id' => 8, 'action' => 'create'],
		]);

		$result = $this->service->changes('alice', 0, 10);

		$this->assertSame('create', $result['changes'][0]['action']);
		$this->assertSame('123e4567-e89b-42d3-a456-426614174001', $result['changes'][0]['data']['uuid']);
	}

	public function testForeignOwnerStructureEntryBecomesDelete(): void {
		$this->slotMapper->method('findOneByOwner')
			->with(9, 'alice')
			->willThrowException(new DoesNotExistException('foreign slot'));
		$this->slotMapper->expects($this->never())->method('find');
		$this->log->method('findSince')->willReturn([
			['id' => 5, 'entity' => 'slot', 'entity_id' => 9, 'action' => 'update'],
		]);

		$result = $this->service->changes('alice', 0, 10);

		$this->assertSame('delete', $result['changes'][0]['action']);
		$this->assertNull($result['changes'][0]['data']);
	}
}
