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
use OCA\Vinarium\Db\Compartment;
use OCA\Vinarium\Db\CompartmentMapper;
use OCA\Vinarium\Db\LevelMapper;
use OCA\Vinarium\Db\Shelf;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Service\CellarService;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CellarServiceBoundsTest extends TestCase {
	private CellarMapper&MockObject $cellarMapper;
	private ShelfMapper&MockObject $shelfMapper;
	private CompartmentMapper&MockObject $compartmentMapper;
	private LevelMapper&MockObject $levelMapper;
	private SlotMapper&MockObject $slotMapper;
	private BottleMapper&MockObject $bottleMapper;
	private IDBConnection&MockObject $db;
	private CellarService $service;

	protected function setUp(): void {
		$this->cellarMapper = $this->createMock(CellarMapper::class);
		$this->shelfMapper = $this->createMock(ShelfMapper::class);
		$this->compartmentMapper = $this->createMock(CompartmentMapper::class);
		$this->levelMapper = $this->createMock(LevelMapper::class);
		$this->slotMapper = $this->createMock(SlotMapper::class);
		$this->bottleMapper = $this->createMock(BottleMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->service = new CellarService(
			$this->cellarMapper,
			$this->shelfMapper,
			$this->compartmentMapper,
			$this->levelMapper,
			$this->slotMapper,
			$this->bottleMapper,
			$this->db,
			$this->createMock(IL10N::class),
		);
	}

	public function testCreateShelfRejectsTooManyLevels(): void {
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->createShelf('alice', 'Shelf', 1, array_fill(0, 11, ['columnsFront' => 1, 'columnsBack' => null]));
	}

	public function testCreateShelfRejectsColumnsFrontAboveLimit(): void {
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->createShelf('alice', 'Shelf', 1, [['columnsFront' => 31, 'columnsBack' => null]]);
	}

	public function testCreateShelfRejectsColumnsBackAboveLimit(): void {
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->createShelf('alice', 'Shelf', 1, [['columnsFront' => 1, 'columnsBack' => 31]]);
	}

	public function testCreateShelfRejectsTooManySlotsPerCompartment(): void {
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->createShelf(
			'alice',
			'Shelf',
			1,
			array_fill(0, 10, ['columnsFront' => 30, 'columnsBack' => 30]),
		);
	}

	public function testCreateShelfRejectsTooManySlotsPerShelfCall(): void {
		$this->db->expects($this->never())->method('beginTransaction');

		// 7 compartments * 5 levels * 60 columns = 2100 slots (> 2000), while
		// each compartment stays under the 400-slot cap.
		$this->expectException(\InvalidArgumentException::class);
		$this->service->createShelf(
			'alice',
			'Shelf',
			7,
			array_fill(0, 5, ['columnsFront' => 30, 'columnsBack' => 30]),
		);
	}

	public function testAddCompartmentRejectsTooManyLevels(): void {
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->addCompartmentToShelf(
			1,
			'alice',
			array_fill(0, 11, ['columnsFront' => 1, 'columnsBack' => null]),
		);
	}

	public function testReconfigureRejectsTooManySlotsPerCompartment(): void {
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->reconfigureCompartment(
			1,
			array_fill(0, 10, ['columnsFront' => 30, 'columnsBack' => 30]),
			'alice',
		);
	}

	public function testCreateDefaultCellarReturnsExistingCellar(): void {
		$existing = new Cellar();
		$existing->setId(42);
		$existing->setOwnerUserId('alice');
		$existing->setName('Mein Weinkeller');
		$this->cellarMapper->expects($this->once())->method('findByOwner')
			->with('alice')
			->willReturn([$existing]);
		$this->cellarMapper->expects($this->never())->method('insert');
		$this->db->expects($this->never())->method('beginTransaction');

		$this->assertSame($existing, $this->service->createDefaultCellar('alice'));
	}

	public function testCreateShelfRejectsMoreThanMaximumShelves(): void {
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('alice');
		$this->cellarMapper->method('findByOwner')->with('alice')->willReturn([$cellar]);
		$shelves = [];
		for ($i = 0; $i < CellarService::MAX_SHELVES_PER_CELLAR; $i++) {
			$shelf = new Shelf();
			$shelf->setId($i + 1);
			$shelf->setCellarId(1);
			$shelves[] = $shelf;
		}
		$this->shelfMapper->method('findByCellar')->with(1)->willReturn($shelves);
		$this->shelfMapper->expects($this->never())->method('insert');
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->createShelf('alice', 'Shelf', 1, [['columnsFront' => 1, 'columnsBack' => null]]);
	}

	public function testAddCompartmentRejectsMoreThanMaximumCompartments(): void {
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(1);
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('alice');
		$this->shelfMapper->method('find')->with(5)->willReturn($shelf);
		$this->cellarMapper->method('find')->with(1)->willReturn($cellar);
		$existing = [];
		for ($i = 0; $i < CellarService::MAX_COMPARTMENTS_PER_SHELF; $i++) {
			$comp = new Compartment();
			$comp->setId($i + 1);
			$comp->setShelfId(5);
			$existing[] = $comp;
		}
		$this->compartmentMapper->method('findByShelf')->with(5)->willReturn($existing);
		$this->compartmentMapper->expects($this->never())->method('insert');
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->addCompartmentToShelf(5, 'alice', [['columnsFront' => 1, 'columnsBack' => null]]);
	}

	public function testUpdateShelfOfForeignOwnerIsNotFound(): void {
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(1);
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('bob');
		$this->shelfMapper->method('find')->willReturn($shelf);
		$this->cellarMapper->method('find')->willReturn($cellar);
		$this->shelfMapper->expects($this->never())->method('update');

		$this->expectException(NotFoundException::class);
		$this->service->updateShelf(5, 'alice', 'Hacked');
	}

	public function testDestroyShelfOfForeignOwnerIsNotFound(): void {
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(1);
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('bob');
		$this->shelfMapper->method('find')->willReturn($shelf);
		$this->cellarMapper->method('find')->willReturn($cellar);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		$this->expectException(NotFoundException::class);
		$this->service->destroyShelf(5, 'alice');
	}

	public function testAddCompartmentToForeignShelfIsNotFound(): void {
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(1);
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('bob');
		$this->shelfMapper->method('find')->willReturn($shelf);
		$this->cellarMapper->method('find')->willReturn($cellar);
		$this->compartmentMapper->expects($this->never())->method('insert');
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(NotFoundException::class);
		$this->service->addCompartmentToShelf(5, 'alice', [
			['columnsFront' => 1, 'columnsBack' => null],
		]);
	}

	public function testReconfigureCompartmentOfForeignOwnerIsNotFound(): void {
		$comp = new Compartment();
		$comp->setId(9);
		$comp->setShelfId(5);
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(1);
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('bob');
		$this->compartmentMapper->method('find')->willReturn($comp);
		$this->shelfMapper->method('find')->willReturn($shelf);
		$this->cellarMapper->method('find')->willReturn($cellar);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(NotFoundException::class);
		$this->service->reconfigureCompartment(9, [
			['columnsFront' => 1, 'columnsBack' => null],
		], 'alice');
	}

	public function testUpdateCompartmentLabelOfForeignOwnerIsNotFound(): void {
		$comp = new Compartment();
		$comp->setId(9);
		$comp->setShelfId(5);
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(1);
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('bob');
		$this->compartmentMapper->method('find')->willReturn($comp);
		$this->shelfMapper->method('find')->willReturn($shelf);
		$this->cellarMapper->method('find')->willReturn($cellar);
		$this->compartmentMapper->expects($this->never())->method('update');

		$this->expectException(NotFoundException::class);
		$this->service->updateCompartmentLabel(9, 'alice', 'Hacked');
	}
}
