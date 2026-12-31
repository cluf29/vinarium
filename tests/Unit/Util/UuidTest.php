<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Util;

use OCA\Vinarium\Util\Uuid;
use PHPUnit\Framework\TestCase;

class UuidTest extends TestCase {

	public function testGenerateProducesStrictUuidV4(): void {
		$seen = [];
		for ($i = 0; $i < 50; $i++) {
			$uuid = Uuid::generate();
			$this->assertTrue(Uuid::isValidV4($uuid), $uuid);
			$this->assertMatchesRegularExpression(
				'/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
				$uuid
			);
			$this->assertArrayNotHasKey($uuid, $seen);
			$seen[$uuid] = true;
		}
	}

	public function testIsValidV4RejectsOtherVersionsAndVariants(): void {
		$this->assertFalse(Uuid::isValidV4('123e4567-e89b-12d3-a456-426614174000'));
		$this->assertFalse(Uuid::isValidV4('123e4567-e89b-42d3-0456-426614174000'));
		$this->assertFalse(Uuid::isValidV4('not-a-uuid'));
		$this->assertFalse(Uuid::isValidV4(''));
	}

	public function testNormalizeLowercasesValidV4AndRejectsInvalid(): void {
		$this->assertSame(
			'123e4567-e89b-42d3-a456-426614174000',
			Uuid::normalize('123E4567-E89B-42D3-A456-426614174000')
		);
		$this->assertNull(Uuid::normalize('123e4567-e89b-12d3-a456-426614174000'));
		$this->assertNull(Uuid::normalize('nope'));
	}
}
