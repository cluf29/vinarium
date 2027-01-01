<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Controller;

use OCA\Vinarium\Controller\CellarController;
use OCA\Vinarium\Db\Cellar;
use OCA\Vinarium\Db\SlotMapper;
use OCA\Vinarium\Exception\NotFoundException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\CellarService;
use OCA\Vinarium\Service\CellarShareService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CellarControllerTest extends TestCase {
	private CellarService&MockObject $cellarService;
	private CellarShareService&MockObject $cellarShareService;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->cellarService = $this->createMock(CellarService::class);
		$this->cellarShareService = $this->createMock(CellarShareService::class);
		$this->cellarShareService->method('resolveDataOwner')->willReturnArgument(0);
		$this->request = $this->createMock(IRequest::class);
	}

	/** @param array<string, mixed> $params */
	private function requestParams(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null) => $params[$key] ?? $default
		);
	}

	private function controller(?string $userId = 'alice'): CellarController {
		return new CellarController(
			$this->request,
			$userId,
			$this->cellarService,
			$this->createMock(SlotMapper::class),
			$this->cellarShareService,
		);
	}

	public function testUpdateRequiresAuthentication(): void {
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(null)->update()->getStatus());
	}

	public function testUpdateRenamesCellar(): void {
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setOwnerUserId('alice');
		$cellar->setName('Cave du salon');
		$this->requestParams(['name' => '  Cave du salon  ']);
		$this->cellarService->expects($this->once())->method('updateCellarName')
			->with('alice', 'Cave du salon')
			->willReturn($cellar);

		$response = $this->controller()->update();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($cellar, $response->getData());
	}

	public function testUpdateUsesResolvedDataOwnerForSharedCellar(): void {
		$cellar = new Cellar();
		$cellar->setId(1);
		$cellar->setName('Cave partagée');
		$this->cellarShareService = $this->createMock(CellarShareService::class);
		$this->cellarShareService->method('resolveDataOwner')->with('marina')->willReturn('alice');
		$this->requestParams(['name' => 'Cave partagée']);
		$this->cellarService->expects($this->once())->method('updateCellarName')
			->with('alice', 'Cave partagée')
			->willReturn($cellar);

		$response = $this->controller('marina')->update();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testUpdateEmptyNameReturns400(): void {
		$this->requestParams(['name' => '   ']);
		$this->cellarService->expects($this->never())->method('updateCellarName');

		$response = $this->controller()->update();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Name is required', $response->getData()['error']);
	}

	public function testUpdateTooLongNameReturns400(): void {
		$this->requestParams(['name' => str_repeat('a', 256)]);
		$this->cellarService->expects($this->never())->method('updateCellarName');

		$response = $this->controller()->update();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Name too long (max 255 characters)', $response->getData()['error']);
	}

	public function testUpdateWithoutCellarReturns404(): void {
		$this->requestParams(['name' => 'Cave']);
		$this->cellarService->method('updateCellarName')
			->willThrowException(new NotFoundException('No cellar for user'));

		$response = $this->controller()->update();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('No cellar for user', $response->getData()['error']);
	}

	public function testUpdateValidationErrorReturns400(): void {
		$this->requestParams(['name' => 'Cave']);
		$this->cellarService->method('updateCellarName')
			->willThrowException(new ValidationException('name must be at most 255 characters'));

		$response = $this->controller()->update();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('name must be at most 255 characters', $response->getData()['error']);
	}
}
