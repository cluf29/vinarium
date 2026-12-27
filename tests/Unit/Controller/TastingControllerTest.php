<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Controller;

use OCA\Vinarium\Controller\TastingController;
use OCA\Vinarium\Service\CellarShareService;
use OCA\Vinarium\Service\PhotoService;
use OCA\Vinarium\Service\TastingService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class TastingControllerTest extends TestCase {
	private TastingService&MockObject $tastingService;
	private PhotoService&MockObject $photoService;
	private CellarShareService&MockObject $cellarShareService;
	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->tastingService = $this->createMock(TastingService::class);
		$this->photoService = $this->createMock(PhotoService::class);
		$this->cellarShareService = $this->createMock(CellarShareService::class);
		$this->cellarShareService->method('resolveDataOwner')->willReturnArgument(0);
		$this->request = $this->createMock(IRequest::class);
	}

	private function controller(?string $userId = 'alice'): TastingController {
		return new TastingController(
			$this->request,
			$userId,
			$this->tastingService,
			$this->photoService,
			$this->cellarShareService,
		);
	}

	public function testUploadPhotoRequiresAuthentication(): void {
		$response = $this->controller(null)->uploadPhoto(1);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testUploadPhotoWithoutAFileIsRejected(): void {
		$this->request->method('getUploadedFile')->willReturn([]);

		$response = $this->controller()->uploadPhoto(1);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testUploadPhotoRejectsOversizedFileBeforeReadingIt(): void {
		$this->request->method('getUploadedFile')->willReturn([
			'tmp_name' => '/does/not/exist',
			'error' => UPLOAD_ERR_OK,
			'size' => 10 * 1024 * 1024 + 1,
		]);
		$this->tastingService->expects($this->never())->method('get');
		$this->photoService->expects($this->never())->method('saveTastingPhoto');

		$response = $this->controller()->uploadPhoto(1);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Datei zu groß. Maximum: 10 MB.', $response->getData()['error']);
	}

	public function testUploadPhotoRejectsSomethingThatWasNotUploaded(): void {
		$this->request->method('getUploadedFile')->willReturn([
			'tmp_name' => '/etc/passwd',
			'error' => UPLOAD_ERR_OK,
			'size' => 10,
		]);

		$response = $this->controller()->uploadPhoto(1);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Ungültiger Upload', $response->getData()['error']);
	}
}
