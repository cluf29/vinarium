<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Repairs shares orphaned before 0.11.1.
 *
 * Shares belonged to the owner's data space but were stored against the
 * owner's oldest cellar. Deleting that cellar (possible since multiple
 * cellars arrived in 0.10.0) left the rows pointing at a missing cellar id.
 * Every cellar deletion since 0.8.1 is recorded in vinarium_sync_log with its
 * owner user id, so the owner can be recovered; the share is moved to the
 * owner's oldest remaining cellar (a grant already present there wins, the
 * duplicate orphan row is dropped). Rows whose owner or remaining cellar can
 * no longer be found are removed.
 */
class Version000113Date20270102000000 extends SimpleMigrationStep {

	public function __construct(
		private readonly IDBConnection $db,
	) {
	}

	public function name(): string {
		return 'Partages orphelins : rattachement à la cave restante';
	}

	public function description(): string {
		return "Moves shares whose cellar was deleted onto the owner's oldest remaining cellar, deduplicating grants.";
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		return null;
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('vinarium_cellar_share') || !$schema->hasTable('vinarium_sync_log')) {
			return;
		}

		$orphans = $this->db->executeQuery(
			'SELECT s.id, s.cellar_id, s.shared_with_user_id '
			. 'FROM `*PREFIX*vinarium_cellar_share` s '
			. 'WHERE NOT EXISTS ('
			. 'SELECT 1 FROM `*PREFIX*vinarium_cellar` c WHERE c.id = s.cellar_id'
			. ') ORDER BY s.id ASC'
		)->fetchAll();

		$moved = 0;
		$dropped = 0;
		foreach ($orphans as $row) {
			$shareId = (int)$row['id'];
			$sharedWith = (string)$row['shared_with_user_id'];

			$owner = $this->db->executeQuery(
				'SELECT owner_user_id FROM `*PREFIX*vinarium_sync_log` '
				. 'WHERE entity = ? AND entity_id = ? ORDER BY id DESC',
				['cellar', (int)$row['cellar_id']]
			)->fetchOne();
			$targetCellarId = false;
			if (is_string($owner) && $owner !== '') {
				$targetCellarId = $this->db->executeQuery(
					'SELECT id FROM `*PREFIX*vinarium_cellar` WHERE owner_user_id = ? ORDER BY id ASC',
					[$owner]
				)->fetchOne();
			}

			if ($targetCellarId === false || $targetCellarId === null) {
				$this->db->executeStatement(
					'DELETE FROM `*PREFIX*vinarium_cellar_share` WHERE id = ?',
					[$shareId]
				);
				$dropped++;
				continue;
			}

			$targetCellarId = (int)$targetCellarId;
			$duplicate = $this->db->executeQuery(
				'SELECT id FROM `*PREFIX*vinarium_cellar_share` '
				. 'WHERE cellar_id = ? AND shared_with_user_id = ?',
				[$targetCellarId, $sharedWith]
			)->fetchOne();
			if ($duplicate !== false && $duplicate !== null) {
				$this->db->executeStatement(
					'DELETE FROM `*PREFIX*vinarium_cellar_share` WHERE id = ?',
					[$shareId]
				);
				$dropped++;
				continue;
			}

			$this->db->executeStatement(
				'UPDATE `*PREFIX*vinarium_cellar_share` SET cellar_id = ? WHERE id = ?',
				[$targetCellarId, $shareId]
			);
			$moved++;
		}

		if ($moved > 0 || $dropped > 0) {
			$output->info(sprintf(
				'Partages orphelins : %d rattachés, %d supprimés',
				$moved,
				$dropped
			));
		}
	}
}
