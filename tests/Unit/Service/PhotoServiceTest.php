<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Service\PhotoService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException as FilesNotFoundException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PhotoServiceTest extends TestCase {
	private IRootFolder&MockObject $rootFolder;
	private PhotoService $service;

	protected function setUp(): void {
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->service = new PhotoService($this->rootFolder);
	}

	public function testTastingPhotoRejectsGif(): void {
		$this->rootFolder->expects($this->never())->method('getUserFolder');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->saveTastingPhoto('alice', 7, 'bytes', 'image/gif');
	}

	public function testLabelPhotoRejectsGif(): void {
		$this->rootFolder->expects($this->never())->method('getUserFolder');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->saveVintagePhoto('alice', 7, 'front', 'bytes', 'image/gif');
	}

	public function testTastingPhotoRejectsOversizedContent(): void {
		$this->rootFolder->expects($this->never())->method('getUserFolder');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->saveTastingPhoto('alice', 7, str_repeat('x', 10 * 1024 * 1024 + 1), 'image/jpeg');
	}

	public function testTastingPhotoUsesRandomFileName(): void {
		$userFolder = $this->createMock(Folder::class);
		$tastingDir = $this->createMock(Folder::class);
		$file = $this->createMock(File::class);
		$this->rootFolder->method('getUserFolder')->with('alice')->willReturn($userFolder);
		$userFolder->method('get')->with('Vinarium/tastings/7')
			->willThrowException(new FilesNotFoundException());
		$userFolder->method('newFolder')->with('Vinarium/tastings/7')->willReturn($tastingDir);
		$captured = null;
		$tastingDir->method('newFile')->willReturnCallback(
			function (string $filename, string $content) use (&$captured, $file): File {
				$captured = $filename;
				return $file;
			}
		);
		$file->method('getId')->willReturn(123);

		$id = $this->service->saveTastingPhoto('alice', 7, 'bytes', 'image/jpeg');

		$this->assertSame(123, $id);
		$this->assertMatchesRegularExpression('/^\d+_[0-9a-f]{16}\.jpg$/', (string)$captured);
	}
}
