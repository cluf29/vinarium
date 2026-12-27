<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Service;

use OCA\Vinarium\Exception\ValidationException;

/**
 * Length and URL guards for user-supplied strings, aligned with the schema
 * column sizes (VARCHAR lengths and TEXT columns).
 */
final class FieldLimits {

	/** Ceiling for VARCHAR(255) columns (names, labels, short fields). */
	public const NAME = 255;
	/** Ceiling for TEXT columns and long free-text fields. */
	public const TEXT = 10000;

	public static function assertLength(?string $value, string $field, int $max): void {
		if ($value !== null && mb_strlen($value) > $max) {
			throw new ValidationException(sprintf('%s must be at most %d characters', $field, $max));
		}
	}

	public static function assertOptionalUrl(?string $value, string $field, int $max = 500): void {
		if ($value === null || $value === '') {
			return;
		}
		if (mb_strlen($value) > $max) {
			throw new ValidationException(sprintf('%s must be at most %d characters', $field, $max));
		}
		if (preg_match('#^https?://#i', $value) !== 1) {
			throw new ValidationException(sprintf('%s must start with http:// or https://', $field));
		}
	}
}
