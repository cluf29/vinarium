<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Db\Producer;
use OCA\Vinarium\Db\ProducerMapper;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\ProducerService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ProducerServiceTest extends TestCase {
	private ProducerMapper&MockObject $producerMapper;
	private ProducerService $service;

	protected function setUp(): void {
		$this->producerMapper = $this->createMock(ProducerMapper::class);
		$this->service = new ProducerService($this->producerMapper);
	}

	public function testCreateAcceptsHttpAndHttpsWebsites(): void {
		$this->producerMapper->expects($this->exactly(2))->method('insert')->willReturnArgument(0);

		$http = $this->service->create('alice', 'P', website: 'http://example.com');
		$https = $this->service->create('alice', 'P', website: 'https://example.com');

		$this->assertSame('http://example.com', $http->getWebsite());
		$this->assertSame('https://example.com', $https->getWebsite());
	}

	public function testCreateAcceptsEmptyWebsite(): void {
		$this->producerMapper->expects($this->once())->method('insert')->willReturnArgument(0);

		$producer = $this->service->create('alice', 'P', website: '');

		$this->assertSame('', $producer->getWebsite());
	}

	public function testCreateRejectsNonHttpWebsite(): void {
		$this->producerMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->create('alice', 'P', website: 'javascript:alert(1)');
	}

	public function testCreateRejectsOverlongWebsite(): void {
		$this->producerMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->create('alice', 'P', website: 'https://example.com/' . str_repeat('a', 2048));
	}

	public function testUpdateRejectsNonHttpWebsite(): void {
		$producer = new Producer();
		$producer->setId(1);
		$producer->setOwnerUserId('alice');
		$producer->setName('P');
		$this->producerMapper->method('findOneByOwner')->willReturn($producer);
		$this->producerMapper->expects($this->never())->method('update');

		$this->expectException(ValidationException::class);
		$this->service->update(1, 'alice', ['website' => 'data:text/html,<script>']);
	}

	public function testCreateRejectsOverlongName(): void {
		$this->producerMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->create('alice', str_repeat('x', 256));
	}

	public function testCreateRejectsOverlongNotes(): void {
		$this->producerMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->service->create('alice', 'P', notes: str_repeat('x', 10001));
	}

	public function testCreateRejectsUuidAlreadyInUse(): void {
		$this->producerMapper->expects($this->once())->method('uuidExists')
			->with('11111111-1111-4111-8111-111111111111')->willReturn(true);
		$this->producerMapper->expects($this->never())->method('insert');

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('UUID already in use');
		$this->service->create('alice', 'P', uuid: '11111111-1111-4111-8111-111111111111');
	}

	public function testCreateMapsUniqueConstraintViolationToValidationError(): void {
		$this->producerMapper->method('uuidExists')->willReturn(false);
		$dbException = $this->createMock(\OCP\DB\Exception::class);
		$dbException->method('getReason')
			->willReturn(\OCP\DB\Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION);
		$this->producerMapper->expects($this->once())->method('insert')
			->willThrowException($dbException);

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('UUID already in use');
		$this->service->create('alice', 'P', uuid: '11111111-1111-4111-8111-111111111111');
	}
}
