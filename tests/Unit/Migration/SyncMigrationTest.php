<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Migration;

use OCA\Vinarium\Migration\Version000110Date20261231000000;
use OCA\Vinarium\Util\Uuid;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SyncMigrationTest extends TestCase {
	use SchemaTypenTrait;

	private const TABLES = [
		'vinarium_cellar', 'vinarium_shelf', 'vinarium_compartment', 'vinarium_level',
		'vinarium_slot', 'vinarium_producer', 'vinarium_wine', 'vinarium_vintage',
		'vinarium_purchase', 'vinarium_bottle', 'vinarium_tasting',
	];

	/** @var array<string, array<string, string>> */
	private array $columns = [];
	/** @var array<string, list<array{columns: list<string>, name: ?string}>> */
	private array $uniqueIndexes = [];
	/** @var array<string, list<array{columns: list<string>, name: ?string}>> */
	private array $indexes = [];

	private function schemaMock(bool $columnsExist, bool $syncLogExists): ISchemaWrapper&MockObject {
		$this->columns = [];
		$this->uniqueIndexes = [];
		$this->indexes = [];

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			fn (string $name): bool => in_array($name, self::TABLES, true)
				|| ($name === 'vinarium_sync_log' && $syncLogExists)
		);
		$columnClass = self::spaltenKlasse();
		$schema->method('getTable')->willReturnCallback(function (string $name) use ($columnsExist, $columnClass) {
			$table = null;
			$table = $this->createMock(self::tabellenKlasse());
			$table->method('hasColumn')->willReturnCallback(
				fn (string $col): bool => $col === 'uuid' && $columnsExist
			);
			$table->method('addColumn')->willReturnCallback(
				function (string $col, string $type) use ($name, $columnClass) {
					$this->columns[$name][$col] = $type;
					$column = $this->createMock($columnClass);
					foreach (['setDefault', 'setNotnull', 'setLength', 'setAutoincrement'] as $setter) {
						if (method_exists($columnClass, $setter)) {
							$column->method($setter)->willReturnSelf();
						}
					}
					return $column;
				}
			);
			$table->method('addUniqueIndex')->willReturnCallback(
				function (array $cols, ?string $indexName = null) use ($name, &$table) {
					$this->uniqueIndexes[$name][] = ['columns' => $cols, 'name' => $indexName];
					return $table;
				}
			);
			return $table;
		});
		$schema->method('createTable')->willReturnCallback(function (string $name) use ($columnClass) {
			$table = null;
			$table = $this->createMock(self::tabellenKlasse());
			$table->method('addColumn')->willReturnCallback(
				function (string $col, string $type) use ($name, $columnClass) {
					$this->columns[$name][$col] = $type;
					$column = $this->createMock($columnClass);
					foreach (['setDefault', 'setNotnull', 'setLength', 'setAutoincrement'] as $setter) {
						if (method_exists($columnClass, $setter)) {
							$column->method($setter)->willReturnSelf();
						}
					}
					return $column;
				}
			);
			$table->method('addIndex')->willReturnCallback(
				function (array $cols, ?string $indexName = null) use ($name, &$table) {
					$this->indexes[$name][] = ['columns' => $cols, 'name' => $indexName];
					return $table;
				}
			);
			$table->method('setPrimaryKey')->willReturnCallback(static function () use (&$table) {
				return $table;
			});
			return $table;
		});
		return $schema;
	}

	public function testAddsUuidColumnsAndIndexesAndCreatesSyncLog(): void {
		$schema = $this->schemaMock(false, false);
		$db = $this->createMock(IDBConnection::class);
		$migration = new Version000110Date20261231000000($db);
		$output = $this->createMock(IOutput::class);

		$result = $migration->changeSchema($output, static fn (): ISchemaWrapper => $schema, []);

		$this->assertSame($schema, $result);
		foreach (self::TABLES as $table) {
			$this->assertSame('string', $this->columns[$table]['uuid'] ?? null, $table);
			$this->assertSame(
				[['columns' => ['uuid'], 'name' => $table . '_uuid']],
				$this->uniqueIndexes[$table] ?? null,
				$table
			);
		}
		$this->assertSame(
			['id', 'owner_user_id', 'entity', 'entity_id', 'action', 'created_at'],
			array_keys($this->columns['vinarium_sync_log'])
		);
		$this->assertSame(
			[['columns' => ['owner_user_id', 'id'], 'name' => 'vinarium_synclog_owner']],
			$this->indexes['vinarium_sync_log']
		);
	}

	public function testReturnsNullWhenAlreadyMigrated(): void {
		$schema = $this->schemaMock(true, true);
		$migration = new Version000110Date20261231000000($this->createMock(IDBConnection::class));
		$output = $this->createMock(IOutput::class);

		$this->assertNull($migration->changeSchema($output, static fn (): ISchemaWrapper => $schema, []));
	}

	public function testPostSchemaBackfillsUuidsAndSeedsLogParentsFirst(): void {
		$queries = [];
		$statements = [];

		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturnCallback(function (string $sql) use (&$queries): IResult {
			$queries[] = $sql;
			$result = $this->createMock(IResult::class);
			if (str_contains($sql, 'WHERE uuid IS NULL')) {
				$rows = str_contains($sql, 'vinarium_cellar') ? [['id' => 1], ['id' => 2]] : [];
				$result->method('fetchAll')->willReturn($rows);
			} elseif (str_contains($sql, 'SELECT COUNT(*)')) {
				$result->method('fetchOne')->willReturn(0);
			} else {
				$isProducer = str_contains($sql, 'FROM `*PREFIX*vinarium_producer` pr ORDER BY pr.id ASC');
				$result->method('fetchAll')->willReturn(
					$isProducer ? [['id' => 7, 'owner' => 'alice']] : []
				);
			}
			return $result;
		});
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql, array $params = []) use (&$statements): int {
				$statements[] = [$sql, $params];
				return 1;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$output = $this->createMock(IOutput::class);
		$migration = new Version000110Date20261231000000($db);
		$migration->postSchemaChange($output, static fn (): ISchemaWrapper => $schema, []);

		$updates = array_values(array_filter(
			$statements,
			static fn (array $s): bool => str_starts_with($s[0], 'UPDATE `*PREFIX*vinarium_cellar`')
		));
		$this->assertCount(2, $updates);
		$uuids = [];
		foreach ($updates as $i => $update) {
			$this->assertTrue(Uuid::isValidV4((string)$update[1][0]));
			$this->assertSame($i + 1, $update[1][1]);
			$uuids[] = $update[1][0];
		}
		$this->assertNotSame($uuids[0], $uuids[1]);

		$inserts = array_values(array_filter(
			$statements,
			static fn (array $s): bool => str_starts_with($s[0], 'INSERT INTO `*PREFIX*vinarium_sync_log`')
		));
		$this->assertCount(1, $inserts);
		$this->assertSame(['alice', 'producer', 7, 'create'], array_slice($inserts[0][1], 0, 4));

		$countIndex = null;
		foreach ($queries as $i => $sql) {
			if (str_contains($sql, 'SELECT COUNT(*)')) {
				$countIndex = $i;
				break;
			}
		}
		$this->assertNotNull($countIndex);
		$seedQueries = array_slice($queries, $countIndex + 1);
		$order = array_map(static function (string $sql): string {
			preg_match('/FROM `\*PREFIX\*vinarium_(\w+)`/', $sql, $m);
			return $m[1] ?? '?';
		}, $seedQueries);
		$this->assertSame([
			'cellar', 'shelf', 'compartment', 'level', 'slot', 'producer',
			'wine', 'vintage', 'purchase', 'bottle', 'tasting',
		], $order);
	}
}
