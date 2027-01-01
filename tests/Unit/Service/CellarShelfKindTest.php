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
use OCA\Vinarium\Db\Level;
use OCA\Vinarium\Db\LevelMapper;
use OCA\Vinarium\Db\Shelf;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\Slot;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\CellarService;
use OCA\Vinarium\Service\SyncLogService;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CellarShelfKindTest extends TestCase {
	private CellarMapper&MockObject $cellarMapper;
	private ShelfMapper&MockObject $shelfMapper;
	private CompartmentMapper&MockObject $compartmentMapper;
	private LevelMapper&MockObject $levelMapper;
	private SlotMapper&MockObject $slotMapper;
	private IDBConnection&MockObject $db;
	private SyncLogService&MockObject $syncLog;
	private CellarService $service;

	protected function setUp(): void {
		$this->cellarMapper = $this->createMock(CellarMapper::class);
		$this->shelfMapper = $this->createMock(ShelfMapper::class);
		$this->compartmentMapper = $this->createMock(CompartmentMapper::class);
		$this->levelMapper = $this->createMock(LevelMapper::class);
		$this->slotMapper = $this->createMock(SlotMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->syncLog = $this->createMock(SyncLogService::class);
		$this->service = new CellarService(
			$this->cellarMapper,
			$this->shelfMapper,
			$this->compartmentMapper,
			$this->levelMapper,
			$this->slotMapper,
			$this->createMock(BottleMapper::class),
			$this->db,
			$this->createMock(IL10N::class),
			$this->syncLog,
		);
	}

	private function cellar(int $id = 1, string $owner = 'alice'): Cellar {
		$cellar = new Cellar();
		$cellar->setId($id);
		$cellar->setOwnerUserId($owner);
		$cellar->setName('Cave');
		return $cellar;
	}

	/** Wires mappers for a shelf creation with one compartment and captures the inserted shelf. */
	private function wireShelfCreation(): Shelf {
		$inserted = new Shelf();
		$this->shelfMapper->method('findByCellar')->willReturn([]);
		$this->shelfMapper->method('insert')->willReturnCallback(
			static function (Shelf $s) use ($inserted): Shelf {
				$s->setId(11);
				$inserted->setId(11);
				$inserted->setUuid($s->getUuid());
				$inserted->setCellarId($s->getCellarId());
				$inserted->setName($s->getName());
				$inserted->setSortOrder($s->getSortOrder());
				$inserted->setKind($s->getKind());
				return $s;
			}
		);
		$nextId = 20;
		$this->compartmentMapper->method('insert')->willReturnCallback(
			static function (Compartment $c) use (&$nextId): Compartment {
				$c->setId($nextId++);
				return $c;
			}
		);
		$this->levelMapper->method('insert')->willReturnCallback(
			static function (Level $l) use (&$nextId): Level {
				$l->setId($nextId++);
				return $l;
			}
		);
		$this->slotMapper->method('insert')->willReturnCallback(
			static function (Slot $s) use (&$nextId): Slot {
				$s->setId($nextId++);
				return $s;
			}
		);
		return $inserted;
	}

	public function testNewShelfDefaultsToShelfKindInJson(): void {
		$shelf = new Shelf();

		$this->assertSame('shelf', $shelf->getKind());
		$this->assertSame('shelf', $shelf->jsonSerialize()['kind']);
	}

	public function testCreateShelfDefaultsKindToShelf(): void {
		$this->cellarMapper->method('findByOwner')->with('alice')->willReturn([$this->cellar()]);
		$inserted = $this->wireShelfCreation();

		$this->service->createShelf('alice', 'Regal 2', 1, [['columnsFront' => 2, 'columnsBack' => null]]);

		$this->assertSame('shelf', $inserted->getKind());
		$this->assertSame('shelf', $inserted->jsonSerialize()['kind']);
	}

	public function testCreateShelfStoresKindFridge(): void {
		$this->cellarMapper->method('findOneByOwner')->with(1, 'alice')->willReturn($this->cellar());
		$inserted = $this->wireShelfCreation();

		$this->service->createShelfInCellar(
			1,
			'alice',
			'Frigo 1',
			1,
			[['columnsFront' => 6, 'columnsBack' => null]],
			'fridge',
		);

		$this->assertSame('fridge', $inserted->getKind());
		$this->assertSame('fridge', $inserted->jsonSerialize()['kind']);
	}

	/** @return array<string, array{string, string}> */
	public static function validKindProvider(): array {
		return [
			'fridge' => ['fridge', 'fridge'],
			'shelf' => ['shelf', 'shelf'],
			'other' => ['other', 'other'],
			'padded and upper case' => [' Fridge ', 'fridge'],
		];
	}

	/**
	 * @dataProvider validKindProvider
	 */
	public function testCreateShelfAcceptsValidKinds(string $kind, string $expected): void {
		$this->cellarMapper->method('findOneByOwner')->with(1, 'alice')->willReturn($this->cellar());
		$inserted = $this->wireShelfCreation();

		$this->service->createShelfInCellar(
			1,
			'alice',
			'Unite',
			1,
			[['columnsFront' => 1, 'columnsBack' => null]],
			$kind,
		);

		$this->assertSame($expected, $inserted->getKind());
	}

	/** @return array<string, array{string}> */
	public static function invalidKindProvider(): array {
		return [
			'unknown' => ['garage'],
			'empty' => [''],
			'whitespace' => ['   '],
			'too literal' => ['fridge2'],
		];
	}

	/**
	 * @dataProvider invalidKindProvider
	 */
	public function testCreateShelfRejectsInvalidKind(string $kind): void {
		$this->cellarMapper->expects($this->never())->method('findOneByOwner');
		$this->shelfMapper->expects($this->never())->method('insert');
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(ValidationException::class);
		$this->service->createShelfInCellar(
			1,
			'alice',
			'Unite',
			1,
			[['columnsFront' => 1, 'columnsBack' => null]],
			$kind,
		);
	}

	public function testUpdateShelfChangesKindOnly(): void {
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(1);
		$shelf->setName('Frigo 1');
		$shelf->setKind('fridge');
		$this->shelfMapper->method('find')->with(5)->willReturn($shelf);
		$this->cellarMapper->method('find')->with(1)->willReturn($this->cellar());
		$this->shelfMapper->expects($this->once())->method('update')->willReturnArgument(0);
		$this->syncLog->expects($this->once())->method('record')
			->with('alice', 'shelf', 5, 'update');

		$updated = $this->service->updateShelf(5, 'alice', null, 'other');

		$this->assertSame('Frigo 1', $updated->getName());
		$this->assertSame('other', $updated->getKind());
		$this->assertSame('other', $updated->jsonSerialize()['kind']);
	}

	public function testUpdateShelfChangesNameAndKind(): void {
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(1);
		$shelf->setName('Ancien');
		$shelf->setKind('fridge');
		$this->shelfMapper->method('find')->with(5)->willReturn($shelf);
		$this->cellarMapper->method('find')->with(1)->willReturn($this->cellar());
		$this->shelfMapper->expects($this->once())->method('update')->willReturnArgument(0);

		$updated = $this->service->updateShelf(5, 'alice', 'Etagere', 'shelf');

		$this->assertSame('Etagere', $updated->getName());
		$this->assertSame('shelf', $updated->getKind());
	}

	public function testUpdateShelfRejectsInvalidKindWithoutWriting(): void {
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(1);
		$shelf->setKind('shelf');
		$this->shelfMapper->method('find')->with(5)->willReturn($shelf);
		$this->cellarMapper->method('find')->with(1)->willReturn($this->cellar());
		$this->shelfMapper->expects($this->never())->method('update');
		$this->syncLog->expects($this->never())->method('record');

		$this->expectException(ValidationException::class);
		$this->service->updateShelf(5, 'alice', null, 'garage');
	}

	public function testUpdateShelfRequiresNameOrKind(): void {
		$this->shelfMapper->expects($this->never())->method('find');

		$this->expectException(ValidationException::class);
		$this->service->updateShelf(5, 'alice');
	}
}
