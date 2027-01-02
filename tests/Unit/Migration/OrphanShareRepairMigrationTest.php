<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Migration;

use OCA\Vinarium\Migration\Version000113Date20270102000000;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

class OrphanShareRepairMigrationTest extends TestCase {

	private function schemaMock(bool $tablesExist): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static fn (string $name): bool => $tablesExist
				&& in_array($name, ['vinarium_cellar_share', 'vinarium_sync_log'], true)
		);
		return $schema;
	}

	public function testChangeSchemaReturnsNull(): void {
		$migration = new Version000113Date20270102000000($this->createMock(IDBConnection::class));
		$output = $this->createMock(IOutput::class);
		$schema = $this->schemaMock(true);

		$this->assertNull($migration->changeSchema($output, static fn (): ISchemaWrapper => $schema, []));
	}

	public function testSkipsWhenTablesAreMissing(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('executeQuery');
		$db->expects($this->never())->method('executeStatement');

		$migration = new Version000113Date20270102000000($db);
		$output = $this->createMock(IOutput::class);
		$schema = $this->schemaMock(false);
		$migration->postSchemaChange($output, static fn (): ISchemaWrapper => $schema, []);
		$this->addToAssertionCount(1);
	}

	public function testRepairsOrphansMovesDropsDuplicatesAndUnresolvable(): void {
		$statements = [];
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params = []) use (&$queries): IResult {
				$result = $this->createMock(IResult::class);
				if (str_contains($sql, 'NOT EXISTS')) {
					$result->method('fetchAll')->willReturn([
						['id' => 10, 'cellar_id' => 1, 'shared_with_user_id' => 'marina'],
						['id' => 11, 'cellar_id' => 2, 'shared_with_user_id' => 'bob'],
						['id' => 12, 'cellar_id' => 3, 'shared_with_user_id' => 'ghost'],
					]);
				} elseif (str_contains($sql, 'vinarium_sync_log')) {
					$result->method('fetchOne')->willReturn($params[1] === 3 ? false : 'lucas');
				} elseif (str_contains($sql, 'WHERE owner_user_id = ?')) {
					$result->method('fetchOne')->willReturn(7);
				} elseif (str_contains($sql, 'WHERE cellar_id = ?')) {
					$result->method('fetchOne')->willReturn($params[1] === 'bob' ? 20 : false);
				}
				return $result;
			}
		);
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql, array $params = []) use (&$statements): int {
				$statements[] = [$sql, $params];
				return 1;
			}
		);

		$migration = new Version000113Date20270102000000($db);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')
			->with('Partages orphelins : 1 rattachés, 2 supprimés');
		$schema = $this->schemaMock(true);
		$migration->postSchemaChange($output, static fn (): ISchemaWrapper => $schema, []);

		$this->assertCount(3, $statements);
		$this->assertStringContainsString('UPDATE `*PREFIX*vinarium_cellar_share`', $statements[0][0]);
		$this->assertSame([7, 10], $statements[0][1]);
		$this->assertStringContainsString('DELETE FROM `*PREFIX*vinarium_cellar_share`', $statements[1][0]);
		$this->assertSame([11], $statements[1][1]);
		$this->assertSame([12], $statements[2][1]);
	}

	public function testNoOrphansDoesNotWrite(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturnCallback(
			function (): IResult {
				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn([]);
				return $result;
			}
		);
		$db->expects($this->never())->method('executeStatement');

		$migration = new Version000113Date20270102000000($db);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$schema = $this->schemaMock(true);
		$migration->postSchemaChange($output, static fn (): ISchemaWrapper => $schema, []);
		$this->addToAssertionCount(1);
	}
}
