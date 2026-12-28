<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260521120000;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The repair that drops the bare `_uuid` index from every per-schema object table.
 *
 * Pins the introspection query per platform, which index names are dropped on PostgreSQL,
 * the MySQL statement, that a failing table is reported and the rest still repaired, and the count.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260521120000::class)]
class Version1Date20260521120000Test extends TestCase {
	/**
	 * Statements sent through executeStatement.
	 *
	 * @var array<int, string>
	 */
	private array $statements = [];

	/**
	 * Info and warning lines written.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testChangeSchemaHandsTheSchemaBack(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$migration = new Version1Date20260521120000($this->createMock(IDBConnection::class));

		$this->assertSame($schema, $migration->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	public function testNoAffectedTableIsANoOp(): void {
		$this->runRepair(postgres: false, tables: [], failing: []);

		$this->assertSame([], $this->statements);
		$this->assertSame(['info: No dynamic openregister tables have the bare `_uuid` index — nothing to repair.'], $this->messages);
	}

	public function testAFailingIntrospectionIsANoOp(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
		$connection->method('executeQuery')->willThrowException(new RuntimeException('denied'));
		$connection->expects($this->never())->method('executeStatement');

		(new Version1Date20260521120000($connection))->postSchemaChange($this->recordingOutput(), static fn () => null, []);

		$this->assertSame(['info: No dynamic openregister tables have the bare `_uuid` index — nothing to repair.'], $this->messages);
	}

	public function testMysqlDropsTheIndexOnEveryAffectedTable(): void {
		$queries = $this->runRepair(
			postgres: false,
			tables: ['oc_openregister_table_1_2', 'oc_openregister_table_3_4'],
			failing: []
		);

		$this->assertStringContainsString('INFORMATION_SCHEMA.STATISTICS', $queries[0][0]);
		$this->assertSame(['_uuid', 'oc_openregister_table_%'], $queries[0][1]);
		$this->assertSame(
			[
				'ALTER TABLE `oc_openregister_table_1_2` DROP INDEX `_uuid`',
				'ALTER TABLE `oc_openregister_table_3_4` DROP INDEX `_uuid`',
			],
			$this->statements
		);
		$this->assertSame('info: Dropped bare `_uuid` index on 2 of 2 dynamic openregister table(s).', end($this->messages));
	}

	public function testMysqlReportsAFailingTableAndRepairsTheRest(): void {
		$this->runRepair(
			postgres: false,
			tables: ['oc_openregister_table_1_2', 'oc_openregister_table_3_4'],
			failing: ['ALTER TABLE `oc_openregister_table_1_2` DROP INDEX `_uuid`']
		);

		$this->assertSame(
			[
				'warning: Failed to drop bare `_uuid` index on `oc_openregister_table_1_2`: refused',
				'info: Dropped bare `_uuid` index on 1 of 2 dynamic openregister table(s).',
			],
			$this->messages
		);
	}

	public function testPostgresDropsOnlyTheBareNameAndItsCollisionSuffixes(): void {
		$queries = $this->runRepair(
			postgres: true,
			tables: ['oc_openregister_table_1_2'],
			failing: [],
			indexes: ['oc_openregister_table_1_2' => ['_uuid', '_uuid1', '_uuid_x', '_uuid12', '_uuids']]
		);

		$this->assertStringContainsString('FROM pg_indexes', $queries[0][0]);
		$this->assertStringContainsString("tablename LIKE 'oc_openregister_table_%'", $queries[0][0]);
		$this->assertSame(['oc_openregister_table_1_2'], $queries[1][1]);
		$this->assertSame(
			['DROP INDEX IF EXISTS "_uuid"', 'DROP INDEX IF EXISTS "_uuid1"', 'DROP INDEX IF EXISTS "_uuid12"'],
			$this->statements
		);
		$this->assertSame('info: Dropped bare `_uuid` index on 3 of 1 dynamic openregister table(s).', end($this->messages));
	}

	public function testPostgresReportsAFailingTableAndRepairsTheRest(): void {
		$this->runRepair(
			postgres: true,
			tables: ['oc_openregister_table_1_2', 'oc_openregister_table_3_4'],
			failing: ['DROP INDEX IF EXISTS "_uuid"'],
			indexes: ['oc_openregister_table_1_2' => ['_uuid'], 'oc_openregister_table_3_4' => ['_uuid1']]
		);

		$this->assertSame(['DROP INDEX IF EXISTS "_uuid1"'], $this->statements);
		$this->assertSame(
			[
				'warning: Failed to drop bare `_uuid` index on `oc_openregister_table_1_2`: refused',
				'info: Dropped bare `_uuid` index on 1 of 2 dynamic openregister table(s).',
			],
			$this->messages
		);
	}

	public function testRowsWithoutATableNameAreIgnored(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
		$connection->method('executeQuery')->willReturn($this->rowsResult([['TABLE_NAME' => null], ['other' => 'x']]));
		$connection->expects($this->never())->method('executeStatement');

		(new Version1Date20260521120000($connection))->postSchemaChange($this->recordingOutput(), static fn () => null, []);

		$this->assertStringContainsString('nothing to repair', $this->messages[0]);
	}

	/**
	 * Run postSchemaChange on one platform.
	 *
	 * @param boolean                            $postgres Whether the platform is PostgreSQL.
	 * @param array<int, string>                 $tables   Tables the introspection returns.
	 * @param array<int, string>                 $failing  Statements that throw.
	 * @param array<string, array<int, string>>  $indexes  PostgreSQL index names per table.
	 *
	 * @return array<int, array{0: string, 1: array}> The queries run, with their parameters.
	 */
	private function runRepair(bool $postgres, array $tables, array $failing, array $indexes = []): array {
		$queries = [];
		$connection = $this->createMock(IDBConnection::class);
		$platform = IDBConnection::PLATFORM_MYSQL;
		if ($postgres === true) {
			$platform = IDBConnection::PLATFORM_POSTGRES;
		}

		$connection->method('getDatabaseProvider')->willReturn($platform);
		$connection->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params = []) use (&$queries, $tables, $indexes, $postgres): IResult {
				$queries[] = [$sql, $params];
				if (count($queries) === 1) {
					$column = 'TABLE_NAME';
					if ($postgres === true) {
						$column = 'tablename';
					}

					return $this->rowsResult(array_map(static fn (string $table): array => [$column => $table], $tables));
				}

				return $this->rowsResult(
					array_map(static fn (string $name): array => ['indexname' => $name], $indexes[$params[0]] ?? [])
				);
			}
		);
		$connection->method('executeStatement')->willReturnCallback(function (string $sql) use ($failing): int {
			if (in_array($sql, $failing, true) === true) {
				throw new RuntimeException('refused');
			}

			$this->statements[] = $sql;
			return 0;
		});

		(new Version1Date20260521120000($connection))->postSchemaChange($this->recordingOutput(), static fn () => null, []);

		return $queries;
	}

	/**
	 * An output double that records its lines.
	 *
	 * @return IOutput The double.
	 */
	private function recordingOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->messages[] = 'info: ' . $message;
		});
		$output->method('warning')->willReturnCallback(function (string $message): void {
			$this->messages[] = 'warning: ' . $message;
		});
		return $output;
	}

	/**
	 * A result double handing back the given rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return IResult The double.
	 */
	private function rowsResult(array $rows): IResult {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		return $result;
	}
}
