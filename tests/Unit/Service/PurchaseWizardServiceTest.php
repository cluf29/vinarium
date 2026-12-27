<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Db\Producer;
use OCA\Vinarium\Db\Wine;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Service\BottleService;
use OCA\Vinarium\Service\ProducerService;
use OCA\Vinarium\Service\PurchaseService;
use OCA\Vinarium\Service\PurchaseWizardService;
use OCA\Vinarium\Service\VintageService;
use OCA\Vinarium\Service\WineService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PurchaseWizardServiceTest extends TestCase {
	private ProducerService&MockObject $producerService;
	private WineService&MockObject $wineService;
	private VintageService&MockObject $vintageService;
	private PurchaseService&MockObject $purchaseService;
	private BottleService&MockObject $bottleService;
	private IDBConnection&MockObject $db;
	private PurchaseWizardService $service;

	protected function setUp(): void {
		$this->producerService = $this->createMock(ProducerService::class);
		$this->wineService = $this->createMock(WineService::class);
		$this->vintageService = $this->createMock(VintageService::class);
		$this->purchaseService = $this->createMock(PurchaseService::class);
		$this->bottleService = $this->createMock(BottleService::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->service = new PurchaseWizardService(
			$this->producerService,
			$this->wineService,
			$this->vintageService,
			$this->purchaseService,
			$this->bottleService,
			$this->db,
		);
	}

	public function testExistingProducerMustBelongToTheUser(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->producerService->expects($this->once())->method('get')
			->with(42, 'alice')
			->willThrowException(new NotFoundException('Producer not found'));

		$this->expectException(NotFoundException::class);
		$this->service->create('alice', [
			'producer' => ['id' => 42],
		]);
	}

	public function testExistingWineMustBelongToTheUser(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->producerService->expects($this->once())->method('get')
			->with(43, 'alice')
			->willReturn(new Producer());
		$this->wineService->expects($this->once())->method('get')
			->with(44, 'alice')
			->willThrowException(new NotFoundException('Wine not found'));

		$this->expectException(NotFoundException::class);
		$this->service->create('alice', [
			'producer' => ['id' => 43],
			'wine' => ['id' => 44],
		]);
	}

	public function testExistingVintageMustBelongToTheUser(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->producerService->expects($this->once())->method('get')
			->with(43, 'alice')
			->willReturn(new Producer());
		$this->wineService->expects($this->once())->method('get')
			->with(44, 'alice')
			->willReturn(new Wine());
		$this->vintageService->expects($this->once())->method('get')
			->with(45, 'alice')
			->willThrowException(new NotFoundException('Vintage not found'));

		$this->expectException(NotFoundException::class);
		$this->service->create('alice', [
			'producer' => ['id' => 43],
			'wine' => ['id' => 44],
			'vintage' => ['id' => 45],
		]);
	}
}
