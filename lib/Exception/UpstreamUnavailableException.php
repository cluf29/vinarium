<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Exception;

/**
 * The upstream lookup service (Open Food Facts) could not be reached or
 * returned an unusable response. Distinct from "barcode not found".
 */
class UpstreamUnavailableException extends \RuntimeException {
}
