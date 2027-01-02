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
use OCA\Vinarium\Db\Shelf;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\Slot;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\CellarService;
use OCA\Vinarium\Service\CellarShareService;
use OCA\Vinarium\Service\SyncLogService;
use OCA\Vinarium\Util\Uuid;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CellarMultiCellarTest extends TestCase {
	private CellarMapper&MockObject $cellarMapper;
	private ShelfMapper&MockObject $shelfMapper;
	private CompartmentMapper&MockObject $compartmentMapper;
	private LevelMapper&MockObject $levelMapper;
	private SlotMapper&MockObject $slotMapper;
	private BottleMapper&MockObject $bottleMapper;
	private IDBConnection&MockObject $db;
	private SyncLogService&MockObject $syncLog;
	private CellarShareService&MockObject $cellarShareService;
	private CellarService $service;

	protected function setUp(): void {
		$this->cellarMapper = $this->createMock(CellarMapper::class);
		$this->shelfMapper = $this->createMock(ShelfMapper::class);
		$this->compartmentMapper = $this->createMock(CompartmentMapper::class);
		$this->levelMapper = $this->createMock(LevelMapper::class);
		$this->slotMapper = $this->createMock(SlotMapper::class);
		$this->bottleMapper = $this->createMock(BottleMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->syncLog = $this->createMock(SyncLogService::class);
		$this->cellarShareService = $this->createMock(CellarShareService::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => $parameters === []
				? $text
				: vsprintf($text, $parameters)
		);
		$this->service = new CellarService(
			$this->cellarMapper,
			$this->shelfMapper,
			$this->compartmentMapper,
			$this->levelMapper,
			$this->slotMapper,
			$this->bottleMapper,
			$this->db,
			$l10n,
			$this->syncLog,
			$this->cellarShareService,
		);
	}

	private function cellar(int $id, string $owner = 'alice', string $name = 'Cave', string $currency = 'EUR'): Cellar {
		$cellar = new Cellar();
		$cellar->setId($id);
		$cellar->setUuid(Uuid::generate());
		$cellar->setOwnerUserId($owner);
		$cellar->setName($name);
		$cellar->setCurrency($currency);
		return $cellar;
	}

	/**
	 * Wires the mappers for a full default-shelf creation and collects side effects.
	 *
	 * @param list<array{string, string, int, string}> $logCalls
	 * @param array{shelf: Shelf|null, compartments: int, levels: int, slots: int} $stats
	 */
	private function wireDefaultShelfCreation(array &$logCalls, array &$stats): void {
		$stats = ['shelf' => null, 'compartments' => 0, 'levels' => 0, 'slots' => 0];
		$nextId = 100;
		$this->cellarMapper->method('insert')->willReturnCallback(static function (Cellar $c): Cellar {
			$c->setId(7);
			return $c;
		});
		$this->shelfMapper->method('insert')->willReturnCallback(
			static function (Shelf $s) use (&$stats): Shelf {
				$s->setId(11);
				$stats['shelf'] = $s;
				return $s;
			}
		);
		$this->compartmentMapper->method('insert')->willReturnCallback(
			static function (Compartment $c) use (&$stats, &$nextId): Compartment {
				$c->setId($nextId++);
				$stats['compartments']++;
				return $c;
			}
		);
		$this->levelMapper->method('insert')->willReturnCallback(
			static function (Level $l) use (&$stats, &$nextId): Level {
				$l->setId($nextId++);
				$stats['levels']++;
				return $l;
			}
		);
		$this->slotMapper->method('insert')->willReturnCallback(
			static function (Slot $s) use (&$stats, &$nextId): Slot {
				$s->setId($nextId++);
				$stats['slots']++;
				return $s;
			}
		);
		$this->syncLog->method('record')->willReturnCallback(
			static function (string $owner, string $entity, int $id, string $action) use (&$logCalls): void {
				$logCalls[] = [$owner, $entity, $id, $action];
			}
		);
	}

	public function testCreateCellarNormalizesNameAndCurrencyAndCreatesDefaultShelf(): void {
		$logCalls = [];
		$stats = [];
		$this->wireDefaultShelfCreation($logCalls, $stats);

		$cellar = $this->service->createCellar('alice', '  Cave Espagne  ', ' chf ');

		$this->assertSame(7, $cellar->getId());
		$this->assertSame('alice', $cellar->getOwnerUserId());
		$this->assertSame('Cave Espagne', $cellar->getName());
		$this->assertSame('CHF', $cellar->getCurrency());
		$this->assertTrue(Uuid::isValidV4($cellar->getUuid()));
		$this->assertNotNull($cellar->getCreatedAt());
		// One default shelf, 4 compartments, 3 levels each, 6 front + 7 back slots.
		$this->assertSame(11, $stats['shelf']?->getId());
		$this->assertSame(7, $stats['shelf']?->getCellarId());
		$this->assertSame('Regal 1', $stats['shelf']?->getName());
		$this->assertSame(4, $stats['compartments']);
		$this->assertSame(12, $stats['levels']);
		$this->assertSame(156, $stats['slots']);
		$this->assertSame(['alice', 'cellar', 7, 'create'], $logCalls[0]);
		$this->assertSame(['alice', 'shelf', 11, 'create'], $logCalls[1]);
		$this->assertSame(1, count(array_filter(
			$logCalls,
			static fn (array $c): bool => $c[1] === 'cellar' && $c[3] === 'create',
		)));
	}

	public function testCreateCellarDefaultsCurrencyToEur(): void {
		$logCalls = [];
		$stats = [];
		$this->wireDefaultShelfCreation($logCalls, $stats);

		$cellar = $this->service->createCellar('alice', 'Cave');

		$this->assertSame('EUR', $cellar->getCurrency());
		$this->assertSame('EUR', $cellar->jsonSerialize()['currency']);
	}

	/** @return array<string, array{string}> */
	public static function invalidCurrencyProvider(): array {
		return [
			'empty' => [''],
			'whitespace' => ['   '],
			'two letters' => ['EU'],
			'four letters' => ['EURO'],
			'digit' => ['E1R'],
			'symbol' => ['€€€'],
			'inner space' => ['E UR'],
		];
	}

	/**
	 * @dataProvider invalidCurrencyProvider
	 */
	public function testCreateCellarRejectsInvalidCurrency(string $currency): void {
		$this->cellarMapper->expects($this->never())->method('insert');
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(ValidationException::class);
		$this->service->createCellar('alice', 'Cave', $currency);
	}

	public function testCreateCellarRejectsEmptyName(): void {
		$this->cellarMapper->expects($this->never())->method('insert');
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(ValidationException::class);
		$this->service->createCellar('alice', '   ', 'EUR');
	}

	public function testCreateCellarRejectsNameLongerThan255Characters(): void {
		$this->cellarMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->createCellar('alice', str_repeat('a', 256), 'EUR');
	}

	public function testCreateDefaultCellarStillUsesEurCurrency(): void {
		$logCalls = [];
		$stats = [];
		$this->wireDefaultShelfCreation($logCalls, $stats);
		$this->cellarMapper->method('findByOwner')->with('alice')->willReturn([]);

		$cellar = $this->service->createDefaultCellar('alice');

		$this->assertSame('EUR', $cellar->getCurrency());
		$this->assertSame('Mein Weinkeller', $cellar->getName());
	}

	public function testListCellarsReturnsAllOwnerCellarsOldestFirst(): void {
		$first = $this->cellar(1, 'alice', 'Suisse', 'CHF');
		$second = $this->cellar(2, 'alice', 'Espagne', 'EUR');
		$this->cellarMapper->expects($this->once())->method('findByOwner')
			->with('alice')->willReturn([$first, $second]);

		$this->assertSame([$first, $second], $this->service->listCellars('alice'));
	}

	public function testCellarJsonSerializeExposesCurrency(): void {
		$cellar = $this->cellar(1, 'alice', 'Suisse', 'CHF');

		$json = $cellar->jsonSerialize();

		$this->assertSame('CHF', $json['currency']);
		$this->assertSame('Suisse', $json['name']);
	}

	public function testUpdateCellarChangesNameAndCurrencyAndLogsOnce(): void {
		$cellar = $this->cellar(3, 'alice', 'Alt', 'EUR');
		$this->cellarMapper->method('findOneByOwner')->with(3, 'alice')->willReturn($cellar);
		$this->cellarMapper->expects($this->once())->method('update')->willReturnArgument(0);
		$this->syncLog->expects($this->once())->method('record')
			->with('alice', 'cellar', 3, 'update');

		$updated = $this->service->updateCellar(3, 'alice', '  Neu  ', 'usd');

		$this->assertSame('Neu', $updated->getName());
		$this->assertSame('USD', $updated->getCurrency());
	}

	public function testUpdateCellarRejectsInvalidCurrencyWithoutWriting(): void {
		$cellar = $this->cellar(3, 'alice', 'Alt', 'EUR');
		$this->cellarMapper->method('findOneByOwner')->with(3, 'alice')->willReturn($cellar);
		$this->cellarMapper->expects($this->never())->method('update');
		$this->syncLog->expects($this->never())->method('record');

		$this->expectException(ValidationException::class);
		$this->service->updateCellar(3, 'alice', 'Neu', 'EURO');
	}

	public function testUpdateCellarRejectsEmptyNameWithoutWriting(): void {
		$cellar = $this->cellar(3, 'alice', 'Alt', 'EUR');
		$this->cellarMapper->method('findOneByOwner')->with(3, 'alice')->willReturn($cellar);
		$this->cellarMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->updateCellar(3, 'alice', '   ', 'CHF');
	}

	public function testUpdateCellarRejectsForeignOrMissingCellar(): void {
		$this->cellarMapper->method('findOneByOwner')
			->willThrowException(new DoesNotExistException('nope'));
		$this->cellarMapper->expects($this->never())->method('update');

		$this->expectException(NotFoundException::class);
		$this->service->updateCellar(3, 'alice', 'Neu', null);
	}

	public function testUpdateActiveCellarAcceptsCurrencyOnly(): void {
		$cellar = $this->cellar(1, 'alice', 'Ma cave', 'EUR');
		$this->cellarMapper->method('findByOwner')->with('alice')->willReturn([$cellar]);
		$this->cellarMapper->expects($this->once())->method('update')->willReturnArgument(0);
		$this->syncLog->expects($this->once())->method('record')
			->with('alice', 'cellar', 1, 'update');

		$updated = $this->service->updateActiveCellar('alice', null, 'chf');

		$this->assertSame('Ma cave', $updated->getName());
		$this->assertSame('CHF', $updated->getCurrency());
	}

	public function testGetCellarReturnsCellarWithShelvesAndCurrency(): void {
		$cellar = $this->cellar(2, 'alice', 'Espagne', 'EUR');
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(2);
		$shelf->setName('Regal 1');
		$shelf->setSortOrder(0);
		$comp = new Compartment();
		$comp->setId(9);
		$comp->setShelfId(5);
		$comp->setLabel('Fach 1');
		$comp->setSortOrder(0);
		$level = new Level();
		$level->setId(12);
		$level->setCompartmentId(9);
		$level->setLevelNumber(0);
		$level->setColumnsFront(6);
		$level->setColumnsBack(7);
		$level->setSortOrder(0);

		$this->cellarMapper->expects($this->once())->method('findOneByOwner')
			->with(2, 'alice')->willReturn($cellar);
		$this->shelfMapper->method('findByCellar')->with(2)->willReturn([$shelf]);
		$this->compartmentMapper->method('findByShelf')->with(5)->willReturn([$comp]);
		$this->levelMapper->method('findByCompartment')->with(9)->willReturn([$level]);

		$data = $this->service->getCellar(2, 'alice');

		$this->assertSame($cellar, $data['cellar']);
		$this->assertSame('EUR', $data['cellar']->getCurrency());
		$this->assertCount(1, $data['shelves']);
		$this->assertSame($shelf, $data['shelves'][0]['shelf']);
		$this->assertSame($comp, $data['shelves'][0]['compartments'][0]['compartment']);
		$this->assertSame([$level], $data['shelves'][0]['compartments'][0]['levels']);
	}

	public function testGetCellarOfForeignOrMissingOwnerIsNotFound(): void {
		$this->cellarMapper->method('findOneByOwner')
			->willThrowException(new DoesNotExistException('foreign'));

		$this->expectException(NotFoundException::class);
		$this->service->getCellar(2, 'alice');
	}

	public function testDeleteCellarMovesBottlesToParkzoneAndDeletesStructureWithSyncLog(): void {
		$cellar = $this->cellar(3, 'alice');
		$other = $this->cellar(4, 'alice');
		$shelf = new Shelf();
		$shelf->setId(5);
		$shelf->setCellarId(3);
		$shelf->setName('Regal 1');
		$shelf->setSortOrder(0);
		$comp = new Compartment();
		$comp->setId(9);
		$comp->setShelfId(5);
		$comp->setLabel('Fach 1');
		$comp->setSortOrder(0);
		$slotA = new Slot();
		$slotA->setId(21);
		$slotA->setCompartmentId(9);
		$slotB = new Slot();
		$slotB->setId(22);
		$slotB->setCompartmentId(9);
		$level = new Level();
		$level->setId(31);
		$level->setCompartmentId(9);
		$bottle = new Bottle();
		$bottle->setId(41);
		$bottle->setStatus('in_storage');

		$this->cellarMapper->method('findByOwnerForUpdate')->with('alice')->willReturn([$cellar, $other]);
		$this->shelfMapper->method('findByCellar')->with(3)->willReturn([$shelf]);
		$this->compartmentMapper->method('findByShelf')->with(5)->willReturn([$comp]);
		$this->slotMapper->method('findByCompartment')->with(9)->willReturn([$slotA, $slotB]);
		$this->levelMapper->method('findByCompartment')->with(9)->willReturn([$level]);
		$this->bottleMapper->method('findBySlotIds')->with([21, 22])->willReturn([$bottle]);
		$this->bottleMapper->expects($this->once())->method('clearSlotForSlotIds')
			->with([21, 22])->willReturn(1);
		$this->slotMapper->method('deleteByCompartment')->with(9);
		$this->levelMapper->method('deleteByCompartment')->with(9);
		$this->compartmentMapper->expects($this->once())->method('delete')->with($comp);
		$this->shelfMapper->expects($this->once())->method('delete')->with($shelf);
		$this->cellarShareService->expects($this->once())->method('reassignShares')->with(3, 4);
		$this->cellarMapper->expects($this->once())->method('delete')->with($cellar);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');

		$calls = [];
		$this->syncLog->method('record')->willReturnCallback(
			static function (string $owner, string $entity, int $id, string $action) use (&$calls): void {
				$calls[] = [$owner, $entity, $id, $action];
			}
		);

		$moved = $this->service->deleteCellar(3, 'alice');

		$this->assertSame(1, $moved);
		$this->assertSame([
			['alice', 'bottle', 41, 'update'],
			['alice', 'slot', 21, 'delete'],
			['alice', 'slot', 22, 'delete'],
			['alice', 'level', 31, 'delete'],
			['alice', 'compartment', 9, 'delete'],
			['alice', 'shelf', 5, 'delete'],
			['alice', 'cellar', 3, 'delete'],
		], $calls);
	}

	public function testDeleteCellarRefusesLastCellar(): void {
		$cellar = $this->cellar(3, 'alice');
		$this->cellarMapper->method('findByOwnerForUpdate')->with('alice')->willReturn([$cellar]);
		$this->cellarMapper->expects($this->never())->method('delete');
		$this->shelfMapper->expects($this->never())->method('findByCellar');
		$this->cellarShareService->expects($this->never())->method('reassignShares');
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');
		$this->syncLog->expects($this->never())->method('record');

		$this->expectException(ValidationException::class);
		$this->service->deleteCellar(3, 'alice');
	}

	public function testDeleteCellarOfForeignOrMissingOwnerIsNotFound(): void {
		$other = $this->cellar(4, 'bob');
		$this->cellarMapper->method('findByOwnerForUpdate')->with('alice')->willReturn([$other]);
		$this->cellarMapper->expects($this->never())->method('delete');
		$this->cellarShareService->expects($this->never())->method('reassignShares');
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(NotFoundException::class);
		$this->service->deleteCellar(3, 'alice');
	}

	public function testDeleteCellarRollsBackWhenShareReassignFails(): void {
		$cellar = $this->cellar(3, 'alice');
		$other = $this->cellar(4, 'alice');
		$this->cellarMapper->method('findByOwnerForUpdate')->with('alice')->willReturn([$cellar, $other]);
		$this->shelfMapper->method('findByCellar')->with(3)->willReturn([]);
		$this->cellarShareService->expects($this->once())->method('reassignShares')
			->with(3, 4)
			->willThrowException(new \RuntimeException('share move failed'));
		$this->cellarMapper->expects($this->never())->method('delete');
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		$this->expectException(\RuntimeException::class);
		$this->service->deleteCellar(3, 'alice');
	}

	public function testCreateShelfInCellarTargetsGivenCellar(): void {
		$cellar = $this->cellar(2, 'alice', 'Espagne', 'EUR');
		$logCalls = [];
		$this->cellarMapper->method('findOneByOwner')->with(2, 'alice')->willReturn($cellar);
		$this->shelfMapper->method('findByCellar')->with(2)->willReturn([]);
		$inserted = null;
		$this->shelfMapper->expects($this->once())->method('insert')->willReturnCallback(
			static function (Shelf $s) use (&$inserted): Shelf {
				$s->setId(20);
				$inserted = $s;
				return $s;
			}
		);
		$nextId = 30;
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
		$this->syncLog->method('record')->willReturnCallback(
			static function (string $owner, string $entity, int $id, string $action) use (&$logCalls): void {
				$logCalls[] = [$owner, $entity, $id, $action];
			}
		);

		$shelf = $this->service->createShelfInCellar(
			2,
			'alice',
			'Regal Salon',
			1,
			[['columnsFront' => 1, 'columnsBack' => null]],
		);

		$this->assertSame(20, $shelf->getId());
		$this->assertSame(2, $inserted?->getCellarId());
		$this->assertSame('Regal Salon', $shelf->getName());
		$this->assertSame(['alice', 'shelf', 20, 'create'], $logCalls[0]);
	}

	public function testCreateCellarStoresTrimmedLocationAndExposesItInJson(): void {
		$logCalls = [];
		$stats = [];
		$this->wireDefaultShelfCreation($logCalls, $stats);

		$cellar = $this->service->createCellar('alice', 'Venthône', 'CHF', '  Venthône  ');

		$this->assertSame('Venthône', $cellar->getLocation());
		$json = $cellar->jsonSerialize();
		$this->assertSame('Venthône', $json['location']);
		$this->assertSame('CHF', $json['currency']);
	}

	public function testCreateCellarDefaultsLocationToNull(): void {
		$logCalls = [];
		$stats = [];
		$this->wireDefaultShelfCreation($logCalls, $stats);

		$cellar = $this->service->createCellar('alice', 'Cave', 'EUR', '   ');

		$this->assertNull($cellar->getLocation());
		$this->assertNull($cellar->jsonSerialize()['location']);
	}

	public function testCreateCellarRejectsLocationLongerThan255Characters(): void {
		$this->cellarMapper->expects($this->never())->method('insert');
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(ValidationException::class);
		$this->service->createCellar('alice', 'Cave', 'EUR', str_repeat('a', 256));
	}

	public function testUpdateCellarSetsAndClearsLocation(): void {
		$cellar = $this->cellar(3, 'alice', 'Cave', 'EUR');
		$cellar->setLocation('Alt');
		$this->cellarMapper->method('findOneByOwner')->with(3, 'alice')->willReturn($cellar);
		$this->cellarMapper->expects($this->exactly(3))->method('update')->willReturnArgument(0);

		$updated = $this->service->updateCellar(3, 'alice', null, null, '  Venthône  ', true);
		$this->assertSame('Venthône', $updated->getLocation());

		$cleared = $this->service->updateCellar(3, 'alice', null, null, '', true);
		$this->assertNull($cleared->getLocation());

		$clearedWithNull = $this->service->updateCellar(3, 'alice', null, null, null, true);
		$this->assertNull($clearedWithNull->getLocation());
	}

	public function testUpdateCellarWithoutLocationFlagLeavesLocationUntouched(): void {
		$cellar = $this->cellar(3, 'alice', 'Cave', 'EUR');
		$cellar->setLocation('Venthône');
		$this->cellarMapper->method('findOneByOwner')->with(3, 'alice')->willReturn($cellar);
		$this->cellarMapper->expects($this->once())->method('update')->willReturnArgument(0);

		$updated = $this->service->updateCellar(3, 'alice', 'Neu', 'CHF');

		$this->assertSame('Neu', $updated->getName());
		$this->assertSame('Venthône', $updated->getLocation());
	}

	public function testUpdateCellarRejectsLocationLongerThan255Characters(): void {
		$cellar = $this->cellar(3, 'alice', 'Cave', 'EUR');
		$this->cellarMapper->method('findOneByOwner')->with(3, 'alice')->willReturn($cellar);
		$this->cellarMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->updateCellar(3, 'alice', null, null, str_repeat('a', 256), true);
	}

	public function testCreateShelfInForeignCellarIsNotFound(): void {
		$this->cellarMapper->method('findOneByOwner')
			->willThrowException(new DoesNotExistException('foreign'));
		$this->shelfMapper->expects($this->never())->method('insert');
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(NotFoundException::class);
		$this->service->createShelfInCellar(
			2,
			'alice',
			'Regal',
			1,
			[['columnsFront' => 1, 'columnsBack' => null]],
		);
	}
}
