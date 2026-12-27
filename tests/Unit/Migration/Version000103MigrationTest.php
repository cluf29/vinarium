<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Migration;

use OCA\Vinarium\Migration\Version000103Date20260514000000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

class Version000103MigrationTest extends TestCase {
	use SchemaTypenTrait;

	public function testDoesNotOverridePostSchemaChange(): void {
		// The upstream migration wiped every cellar table and seeded a hardcoded
		// User01 cellar. The fork keeps the schema change only.
		$method = new \ReflectionMethod(Version000103Date20260514000000::class, 'postSchemaChange');
		$this->assertNotSame(
			Version000103Date20260514000000::class,
			$method->getDeclaringClass()->getName(),
		);
	}

	public function testChangeSchemaAddsLevelTableAndDropsCompartmentGeometry(): void {
		$createdColumns = [];
		$droppedColumns = [];

		$levelTable = $this->createMock(self::tabellenKlasse());
		$levelTable->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options = []) use (&$createdColumns) {
				$createdColumns[$name] = $type;
				$spalte = self::spaltenKlasse();
				return $this->createMock($spalte);
			}
		);
		$levelTable->method('setPrimaryKey')->willReturnSelf();
		$levelTable->method('addIndex')->willReturnSelf();

		$compartmentTable = $this->createMock(self::tabellenKlasse());
		$compartmentTable->method('hasColumn')->willReturnCallback(
			static fn (string $column): bool => in_array($column, ['levels', 'columns_front', 'columns_back'], true)
		);
		$compartmentTable->method('dropColumn')->willReturnCallback(
			function (string $column) use (&$droppedColumns, $compartmentTable) {
				$droppedColumns[] = $column;
				return $compartmentTable;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $table): bool => $table === 'vinarium_compartment'
		);
		$schema->method('createTable')->with('vinarium_level')->willReturn($levelTable);
		$schema->method('getTable')->with('vinarium_compartment')->willReturn($compartmentTable);

		$migration = new Version000103Date20260514000000();
		$result = $migration->changeSchema(
			$this->createMock(IOutput::class),
			static fn (): ISchemaWrapper => $schema,
			[],
		);

		$this->assertSame($schema, $result);
		$this->assertArrayHasKey('compartment_id', $createdColumns);
		$this->assertSame('bigint', $createdColumns['id']);
		$this->assertSame(['levels', 'columns_front', 'columns_back'], $droppedColumns);
	}
}
