<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Controller;

use OCA\Vinarium\Controller\CellarShareController;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\CellarShareService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CellarShareControllerTest extends TestCase {
	private CellarShareService&MockObject $service;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->service = $this->createMock(CellarShareService::class);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(?string $userId = 'alice'): CellarShareController {
		return new CellarShareController($this->request, $userId, $this->service);
	}

	public function testListSharesRequiresAuthentication(): void {
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(null)->listShares()->getStatus());
	}

	public function testAddShareRequiresAuthentication(): void {
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(null)->addShare()->getStatus());
	}

	public function testRemoveShareRequiresAuthentication(): void {
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(null)->removeShare('bob')->getStatus());
	}

	public function testListSharesReturnsList(): void {
		$this->service->expects($this->once())->method('listShares')->with('alice')
			->willReturn([['userId' => 'marina', 'displayName' => 'Marina']]);

		$response = $this->controller()->listShares();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([['userId' => 'marina', 'displayName' => 'Marina']], $response->getData());
	}

	public function testListSharesWithoutOwnCellarReturns404(): void {
		$this->service->method('listShares')->willThrowException(new NotFoundException('No cellar'));

		$response = $this->controller()->listShares();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testAddShareReturns201(): void {
		$this->request->method('getParam')->with('userId')->willReturn('marina');
		$this->service->expects($this->once())->method('addShare')->with('alice', 'marina')
			->willReturn(['userId' => 'marina', 'displayName' => 'Marina']);

		$response = $this->controller()->addShare();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(['userId' => 'marina', 'displayName' => 'Marina'], $response->getData());
	}

	public function testAddShareValidationErrorReturns400(): void {
		$this->request->method('getParam')->with('userId')->willReturn('alice');
		$this->service->method('addShare')->willThrowException(new ValidationException('self'));

		$response = $this->controller()->addShare();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('self', $response->getData()['error']);
	}

	public function testAddShareNonStringParamIsRejected(): void {
		$this->request->method('getParam')->with('userId')->willReturn(['not', 'a', 'string']);
		$this->service->method('addShare')->willThrowException(new ValidationException('User id is required'));

		$response = $this->controller()->addShare();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testAddShareWithoutOwnCellarReturns404(): void {
		$this->request->method('getParam')->with('userId')->willReturn('marina');
		$this->service->method('addShare')->willThrowException(new NotFoundException('No cellar'));

		$response = $this->controller()->addShare();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testRemoveShareReturns204(): void {
		$this->service->expects($this->once())->method('removeShare')->with('alice', 'marina');

		$response = $this->controller()->removeShare('marina');

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
	}

	public function testRemoveShareNotFoundReturns404(): void {
		$this->service->method('removeShare')->willThrowException(new NotFoundException('Share not found'));

		$response = $this->controller()->removeShare('marina');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testUsesRealSessionUserNotResolvedDataOwner(): void {
		$this->service->expects($this->never())->method('resolveDataOwner');
		$this->service->expects($this->once())->method('listShares')->with('marina')->willReturn([]);

		$this->controller('marina')->listShares();
	}
}
