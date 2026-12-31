<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Migration;

use Closure;
use OCA\Vinarium\Util\Uuid;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Prepares the server side of the mobile sync contract (0.8.0):
 *
 * - a stable client-visible `uuid` (UUID v4) on every synced entity;
 * - `vinarium_sync_log`, an append-only journal fed by the services;
 * - a seed journal entry ('create') for every row that already exists, so a
 *   client starting at `since=0` receives the complete initial state.
 */
class Version000110Date20261231000000 extends SimpleMigrationStep {

	/** @var list<string> tables carrying a uuid, in parent-before-child order */
	private const UUID_TABLES = [
		'vinarium_cellar',
		'vinarium_shelf',
		'vinarium_compartment',
		'vinarium_level',
		'vinarium_slot',
		'vinarium_producer',
		'vinarium_wine',
		'vinarium_vintage',
		'vinarium_purchase',
		'vinarium_bottle',
		'vinarium_tasting',
	];

	public function __construct(private readonly IDBConnection $db) {
	}

	public function name(): string {
		return 'Synchronisation mobile : uuid et journal de changements';
	}

	public function description(): string {
		return 'Adds uuid columns (backfilled, unique) to the eleven synced tables, creates vinarium_sync_log and seeds existing rows.';
	}

	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		foreach (self::UUID_TABLES as $tableName) {
			if (!$schema->hasTable($tableName)) {
				continue;
			}
			$table = $schema->getTable($tableName);
			if ($table->hasColumn('uuid')) {
				continue;
			}
			$table->addColumn('uuid', Types::STRING, [
				'notnull' => false,
				'default' => null,
				'length' => 36,
			]);
			$table->addUniqueIndex(['uuid'], $tableName . '_uuid');
			$changed = true;
		}

		if (!$schema->hasTable('vinarium_sync_log')) {
			$table = $schema->createTable('vinarium_sync_log');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('owner_user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('entity', Types::STRING, ['notnull' => true, 'length' => 32]);
			$table->addColumn('entity_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->addColumn('action', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['owner_user_id', 'id'], 'vinarium_synclog_owner');
			$changed = true;
		}

		return $changed ? $schema : null;
	}

	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$this->backfillUuids();
		$this->seedSyncLog($output);
	}

	private function backfillUuids(): void {
		foreach (self::UUID_TABLES as $table) {
			$rows = $this->db->executeQuery(
				'SELECT id FROM `*PREFIX*' . $table . '` WHERE uuid IS NULL ORDER BY id ASC'
			)->fetchAll();
			foreach ($rows as $row) {
				$this->db->executeStatement(
					'UPDATE `*PREFIX*' . $table . '` SET uuid = ? WHERE id = ?',
					[Uuid::generate(), (int)$row['id']]
				);
			}
		}
	}

	private function seedSyncLog(IOutput $output): void {
		$existing = (int)$this->db->executeQuery(
			'SELECT COUNT(*) FROM `*PREFIX*vinarium_sync_log`'
		)->fetchOne();
		if ($existing > 0) {
			return;
		}

		$now = time();
		$total = 0;
		foreach ($this->seedQueries() as $entity => $sql) {
			$rows = $this->db->executeQuery($sql)->fetchAll();
			foreach ($rows as $row) {
				$this->db->executeStatement(
					'INSERT INTO `*PREFIX*vinarium_sync_log` '
					. '(owner_user_id, entity, entity_id, action, created_at) VALUES (?, ?, ?, ?, ?)',
					[(string)$row['owner'], $entity, (int)$row['id'], 'create', $now]
				);
				$total++;
			}
		}
		$output->info(sprintf('Journal de synchronisation initialisé : %d entrées', $total));
	}

