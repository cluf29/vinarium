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
use OCA\Vinarium\Db\Purchase;
use OCA\Vinarium\Db\Shelf;
use OCA\Vinarium\Db\ShelfMapper;
use OCA\Vinarium\Db\Slot;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\BottleService;
use OCA\Vinarium\Service\PurchaseService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class BottleServiceTest extends TestCase {
	private BottleMapper&MockObject $bottleMapper;
	private SlotMapper&MockObject $slotMapper;
	private CompartmentMapper&MockObject $compartmentMapper;
	private ShelfMapper&MockObject $shelfMapper;
	private CellarMapper&MockObject $cellarMapper;
	private PurchaseService&MockObject $purchaseService;
	private IDBConnection&MockObject $db;
	private BottleService $service;

	protected function setUp(): void {
		$this->bottleMapper = $this->createMock(BottleMapper::class);
		$this->slotMapper = $this->createMock(SlotMapper::class);
		$this->compartmentMapper = $this->createMock(CompartmentMapper::class);
		$this->shelfMapper = $this->createMock(ShelfMapper::class);
		$this->cellarMapper = $this->createMock(CellarMapper::class);
		$this->purchaseService = $this->createMock(PurchaseService::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->service = new BottleService(
			$this->bottleMapper,
			$this->slotMapper,
			$this->compartmentMapper,
			$this->shelfMapper,
			$this->cellarMapper,
			$this->purchaseService,
			$this->db,
			UserClockTest::clock($this, '2026-01-15T12:00:00Z'),
		);
	}

	private function givenOwnedBottle(): Bottle {
		$bottle = new Bottle();
		$bottle->setId(1);
		$bottle->setPurchaseId(2);
		$bottle->setStatus(Bottle::STATUS_IN_STORAGE);
		$this->bottleMapper->method('find')->willReturn($bottle);
		$this->purchaseService->method('get')->with(2, 'alice')->willReturn(new Purchase());
		return $bottle;
	}

	public function testMoveToForeignSlotIsNotFound(): void {
		$this->givenOwnedBottle();
		$slot = new Slot();
		$slot->setId(10);
		$slot->setCompartmentId(20);
		$compartment = new Compartment();
		$compartment->setId(20);
		$compartment->setShelfId(30);
		$shelf = new Shelf();
		$shelf->setId(30);
		$shelf->setCellarId(40);
		$cellar = new Cellar();
		$cellar->setId(40);
		$cellar->setOwnerUserId('bob');
		$this->slotMapper->method('find')->with(10)->willReturn($slot);
		$this->compartmentMapper->method('find')->with(20)->willReturn($compartment);
		$this->shelfMapper->method('find')->with(30)->willReturn($shelf);
		$this->cellarMapper->method('find')->with(40)->willReturn($cellar);
		$this->bottleMapper->expects($this->never())->method('update');

		$this->expectException(NotFoundException::class);
		$this->service->moveBottle(1, 10, 'alice');
	}

	public function testGiftRejectsOverlongRecipient(): void {
		$this->givenOwnedBottle();
		$this->bottleMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->giftBottle(1, 'alice', str_repeat('x', 256), '2026-05-20', null);
	}

	public function testGiftRejectsOverlongOccasion(): void {
		$this->givenOwnedBottle();
		$this->bottleMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->giftBottle(1, 'alice', 'Anna', '2026-05-20', str_repeat('x', 10001));
	}

	public function testLoseRejectsOverlongReason(): void {
		$this->givenOwnedBottle();
		$this->bottleMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->loseBottle(1, 'alice', '2026-05-20', str_repeat('x', 10001));
	}

	public function testCreateBottlesRejectsUuidUsedByAnotherOwner(): void {
		$purchase = new Purchase();
		$purchase->setId(42);
		$purchase->setQuantity(1);
		$this->purchaseService->method('get')->with(42, 'alice')->willReturn($purchase);
		$this->bottleMapper->expects($this->once())->method('uuidExists')
			->with('11111111-1111-4111-8111-111111111111')->willReturn(true);
		$this->bottleMapper->expects($this->never())->method('insert');
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('UUID already in use');
		$this->service->createBottlesForPurchase(42, 'alice', ['11111111-1111-4111-8111-111111111111']);
	}

	public function testCreatePurchaseWithBottlesRollsBackPurchaseOnBottleFailure(): void {
		$purchase = new Purchase();
		$purchase->setId(42);
		$purchase->setQuantity(1);
		$this->purchaseService->expects($this->once())->method('create')
			->with('alice', 7, ['quantity' => 1, 'bottleSizeMl' => 750], '22222222-2222-4222-a222-222222222222')
			->willReturn($purchase);
		$this->purchaseService->expects($this->once())->method('get')
			->with(42, 'alice')->willReturn($purchase);
		$this->bottleMapper->method('uuidExists')->willReturn(true);
		$this->bottleMapper->expects($this->never())->method('insert');
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->never())->method('commit');
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(ValidationException::class);
		$this->service->createPurchaseWithBottles(
			'alice',
			7,
			['quantity' => 1, 'bottleSizeMl' => 750],
			'22222222-2222-4222-a222-222222222222',
			['11111111-1111-4111-8111-111111111111'],
		);
	}

	public function testCreatePurchaseWithBottlesCommitsBothParts(): void {
		$purchase = new Purchase();
		$purchase->setId(42);
		$purchase->setQuantity(1);
		$events = [];
		$this->db->method('beginTransaction')->willReturnCallback(function () use (&$events): void {
			$events[] = 'begin';
		});
		$this->db->method('commit')->willReturnCallback(function () use (&$events): void {
			$events[] = 'commit';
		});
		$this->db->method('rollBack')->willReturnCallback(function () use (&$events): void {
			$events[] = 'rollback';
		});
		$this->purchaseService->expects($this->once())->method('create')
			->with('alice', 7, ['quantity' => 1, 'bottleSizeMl' => 750])
			->willReturnCallback(function () use ($purchase, &$events): Purchase {
				$events[] = 'purchase';
				return $purchase;
			});
		$this->purchaseService->expects($this->once())->method('get')
			->with(42, 'alice')->willReturn($purchase);
		$this->bottleMapper->method('uuidExists')->willReturn(false);
		$this->bottleMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Bottle $bottle) use (&$events): Bottle {
				$bottle->setId(7);
				$events[] = 'bottle';
				return $bottle;
			});

		$result = $this->service->createPurchaseWithBottles(
			'alice',
			7,
			['quantity' => 1, 'bottleSizeMl' => 750],
		);

		$this->assertSame($purchase, $result['purchase']);
		$this->assertCount(1, $result['bottles']);
		$this->assertSame(7, $result['bottles'][0]->getId());
		// Nested savepoint: outer begin, purchase, inner begin, bottle, inner commit, outer commit.
		$this->assertSame(['begin', 'purchase', 'begin', 'bottle', 'commit', 'commit'], $events);
	}
}
