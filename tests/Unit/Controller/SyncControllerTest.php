<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Controller;

use OCA\Vinarium\Controller\SyncController;
use OCA\Vinarium\Service\CellarShareService;
use OCA\Vinarium\Service\SyncService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SyncControllerTest extends TestCase {
	private SyncService&MockObject $syncService;
	private CellarShareService&MockObject $cellarShareService;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->syncService = $this->createMock(SyncService::class);
		$this->cellarShareService = $this->createMock(CellarShareService::class);
		$this->cellarShareService->method('resolveDataOwner')->willReturnArgument(0);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(?string $userId = 'alice'): SyncController {
		return new SyncController($this->request, $userId, $this->syncService, $this->cellarShareService);
	}

	public function testUnauthenticatedReturns401(): void {
		$this->syncService->expects($this->never())->method('changes');
		$response = $this->controller(null)->changes();
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testUsesResolvedOwnerAndDefaults(): void {
		$shares = $this->createMock(CellarShareService::class);
		$shares->method('resolveDataOwner')->with('marina')->willReturn('lucas');
		$expected = ['cursor' => 0, 'hasMore' => false, 'changes' => []];
		$this->syncService->expects($this->once())->method('changes')
			->with('lucas', 0, 500)->willReturn($expected);

		$controller = new SyncController($this->request, 'marina', $this->syncService, $shares);
		$response = $controller->changes();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($expected, $response->getData());
	}

	public function testPassesSinceAndLimit(): void {
		$this->syncService->expects($this->once())->method('changes')
			->with('alice', 120, 5)
			->willReturn(['cursor' => 124, 'hasMore' => true, 'changes' => []]);

		$response = $this->controller()->changes(120, '5');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(124, $response->getData()['cursor']);
	}

	public function testClampsLimitBetween1And1000(): void {
		$this->syncService->expects($this->exactly(2))->method('changes')
			->willReturnCallback(function (string $owner, int $since, int $limit): array {
				$this->assertSame('alice', $owner);
				$this->assertSame(0, $since);
				$this->assertContains($limit, [1, 1000]);
				return ['cursor' => 0, 'hasMore' => false, 'changes' => []];
			});

		$this->controller()->changes(0, 5000);
		$this->controller()->changes(0, 0);
	}

	public function testNegativeSinceIsClampedToZero(): void {
		$this->syncService->expects($this->once())->method('changes')
			->with('alice', 0, 10)
			->willReturn(['cursor' => 0, 'hasMore' => false, 'changes' => []]);

		$this->controller()->changes(-5, 10);
	}
}
