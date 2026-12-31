<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260803000200;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The backfill of adopted flows from the retired per-schema object stores into openregister_flows.
 *
 * Pins which tables count as flow stores, which rows are copied, the owning app taken from the
 * register slug, the every-minute guard that lands a flow disabled, and the column normalisation.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260803000200::class)]
class Version1Date20260803000200Test extends TestCase {
	use SchemaTableMockTrait;

	private const FLOW_COLUMNS = ['name', 'trigger', 'enabled', 'nodes', 'edges', 'owner'];

	/**
	 * Rows inserted into openregister_flows, column => bound value.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $inserted = [];

	/**
	 * SQL passed to executeQuery (the legacy table reads).
	 *
	 * @var array<int, string>
	 */
	private array $reads = [];

	/**
	 * Register ids looked up for their slug.
	 *
	 * @var array<int, int>
	 */
	private array $slugLookups = [];

	public function testNoFlowStoreReportsNothingToBackfill(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains('nothing to backfill'));

		$this->runBackfill(
			tables: [$this->table('oc_openregister_table_1_2', ['name', 'trigger'])],
			rows: [],
			output: $output
		);

		$this->assertSame([], $this->reads);
		$this->assertSame([], $this->inserted);
	}

	public function testOnlyPrefixedObjectTablesWithEveryFlowColumnAreRead(): void {
		$this->runBackfill(
			tables: [
				$this->table('oc_openregister_table_1_2', self::FLOW_COLUMNS),
				$this->table('oc_openregister_flows', self::FLOW_COLUMNS),
				$this->table('oc_openregister_table_1_3', ['name', 'trigger', 'enabled', 'nodes', 'edges']),
				$this->table('xx_openregister_table_1_4', self::FLOW_COLUMNS),
			],
			rows: []
		);

		$this->assertSame(['SELECT * FROM `oc_openregister_table_1_2` WHERE `_deleted` IS NULL'], $this->reads);
	}

	public function testALiveFlowIsCopiedWithItsEnabledStateOwnerAndRegisterSlugAsApp(): void {
		$this->runBackfill(
			tables: [$this->table('oc_openregister_table_7_12', self::FLOW_COLUMNS)],
			rows: [
				'oc_openregister_table_7_12' => [
					[
						'_uuid'          => 'u-1',
						'name'           => 'Nightly digest',
						'description'    => '',
						'enabled'        => 't',
						'trigger'        => 'cron',
						'cron'           => '0 3 * * *',
						'nodes'          => ['a' => 1],
						'edges'          => '[]',
						'limits'         => null,
						'owner'          => null,
						'_owner'         => 'alice',
						'_organisation'  => 'org-1',
					],
				],
			],
			slugs: [7 => 'dossiq']
		);

		$this->assertSame([7], $this->slugLookups);
		$this->assertCount(1, $this->inserted);
		$row = $this->inserted[0];
		$this->assertSame('u-1', $row['uuid']);
		$this->assertSame('Nightly digest', $row['name']);
		$this->assertNull($row['description']);
		$this->assertSame('dossiq', $row['app']);
		$this->assertTrue($row['enabled']);
		$this->assertSame('cron', $row['trigger']);
		$this->assertSame('0 3 * * *', $row['cron']);
		$this->assertSame('{"a":1}', $row['nodes']);
		$this->assertSame('[]', $row['edges']);
		$this->assertNull($row['limits']);
		$this->assertSame('alice', $row['owner']);
		$this->assertSame('org-1', $row['organisation']);
		$this->assertInstanceOf(\DateTime::class, $row['created']);
	}

	public function testEveryFlowColumnIsWrittenWithTheTriggerScopeAndNotes(): void {
		$this->runBackfill(
			tables: [$this->table('oc_openregister_table_7_12', self::FLOW_COLUMNS)],
			rows: [
				'oc_openregister_table_7_12' => [
					[
						'_uuid'            => 'u-9',
						'name'             => 'On save',
						'enabled'          => 'f',
						'trigger'          => 'object.saved',
						'trigger_register' => 'cases',
						'trigger_schema'   => 'case',
						'notes'            => 'Sends the receipt.',
						'limits'           => ['maxSteps' => 10],
					],
				],
			],
			slugs: [7 => 'dossiq']
		);

		$row = $this->inserted[0];
		$columns = array_keys($row);
		sort($columns);
		$this->assertSame(
			[
				'app', 'created', 'cron', 'description', 'edges', 'enabled', 'limits', 'name', 'nodes',
				'notes', 'organisation', 'owner', 'trigger', 'trigger_register', 'trigger_schema', 'updated', 'uuid',
			],
			$columns
		);
		$this->assertSame('cases', $row['trigger_register']);
		$this->assertSame('case', $row['trigger_schema']);
		$this->assertSame('Sends the receipt.', $row['notes']);
		$this->assertSame('{"maxSteps":10}', $row['limits']);
		$this->assertNull($row['cron']);
		$this->assertNull($row['nodes']);
		$this->assertFalse($row['enabled']);
		$this->assertSame($row['created'], $row['updated']);
	}

	public function testAnExplicitOwnerWinsOverTheObjectOwner(): void {
		$this->runBackfill(
			tables: [$this->table('oc_openregister_table_7_12', self::FLOW_COLUMNS)],
			rows: ['oc_openregister_table_7_12' => [['_uuid' => 'u-1', 'owner' => 'bob', '_owner' => 'alice', 'enabled' => 1]]],
			slugs: [7 => 'dossiq']
		);

		$this->assertSame('bob', $this->inserted[0]['owner']);
	}

	public function testRowsWithoutAUuidOrAlreadyPresentAreSkipped(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')
			->with('Flow backfill: 1 copied, 3 skipped (already present or unusable), 0 held disabled.');

		$this->runBackfill(
			tables: [$this->table('oc_openregister_table_7_12', self::FLOW_COLUMNS)],
			rows: [
				'oc_openregister_table_7_12' => [
					['name' => 'no uuid'],
					['_uuid' => '', 'name' => 'empty uuid'],
					['_uuid' => 'present', 'name' => 'already there'],
					['_uuid' => 'new', 'name' => 'fresh'],
				],
			],
			slugs: [7 => 'dossiq'],
			present: ['present'],
			output: $output
		);

		$this->assertSame(['new'], array_column($this->inserted, 'uuid'));
	}

	/**
	 * @param string|null $cron The stored cron expression.
	 * @param boolean     $held Whether the flow must land disabled.
	 *
	 * @return void
	 */
	#[DataProvider('cronProvider')]
	public function testAnEnabledFlowOnAnEveryMinuteCronLandsDisabled(?string $cron, bool $held): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->exactly((int) $held))->method('warning')
			->with($this->stringContains('carried across DISABLED'));

		$this->runBackfill(
			tables: [$this->table('oc_openregister_table_7_12', self::FLOW_COLUMNS)],
			rows: ['oc_openregister_table_7_12' => [['_uuid' => 'u-1', 'name' => 'f', 'enabled' => true, 'cron' => $cron]]],
			slugs: [7 => 'dossiq'],
			output: $output
		);

		$this->assertSame($held === false, $this->inserted[0]['enabled']);
	}

	/**
	 * @return array<string, array{0: string|null, 1: bool}>
	 */
	public static function cronProvider(): array {
		return [
			'every minute'            => ['* * * * *', true],
			'every minute, padded'    => ['  *   *  * * *  ', true],
			'every two minutes'       => ['*/2 * * * *', true],
			'every four minutes'      => ['*/4 * * * *', true],
			'every five minutes'      => ['*/5 * * * *', false],
			'every ten minutes'       => ['*/10 * * * *', false],
			'fixed minute'            => ['15 * * * *', false],
			'range not understood'    => ['0-59 * * * *', false],
			'too few fields'          => ['* * * *', false],
			'empty'                   => ['   ', false],
			'none'                    => [null, false],
		];
	}

	public function testAHeldFlowIsCountedAndNamedInTheWarning(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')
			->with('Flow "Ping" carried across DISABLED: cron "* * * * *" fires more often than every 5 minutes.');
		$output->expects($this->once())->method('info')
			->with('Flow backfill: 1 copied, 0 skipped (already present or unusable), 1 held disabled.');

		$this->runBackfill(
			tables: [$this->table('oc_openregister_table_7_12', self::FLOW_COLUMNS)],
			rows: ['oc_openregister_table_7_12' => [['_uuid' => 'u-1', 'name' => 'Ping', 'enabled' => '1', 'cron' => '* * * * *']]],
			slugs: [7 => 'dossiq'],
			output: $output
		);
	}

	public function testADisabledFlowOnAnEveryMinuteCronIsNotHeld(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');

		$this->runBackfill(
			tables: [$this->table('oc_openregister_table_7_12', self::FLOW_COLUMNS)],
			rows: ['oc_openregister_table_7_12' => [['_uuid' => 'u-1', 'enabled' => 'f', 'cron' => '* * * * *']]],
			slugs: [7 => 'dossiq'],
			output: $output
		);

		$this->assertFalse($this->inserted[0]['enabled']);
	}

	/**
	 * @param mixed   $stored   The stored enabled value.
	 * @param boolean $expected The enabled state written.
	 *
	 * @return void
	 */
	#[DataProvider('enabledProvider')]
	public function testTheStoredEnabledValueIsReadAcrossPlatforms(mixed $stored, bool $expected): void {
		$this->runBackfill(
			tables: [$this->table('oc_openregister_table_7_12', self::FLOW_COLUMNS)],
			rows: ['oc_openregister_table_7_12' => [['_uuid' => 'u-1', 'enabled' => $stored]]],
			slugs: [7 => 'dossiq']
		);

		$this->assertSame($expected, $this->inserted[0]['enabled']);
	}

	/**
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function enabledProvider(): array {
		return [
			'bool true'    => [true, true],
			'bool false'   => [false, false],
			'int 1'        => [1, true],
			'int 0'        => [0, false],
			'int 2'        => [2, false],
			'string 1'     => ['1', true],
			'string t'     => ['t', true],
			'string TRUE'  => ['TRUE', true],
			'string yes'   => ['yes', true],
			'string f'     => ['f', false],
			'string 0'     => ['0', false],
			'null'         => [null, false],
			'float 1.0'    => [1.0, false],
		];
	}

	/**
	 * @param string            $table   The legacy table name.
	 * @param array<int, mixed> $slugs   Register id => slug.
	 * @param string            $app     The app written.
	 * @param integer           $lookups How many slug lookups ran.
	 *
	 * @return void
	 */
	#[DataProvider('appProvider')]
	public function testTheOwningAppFallsBackToOpenregister(string $table, array $slugs, string $app, int $lookups): void {
		$this->runBackfill(
			tables: [$this->table($table, self::FLOW_COLUMNS)],
			rows: [$table => [['_uuid' => 'u-1']]],
			slugs: $slugs
		);

		$this->assertSame($app, $this->inserted[0]['app']);
		$this->assertCount($lookups, $this->slugLookups);
	}

	/**
	 * @return array<string, array{0: string, 1: array<int, mixed>, 2: string, 3: int}>
	 */
	public static function appProvider(): array {
		return [
			'register without slug'    => ['oc_openregister_table_7_12', [7 => ''], 'openregister', 1],
			'register with null slug'  => ['oc_openregister_table_7_12', [7 => null], 'openregister', 1],
			'unknown register'         => ['oc_openregister_table_7_12', [], 'openregister', 1],
			'one-part suffix'          => ['oc_openregister_table_7', [7 => 'dossiq'], 'openregister', 0],
			'non-numeric register'     => ['oc_openregister_table_x_12', [7 => 'dossiq'], 'openregister', 0],
		];
	}

	public function testANonDefaultTablePrefixIsHonoured(): void {
		$this->runBackfill(
			tables: [
				$this->table('nc_openregister_table_3_4', self::FLOW_COLUMNS),
				$this->table('oc_openregister_table_3_5', self::FLOW_COLUMNS),
			],
			rows: ['nc_openregister_table_3_4' => [['_uuid' => 'u-1']]],
			slugs: [3 => 'pipelinq'],
			prefix: 'nc_'
		);

		$this->assertSame(['SELECT * FROM `nc_openregister_table_3_4` WHERE `_deleted` IS NULL'], $this->reads);
		$this->assertSame('pipelinq', $this->inserted[0]['app']);
	}

	public function testFlowsFromSeveralStoresAreAllCopied(): void {
		$this->runBackfill(
			tables: [
				$this->table('oc_openregister_table_1_2', self::FLOW_COLUMNS),
				$this->table('oc_openregister_table_5_6', self::FLOW_COLUMNS),
			],
			rows: [
				'oc_openregister_table_1_2' => [['_uuid' => 'a']],
				'oc_openregister_table_5_6' => [['_uuid' => 'b'], ['_uuid' => 'c']],
			],
			slugs: [1 => 'dossiq', 5 => 'pipelinq']
		);

		$this->assertSame(
			[['a', 'dossiq'], ['b', 'pipelinq'], ['c', 'pipelinq']],
			array_map(static fn (array $row): array => [$row['uuid'], $row['app']], $this->inserted)
		);
	}

	/**
	 * Run postSchemaChange against the given tables and rows.
	 *
	 * @param array<int, mixed>                        $tables  Table doubles the schema hands out.
	 * @param array<string, array<int, array>>         $rows    Live rows per legacy table.
	 * @param array<int, mixed>                        $slugs   Register id => slug.
	 * @param array<int, string>                       $present Uuids already in openregister_flows.
	 * @param IOutput|null                             $output  Output double.
	 * @param string                                   $prefix  Table prefix.
	 *
	 * @return void
	 */
	private function runBackfill(
		array $tables,
		array $rows,
		array $slugs = [],
		array $present = [],
		?IOutput $output = null,
		string $prefix = 'oc_'
	): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('dbtableprefix', 'oc_')->willReturn($prefix);

		$connection = $this->createMock(IDBConnection::class);
		$connection->method('executeQuery')->willReturnCallback(function (string $sql) use ($rows): IResult {
			$this->reads[] = $sql;
			preg_match('/FROM `([^`]+)`/', $sql, $match);
			$result = $this->createMock(IResult::class);
			$result->method('fetchAll')->willReturn($rows[$match[1]] ?? []);
			return $result;
		});
		$connection->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder($slugs, $present));

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('getTables')->willReturn($tables);

		$migration = new Version1Date20260803000200($connection, $config);
		$migration->postSchemaChange($output ?? $this->createMock(IOutput::class), static fn () => $schema, []);
	}

	/**
	 * A query builder double answering the slug and presence lookups and recording inserts.
	 *
	 * @param array<int, mixed>  $slugs   Register id => slug.
	 * @param array<int, string> $present Uuids already present.
	 *
	 * @return IQueryBuilder The double.
	 */
	private function queryBuilder(array $slugs, array $present): IQueryBuilder {
		$state = (object) ['from' => null, 'params' => [], 'values' => null];

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturnCallback(static function ($value) use ($state): IParameter {
			$state->params[] = $value;
			$placeholder = ':p' . (count($state->params) - 1);

			return new class($placeholder) implements IParameter {
				public function __construct(private readonly string $placeholder) {
				}

				public function __toString(): string {
					return $this->placeholder;
				}
			};
		});
		foreach (['select', 'where', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('from')->willReturnCallback(static function (string $table) use ($state, $qb): IQueryBuilder {
			$state->from = $table;
			return $qb;
		});
		$qb->method('insert')->willReturnSelf();
		$qb->method('values')->willReturnCallback(static function (array $values) use ($state, $qb): IQueryBuilder {
			$state->values = $values;
			return $qb;
		});
		$qb->method('executeStatement')->willReturnCallback(function () use ($state): int {
			$row = [];
			foreach ($state->values as $column => $placeholder) {
				$row[$column] = $state->params[(int) substr((string) $placeholder, 2)];
			}

			$this->inserted[] = $row;
			return 1;
		});
		$qb->method('executeQuery')->willReturnCallback(function () use ($state, $slugs, $present): IResult {
			$key = $state->params[0];
			if ($state->from === 'openregister_registers') {
				$this->slugLookups[] = $key;
				$answer = false;
				if (array_key_exists($key, $slugs) === true) {
					$answer = $slugs[$key];
				}

			} else {
				$this->assertSame('openregister_flows', $state->from);
				$answer = false;
				if (in_array($key, $present, true) === true) {
					$answer = 1;
				}

			}

			$result = $this->createMock(IResult::class);
			$result->method('fetchOne')->willReturn($answer);
			return $result;
		});

		return $qb;
	}

	/**
	 * A table double with a name and a column set.
	 *
	 * @param string             $name    Full table name.
	 * @param array<int, string> $columns Columns the table has.
	 *
	 * @return mixed The table double.
	 */
	private function table(string $name, array $columns): mixed {
		$table = $this->createTableMock();
		$table->method('getName')->willReturn($name);
		$table->method('hasColumn')->willReturnCallback(static fn (string $column): bool => in_array($column, $columns, true));
		return $table;
	}
}
