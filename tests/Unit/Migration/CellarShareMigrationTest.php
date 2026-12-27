<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Migration;

use OCA\Vinarium\Migration\Version000109Date20261227000000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

class CellarShareMigrationTest extends TestCase {
	use SchemaTypenTrait;

	public function testCreatesShareTableWithColumnsAndIndexes(): void {
		$createdTables = [];
		$columns = [];
		$indexes = [];

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->method('createTable')->willReturnCallback(
			function (string $name) use (&$createdTables, &$columns, &$indexes) {
				$createdTables[] = $name;
				$columns[$name] = [];
				$indexes[$name] = [];
				$table = $this->createMock(self::tabellenKlasse());
				$table->method('addColumn')->willReturnCallback(
					function (string $colName, string $type) use (&$columns, $name) {
						$columns[$name][$colName] = $type;
						return $this->createMock(self::spaltenKlasse());
					}
				);
				$table->method('setPrimaryKey')->willReturnSelf();
				$table->method('addIndex')->willReturnCallback(
					function (array $cols, ?string $indexName = null) use (&$indexes, $name, $table) {
						$indexes[$name][] = ['columns' => $cols, 'unique' => false, 'name' => $indexName];
						return $table;
					}
				);
				$table->method('addUniqueIndex')->willReturnCallback(
					function (array $cols, ?string $indexName = null) use (&$indexes, $name, $table) {
						$indexes[$name][] = ['columns' => $cols, 'unique' => true, 'name' => $indexName];
						return $table;
					}
				);
				return $table;
			}
		);

		$migration = new Version000109Date20261227000000();
		$output = $this->createMock(IOutput::class);
		$migration->changeSchema($output, static fn (): ISchemaWrapper => $schema, []);

		$this->assertSame(['vinarium_cellar_share'], $createdTables);
		$this->assertSame(
			['id' => 'bigint', 'cellar_id' => 'bigint', 'shared_with_user_id' => 'string', 'created_at' => 'datetime'],
			$columns['vinarium_cellar_share']
		);

		$byName = [];
		foreach ($indexes['vinarium_cellar_share'] as $index) {
			$byName[$index['name']] = $index;
		}
		$this->assertTrue($byName['vinarium_cshare_unique']['unique']);
		$this->assertSame(['cellar_id', 'shared_with_user_id'], $byName['vinarium_cshare_unique']['columns']);
		$this->assertFalse($byName['vinarium_cshare_user']['unique']);
		$this->assertSame(['shared_with_user_id'], $byName['vinarium_cshare_user']['columns']);
	}

	public function testLeavesExistingTableUntouched(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('vinarium_cellar_share')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$migration = new Version000109Date20261227000000();
		$output = $this->createMock(IOutput::class);
		$this->assertNull($migration->changeSchema($output, static fn (): ISchemaWrapper => $schema, []));
	}
}
