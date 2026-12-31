<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Db\BottleMapper;
use OCA\Vinarium\Db\Vintage;
use OCA\Vinarium\Db\VintageMapper;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\VintageService;
use OCA\Vinarium\Service\WineService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class VintageServiceValidationTest extends TestCase {
	private VintageMapper&MockObject $vintageMapper;
	private WineService&MockObject $wineService;
	private VintageService $service;

	protected function setUp(): void {
		$this->vintageMapper = $this->createMock(VintageMapper::class);
		$this->wineService = $this->createMock(WineService::class);
		$this->service = new VintageService(
			$this->vintageMapper,
			$this->wineService,
			$this->createMock(BottleMapper::class),
		);
	}

	private function existingVintage(): Vintage {
		$vintage = new Vintage();
		$vintage->setId(1);
		$vintage->setWineId(5);
		$vintage->setYear(2019);
		$this->vintageMapper->method('find')->willReturn($vintage);
		return $vintage;
	}

	public function testUpdateRejectsNonHttpReferenceUrl(): void {
		$this->existingVintage();
		$this->vintageMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->update(1, 'alice', ['referenceUrl' => 'javascript:alert(1)']);
	}

	public function testUpdateRejectsOverlongReferenceUrl(): void {
		$this->existingVintage();
		$this->vintageMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->update(1, 'alice', ['referenceUrl' => 'https://example.com/' . str_repeat('a', 2048)]);
	}

	public function testUpdateAcceptsHttpReferenceUrl(): void {
		$this->existingVintage();
		$this->vintageMapper->method('update')->willReturnArgument(0);

		$updated = $this->service->update(1, 'alice', ['referenceUrl' => 'https://example.com/wine']);

		$this->assertSame('https://example.com/wine', $updated->getReferenceUrl());
	}

	public function testUpdateAcceptsEmptyReferenceUrl(): void {
		$this->existingVintage();
		$this->vintageMapper->method('update')->willReturnArgument(0);

		$updated = $this->service->update(1, 'alice', ['referenceUrl' => '']);

		$this->assertSame('', $updated->getReferenceUrl());
	}

	public function testUpdateRejectsOverlongDescription(): void {
		$this->existingVintage();
		$this->vintageMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->update(1, 'alice', ['description' => str_repeat('x', 10001)]);
	}

	public function testUpdateRejectsOverlongExternalRatingSource(): void {
		$this->existingVintage();
		$this->vintageMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->update(1, 'alice', ['externalRatingSource' => str_repeat('x', 101)]);
	}

	public function testCreateRejectsUuidAlreadyInUse(): void {
		$this->wineService->expects($this->once())->method('get')->with(5, 'alice');
		$this->vintageMapper->expects($this->once())->method('uuidExists')
			->with('11111111-1111-4111-8111-111111111111')->willReturn(true);
		$this->vintageMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('UUID already in use');
		$this->service->create(
			'alice',
			5,
			2020,
			[],
			'11111111-1111-4111-8111-111111111111',
		);
	}
}
