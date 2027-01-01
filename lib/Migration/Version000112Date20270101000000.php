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
 * Cellar designer (0.11.0): adds the storage unit type
 * (`vinarium_shelf.kind`, string(16), NOT NULL, default `shelf`). Allowed
 * values are `fridge`, `shelf` and `other`; existing shelves keep the default
 * `shelf`, no data migration needed.
 */
class Version000112Date20270101000000 extends SimpleMigrationStep {

	public function name(): string {
		return 'Type des unités de rangement';
	}

	public function description(): string {
		return 'Adds vinarium_shelf.kind (string(16), NOT NULL, default shelf: fridge|shelf|other).';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('vinarium_shelf')) {
			return null;
		}

		$table = $schema->getTable('vinarium_shelf');
		if ($table->hasColumn('kind')) {
			return null;
		}

		$table->addColumn('kind', Types::STRING, [
			'notnull' => true,
			'default' => 'shelf',
			'length' => 16,
		]);

		return $schema;
	}
}