	/**
	 * Parents before children so the initial pull replays in dependency order.
	 *
	 * @return array<string, string> entity => query returning id, owner
	 */
	private function seedQueries(): array {
		return [
			'cellar' => 'SELECT c.id, c.owner_user_id AS owner '
				. 'FROM `*PREFIX*vinarium_cellar` c ORDER BY c.id ASC',
			'shelf' => 'SELECT s.id, c.owner_user_id AS owner '
				. 'FROM `*PREFIX*vinarium_shelf` s '
				. 'JOIN `*PREFIX*vinarium_cellar` c ON c.id = s.cellar_id ORDER BY s.id ASC',
			'compartment' => 'SELECT co.id, c.owner_user_id AS owner '
				. 'FROM `*PREFIX*vinarium_compartment` co '
				. 'JOIN `*PREFIX*vinarium_shelf` s ON s.id = co.shelf_id '
				. 'JOIN `*PREFIX*vinarium_cellar` c ON c.id = s.cellar_id ORDER BY co.id ASC',
			'level' => 'SELECT l.id, c.owner_user_id AS owner '
				. 'FROM `*PREFIX*vinarium_level` l '
				. 'JOIN `*PREFIX*vinarium_compartment` co ON co.id = l.compartment_id '
				. 'JOIN `*PREFIX*vinarium_shelf` s ON s.id = co.shelf_id '
				. 'JOIN `*PREFIX*vinarium_cellar` c ON c.id = s.cellar_id ORDER BY l.id ASC',
			'slot' => 'SELECT sl.id, c.owner_user_id AS owner '
				. 'FROM `*PREFIX*vinarium_slot` sl '
				. 'JOIN `*PREFIX*vinarium_compartment` co ON co.id = sl.compartment_id '
				. 'JOIN `*PREFIX*vinarium_shelf` s ON s.id = co.shelf_id '
				. 'JOIN `*PREFIX*vinarium_cellar` c ON c.id = s.cellar_id ORDER BY sl.id ASC',
			'producer' => 'SELECT pr.id, pr.owner_user_id AS owner '
				. 'FROM `*PREFIX*vinarium_producer` pr ORDER BY pr.id ASC',
			'wine' => 'SELECT w.id, pr.owner_user_id AS owner '
				. 'FROM `*PREFIX*vinarium_wine` w '
				. 'JOIN `*PREFIX*vinarium_producer` pr ON pr.id = w.producer_id ORDER BY w.id ASC',
			'vintage' => 'SELECT v.id, pr.owner_user_id AS owner '
				. 'FROM `*PREFIX*vinarium_vintage` v '
				. 'JOIN `*PREFIX*vinarium_wine` w ON w.id = v.wine_id '
				. 'JOIN `*PREFIX*vinarium_producer` pr ON pr.id = w.producer_id ORDER BY v.id ASC',
			'purchase' => 'SELECT pu.id, pr.owner_user_id AS owner '
				. 'FROM `*PREFIX*vinarium_purchase` pu '
				. 'JOIN `*PREFIX*vinarium_vintage` v ON v.id = pu.vintage_id '
				. 'JOIN `*PREFIX*vinarium_wine` w ON w.id = v.wine_id '
				. 'JOIN `*PREFIX*vinarium_producer` pr ON pr.id = w.producer_id ORDER BY pu.id ASC',
			'bottle' => 'SELECT b.id, pr.owner_user_id AS owner '
				. 'FROM `*PREFIX*vinarium_bottle` b '
				. 'JOIN `*PREFIX*vinarium_purchase` pu ON pu.id = b.purchase_id '
				. 'JOIN `*PREFIX*vinarium_vintage` v ON v.id = pu.vintage_id '
				. 'JOIN `*PREFIX*vinarium_wine` w ON w.id = v.wine_id '
				. 'JOIN `*PREFIX*vinarium_producer` pr ON pr.id = w.producer_id ORDER BY b.id ASC',
			'tasting' => 'SELECT t.id, pr.owner_user_id AS owner '
				. 'FROM `*PREFIX*vinarium_tasting` t '
				. 'JOIN `*PREFIX*vinarium_bottle` b ON b.id = t.bottle_id '
				. 'JOIN `*PREFIX*vinarium_purchase` pu ON pu.id = b.purchase_id '
				. 'JOIN `*PREFIX*vinarium_vintage` v ON v.id = pu.vintage_id '
				. 'JOIN `*PREFIX*vinarium_wine` w ON w.id = v.wine_id '
				. 'JOIN `*PREFIX*vinarium_producer` pr ON pr.id = w.producer_id ORDER BY t.id ASC',
		];
	}
}
