<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Multiple cellars per user (0.10.0): adds the per-cellar currency
 * (`vinarium_cellar.currency`, ISO 4217, NOT NULL, default `EUR`) and an
 * optional free-text location (`vinarium_cellar.location`, nullable).
 * Existing cellars keep `EUR` and no location; no data migration needed.
 */
class Version000111Date20270101000000 extends SimpleMigrationStep {

	public function name(): string {
		return 'Devise et localisation par cave';
	}

	public function description(): string {
		return 'Adds vinarium_cellar.currency (3-letter ISO code, NOT NULL, default EUR) and vinarium_cellar.location (nullable, 255 chars).';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('vinarium_cellar')) {
			return null;
		}

		$table = $schema->getTable('vinarium_cellar');
		$changed = false;

		if (!$table->hasColumn('currency')) {
			$table->addColumn('currency', Types::STRING, [
				'notnull' => true,
				'default' => 'EUR',
				'length' => 3,
			]);
			$changed = true;
		}

		if (!$table->hasColumn('location')) {
			$table->addColumn('location', Types::STRING, [
				'notnull' => false,
				'default' => null,
				'length' => 255,
			]);
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
