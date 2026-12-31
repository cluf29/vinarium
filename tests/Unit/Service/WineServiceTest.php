<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Db\WineMapper;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\ProducerService;
use OCA\Vinarium\Service\WineService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class WineServiceTest extends TestCase {
	private WineMapper&MockObject $wineMapper;
	private ProducerService&MockObject $producerService;
	private WineService $service;

	protected function setUp(): void {
		$this->wineMapper = $this->createMock(WineMapper::class);
		$this->producerService = $this->createMock(ProducerService::class);
		$this->service = new WineService($this->wineMapper, $this->producerService);
	}

	public function testCreateRejectsUuidAlreadyInUse(): void {
		$this->producerService->expects($this->once())->method('get')->with(3, 'alice');
		$this->wineMapper->expects($this->once())->method('uuidExists')
			->with('11111111-1111-4111-8111-111111111111')->willReturn(true);
		$this->wineMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('UUID already in use');
		$this->service->create(
			'alice',
			3,
			'Cuvée',
			'red',
			[],
			'11111111-1111-4111-8111-111111111111',
		);
	}

	public function testCreateMapsUniqueConstraintViolationToValidationError(): void {
		$this->producerService->method('get');
		$this->wineMapper->method('uuidExists')->willReturn(false);
		$dbException = $this->createMock(\OCP\DB\Exception::class);
		$dbException->method('getReason')
			->willReturn(\OCP\DB\Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION);
		$this->wineMapper->expects($this->once())->method('insert')
			->willThrowException($dbException);

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('UUID already in use');
		$this->service->create(
			'alice',
			3,
			'Cuvée',
			'red',
			[],
			'11111111-1111-4111-8111-111111111111',
		);
	}
}
