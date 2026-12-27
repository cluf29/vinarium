<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Service\ExportService;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class ExportServiceTest extends TestCase {
	private ExportService $service;
	private \ReflectionMethod $esc;

	protected function setUp(): void {
		$this->service = new ExportService(
			$this->createMock(IDBConnection::class),
			$this->createMock(IL10N::class),
		);
		$this->esc = new \ReflectionMethod(ExportService::class, 'esc');
		$this->esc->setAccessible(true);
	}

	/** @return array<string, array{?string, string}> */
	public static function cellProvider(): array {
		return [
			'null' => [null, ''],
			'empty' => ['', ''],
			'plain' => ['Riesling', 'Riesling'],
			'equals formula' => ['=SUM(A1:A2)', "'=SUM(A1:A2)"],
			'plus formula' => ['+1+1', "'+1+1"],
			'minus formula' => ['-1', "'-1"],
			'at formula' => ['@SUM(A1)', "'@SUM(A1)"],
			'tab prefix' => ["\tx", "'\tx"],
			'carriage return prefix' => ["\rx", "'\rx"],
			'formula with delimiter is quoted after prefix' => ['=A1;B1', "\"'=A1;B1\""],
			'formula with quote' => ['=A"1', "\"'=A\"\"1\""],
			'delimiter is quoted' => ['a;b', '"a;b"'],
			'quote is doubled' => ['a"b', '"a""b"'],
			'newline is quoted' => ["a\nb", "\"a\nb\""],
		];
	}

	/** @dataProvider cellProvider */
	public function testEscNeutralizesCsvFormulaInjection(?string $value, string $expected): void {
		$this->assertSame($expected, $this->esc->invoke($this->service, $value));
	}
}
