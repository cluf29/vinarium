<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Controller;

use OCA\Vinarium\Controller\BarcodeController;
use OCA\Vinarium\Exception\UpstreamUnavailableException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\BarcodeLookupService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class BarcodeControllerTest extends TestCase {
	private BarcodeLookupService&MockObject $service;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->service = $this->createMock(BarcodeLookupService::class);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(?string $userId = 'alice'): BarcodeController {
		return new BarcodeController($this->request, $userId, $this->service);
	}

	public function testUnauthenticatedReturns401(): void {
		$this->service->expects($this->never())->method('lookup');
		$response = $this->controller(null)->lookup('7612345678901');
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testLookupReturnsNormalisedData(): void {
		$expected = [
			'found' => true,
			'name' => 'Château Rouge',
			'brands' => 'Maison A',
			'categories' => ['en:red-wines'],
			'color' => 'red',
			'imageUrl' => null,
			'code' => '7612345678901',
		];
		$this->service->expects($this->once())->method('lookup')
			->with('7612345678901')->willReturn($expected);

		$response = $this->controller()->lookup('7612345678901');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($expected, $response->getData());
	}

	public function testInvalidCodeReturns400(): void {
		$this->service->method('lookup')->willThrowException(new ValidationException('Invalid barcode'));

		$response = $this->controller()->lookup('abc');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Invalid barcode'], $response->getData());
	}

	public function testUpstreamFailureReturns502(): void {
		$this->service->method('lookup')->willThrowException(new UpstreamUnavailableException('Open Food Facts unavailable'));

		$response = $this->controller()->lookup('7612345678901');

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $response->getStatus());
		$this->assertSame(['error' => 'Open Food Facts unavailable'], $response->getData());
	}
}
