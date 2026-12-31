<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Db\Purchase;
use OCA\Vinarium\Db\PurchaseMapper;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\PurchaseService;
use OCA\Vinarium\Service\VintageService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PurchaseServiceTest extends TestCase {
	private PurchaseMapper&MockObject $purchaseMapper;
	private VintageService&MockObject $vintageService;
	private PurchaseService $service;

	protected function setUp(): void {
		$this->purchaseMapper = $this->createMock(PurchaseMapper::class);
		$this->vintageService = $this->createMock(VintageService::class);
		$this->service = new PurchaseService(
			$this->purchaseMapper,
			$this->vintageService,
			UserClockTest::clock($this, '2026-01-15T12:00:00Z'),
		);
	}

	public function testAcceptsQuantityAtUpperBound(): void {
		$this->vintageService->expects($this->once())->method('get')->with(7, 'alice');
		$this->purchaseMapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$purchase = $this->service->create('alice', 7, ['quantity' => 500, 'bottleSizeMl' => 750]);

		$this->assertSame(500, $purchase->getQuantity());
	}

	public function testRejectsQuantityAboveUpperBound(): void {
		$this->purchaseMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('quantity must be between 1 and 500');
		$this->service->create('alice', 7, ['quantity' => 501, 'bottleSizeMl' => 750]);
	}

	public function testUpdateRejectsQuantityAboveUpperBound(): void {
		$existing = new Purchase();
		$existing->setId(1);
		$existing->setVintageId(7);
		$existing->setQuantity(1);
		$existing->setBottleSizeMl(750);
		$this->purchaseMapper->method('find')->willReturn($existing);
		$this->purchaseMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->update(1, 'alice', ['quantity' => 501]);
	}

	public function testRejectsOverlongVendor(): void {
		$this->vintageService->expects($this->once())->method('get')->with(7, 'alice');
		$this->purchaseMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->create('alice', 7, [
			'quantity' => 1,
			'bottleSizeMl' => 750,
			'vendor' => str_repeat('x', 256),
		]);
	}

	public function testRejectsOverlongNotes(): void {
		$this->vintageService->expects($this->once())->method('get')->with(7, 'alice');
		$this->purchaseMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->create('alice', 7, [
			'quantity' => 1,
			'bottleSizeMl' => 750,
			'notes' => str_repeat('x', 10001),
		]);
	}

	public function testCreateRejectsUuidAlreadyInUse(): void {
		$this->vintageService->expects($this->once())->method('get')->with(7, 'alice');
		$this->purchaseMapper->expects($this->once())->method('uuidExists')
			->with('11111111-1111-4111-8111-111111111111')->willReturn(true);
		$this->purchaseMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('UUID already in use');
		$this->service->create(
			'alice',
			7,
			['quantity' => 1, 'bottleSizeMl' => 750],
			'11111111-1111-4111-8111-111111111111',
		);
	}
}
