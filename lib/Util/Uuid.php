<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Util;

/**
 * Strict RFC 4122 UUID v4 helper shared by services, controllers and the
 * sync migration.
 */
final class Uuid {

	private const V4_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

	public static function generate(): string {
		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		$hex = bin2hex($bytes);
		return sprintf(
			'%s-%s-%s-%s-%s',
			substr($hex, 0, 8),
			substr($hex, 8, 4),
			substr($hex, 12, 4),
			substr($hex, 16, 4),
			substr($hex, 20, 12),
		);
	}

	public static function isValidV4(string $value): bool {
		return preg_match(self::V4_PATTERN, $value) === 1;
	}

	/** Lowercase canonical form of a valid UUID v4, or null when invalid. */
	public static function normalize(string $value): ?string {
		if (!self::isValidV4($value)) {
			return null;
		}
		return strtolower($value);
	}
}
