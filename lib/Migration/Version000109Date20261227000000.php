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
 * Adds vinarium_cellar_share: one row grants write access to a cellar for
 * another Nextcloud user. Only the owner of the cellar manages shares; a
 * sharee without a cellar of their own acts on the owner's data.
 */
class Version000109Date20261227000000 extends SimpleMigrationStep {

	public function name(): string {
		return 'Geteilter Weinkeller: Freigabetabelle';
	}

	public function description(): string {
		return 'Creates vinarium_cellar_share for cellar grants to other Nextcloud users.';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('vinarium_cellar_share')) {
			return null;
		}

		$table = $schema->createTable('vinarium_cellar_share');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
		$table->addColumn('cellar_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
		$table->addColumn('shared_with_user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('created_at', Types::DATETIME, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['cellar_id', 'shared_with_user_id'], 'vinarium_cshare_unique');
		$table->addIndex(['shared_with_user_id'], 'vinarium_cshare_user');

		return $schema;
	}
}
