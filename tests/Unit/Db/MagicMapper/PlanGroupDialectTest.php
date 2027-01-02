<?php

/**
 * Tests of a grouping plan per database dialect: the SQL compiled for PostgreSQL and MySQL/MariaDB,
 * and, when a database is given, the same plans run on it.
 *
 * Set OR_PLAN_PGSQL_DSN (for example `pgsql:host=127.0.0.1;port=5433;dbname=plan;user=postgres`) or
 * OR_PLAN_MYSQL_DSN (for example `mysql:host=127.0.0.1;port=3307;dbname=plan;user=root`) to run the
 * plans on a real server, with OR_PLAN_PGSQL_USER / OR_PLAN_PGSQL_PASSWORD or OR_PLAN_MYSQL_USER /
 * OR_PLAN_MYSQL_PASSWORD when the server asks for a login the DSN cannot carry (MySQL and MariaDB read
 * none from a DSN). Without a DSN only the compiled SQL is checked. The tests create and drop
 * their own tables, so point them at a throwaway database.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\MagicMapper\Plan\Aggregate;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Group;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\PlanExecutor;
use OCA\OpenRegister\Db\MagicMapper\ResolvedScan;
use OCA\OpenRegister\Db\MagicMapper\ScanAccess;
use OCA\OpenRegister\Db\MagicMapper\ScanColumns;
use OCA\OpenRegister\Db\MagicMapper\ScanCompiler;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanRules;
use OCA\OpenRegister\Db\MagicMapper\ScanSubject;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Permits of tenant A (v1, v2, v3) and one of tenant B (v-b) that user `jan` of tenant A may not list.
 */
final class PlanGroupDialectTest extends TestCase {

	private const METADATA = ['_uuid', '_organisation', '_deleted', '_archived', '_status', '_owner'];

	private const COLUMNS = ['soort', 'bedrag'];

	private const ROWS = [
		['v1', 'A', 'bouw', 100],
		['v2', 'A', 'bouw', 300],
		['v3', 'A', 'sloop', 50],
		['v-b', 'B', 'bouw', 9000],
	];

	private const DSN_VARIABLES = ['postgres' => 'OR_PLAN_PGSQL_DSN', 'mysql' => 'OR_PLAN_MYSQL_DSN'];

	public static function dialects(): array {
		return ['postgres' => ['postgres'], 'mysql' => ['mysql']];
	}

	/**
	 * The executor for one dialect.
	 *
	 * @param string   $platform The platform short name.
	 * @param callable $run      Receives the compiled SQL and its bindings.
	 *
	 * @return PlanExecutor
	 */
	private function executor(string $platform, callable $run): PlanExecutor {
		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->willReturn([]);

		return new PlanExecutor(
			resolve: static fn (Scan $scan): ResolvedScan => new ResolvedScan(
				subject: new ScanSubject(
					schema: ReadableScanColumns::schema(...self::COLUMNS),
					table: new ScanTable(name: 'plan_vergunning', platform: $platform)
				),
				access: new ScanAccess(organisationScope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']])
			),
			compiler: new ScanCompiler(
				rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: 'jan')),
				columns: new ScanColumns(
					tableColumns: static fn (): array => [...self::METADATA, ...self::COLUMNS],
					mayRead: static fn (): bool => true
				)
			),
			dialect: new ScanTable(name: '', platform: $platform),
			run: $run
		);
	}

	/**
	 * The SQL the plan compiles to for the dialect, captured without a database.
	 *
	 * @param string   $platform The platform short name.
	 * @param PlanNode $root     The plan.
	 *
	 * @return string
	 */
	private function compiled(string $platform, PlanNode $root): string {
		$captured = '';
		$this->executor(
			platform: $platform,
			run: static function (string $sql) use (&$captured): array {
				$captured = $sql;

				return [];
			}
		)->execute(new MagicQueryPlan(root: $root));

		return $captured;
	}

	/**
	 * The rows the plan yields on the dialect's database, or a skip when no database is given.
	 *
	 * @param string   $platform The platform short name.
	 * @param PlanNode $root     The plan.
	 *
	 * @return array
	 */
	private function onDatabase(string $platform, PlanNode $root): array {
		$dsn = getenv(self::DSN_VARIABLES[$platform]);
		if ($dsn === false || $dsn === '') {
			$this->markTestSkipped(self::DSN_VARIABLES[$platform].' is not set: no '.$platform.' database to run the plan on.');
		}

		// The server's login comes from the DSN where the driver reads it there (PostgreSQL), else from
		// OR_PLAN_PGSQL_USER / _PASSWORD or OR_PLAN_MYSQL_USER / _PASSWORD (MySQL and MariaDB read none from a DSN).
		$prefix = substr(self::DSN_VARIABLES[$platform], 0, -strlen('_DSN'));
		$pdo = new PDO(
			$dsn,
			self::login(name: $prefix.'_USER'),
			self::login(name: $prefix.'_PASSWORD'),
			[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
		);
		self::seed(pdo: $pdo, platform: $platform);

		$rows = $this->executor(
			platform: $platform,
			run: static function (string $sql, array $bindings) use ($pdo): array {
				$statement = $pdo->prepare(str_replace('*PREFIX*', '', $sql));
				$statement->execute($bindings);

				return $statement->fetchAll(PDO::FETCH_NUM);
			}
		)->execute(new MagicQueryPlan(root: $root));

		$pdo->exec('DROP TABLE plan_vergunning');

		// MySQL hands numbers back as strings and PostgreSQL as numbers: compare them as numbers.
		$rows = array_map(static fn (array $row): array => array_map(self::number(...), $row), $rows);
		sort($rows);

		return $rows;
	}

	/**
	 * A login part from the environment, or null when it is not set.
	 *
	 * @param string $name The environment variable.
	 *
	 * @return string|null
	 */
	private static function login(string $name): ?string {
		$value = getenv($name);
		if ($value === false || $value === '') {
			return null;
		}

		return $value;
	}

	private static function number(mixed $value): mixed {
		if (is_string($value) === true && is_numeric($value) === true) {
			return $value + 0;
		}

		return $value;
	}

	private static function seed(PDO $pdo, string $platform): void {
		$pdo->exec('DROP TABLE IF EXISTS plan_vergunning');
		// As in a real magic table: on PostgreSQL the deleted and archived markers are jsonb.
		$types = ['_deleted' => 'TEXT', '_archived' => 'TEXT'];
		$text  = 'VARCHAR(255)';
		if ($platform === 'postgres') {
			$types = ['_deleted' => 'JSONB', '_archived' => 'JSONB'];
			$text  = 'TEXT';
		}

		$definitions = array_map(static fn (string $column): string => $column.' '.($types[$column] ?? $text), [...self::METADATA, 'soort']);
		$pdo->exec('CREATE TABLE plan_vergunning ('.implode(', ', $definitions).', bedrag INTEGER)');

		$insert = $pdo->prepare('INSERT INTO plan_vergunning (_uuid, _organisation, _owner, soort, bedrag) VALUES (?, ?, ?, ?, ?)');
		foreach (self::ROWS as [$uuid, $organisation, $soort, $bedrag]) {
			$insert->execute([$uuid, $organisation, 'piet', $soort, $bedrag]);
		}
	}

	private static function scan(): Scan {
		return new Scan(target: new ScanTarget(register: 'vergunningen', schema: 'vergunning'), alias: 'v');
	}

	private static function perKind(Aggregate ...$aggregates): Group {
		return new Group(input: self::scan(), keys: [new ColumnRef('v', 'soort')], aggregates: $aggregates);
	}

	private static function concat(bool $distinct): Group {
		$column    = new ColumnRef('v', '_uuid');
		$aggregate = new Aggregate('GROUP_CONCAT', 'ids', $column);
		if ($distinct === true) {
			$aggregate = $aggregate->distinct();
		}

		return self::perKind($aggregate);
	}

	public function testPostgresJoinsAGroupWithStringAgg(): void {
		$sql = $this->compiled('postgres', self::concat(distinct: false));

		$this->assertStringContainsString("STRING_AGG(CAST(\"v\".\"_uuid\" AS TEXT), ' ')", $sql);
		$this->assertStringNotContainsString('GROUP_CONCAT', $sql);
		$this->assertStringContainsString('GROUP BY "v"."soort"', $sql);
	}

	public function testPostgresKeepsDistinctInsideStringAgg(): void {
		$sql = $this->compiled('postgres', self::concat(distinct: true));

		$this->assertStringContainsString("STRING_AGG(DISTINCT CAST(\"v\".\"_uuid\" AS TEXT), ' ')", $sql);
	}

	public function testMysqlJoinsAGroupWithGroupConcatAndASeparator(): void {
		$sql = $this->compiled('mysql', self::concat(distinct: true));

		$this->assertStringContainsString("GROUP_CONCAT(DISTINCT `v`.`_uuid` SEPARATOR ' ')", $sql);
		$this->assertStringContainsString('GROUP BY `v`.`soort`', $sql);
	}

	public function testSampleIsAMinimumInEveryDialect(): void {
		foreach (array_keys(self::DSN_VARIABLES) as $platform) {
			$sql = $this->compiled($platform, self::perKind(new Aggregate('SAMPLE', 'one', new ColumnRef('v', 'bedrag'))));

			$this->assertStringContainsString('MIN(', $sql, $platform);
			$this->assertStringNotContainsString('SAMPLE', $sql, $platform);
		}
	}

	#[DataProvider('dialects')]
	public function testTheAggregatesCountOnlyTheRowsTheCallerMayList(string $platform): void {
		$group = self::perKind(
			new Aggregate('COUNT', 'n'),
			new Aggregate('SUM', 'total', new ColumnRef('v', 'bedrag')),
			new Aggregate('MIN', 'low', new ColumnRef('v', 'bedrag')),
			new Aggregate('MAX', 'high', new ColumnRef('v', 'bedrag')),
			new Aggregate('AVG', 'mean', new ColumnRef('v', 'bedrag')),
			new Aggregate('SAMPLE', 'one', new ColumnRef('v', '_uuid'))
		);

		$this->assertEquals([['bouw', 2, 400, 100, 300, 200, 'v1'], ['sloop', 1, 50, 50, 50, 50, 'v3']], $this->onDatabase($platform, $group));
	}

	#[DataProvider('dialects')]
	public function testACountWithoutKeysIsTheVisibleTotal(string $platform): void {
		$aggregates = [new Aggregate('COUNT', 'n'), (new Aggregate('COUNT', 'kinds', new ColumnRef('v', 'soort')))->distinct()];
		$group      = new Group(input: self::scan(), keys: [], aggregates: $aggregates);

		$this->assertEquals([[3, 2]], $this->onDatabase($platform, $group));
	}

	#[DataProvider('dialects')]
	public function testGroupConcatJoinsTheVisibleValuesWithASpace(string $platform): void {
		$rows = $this->onDatabase($platform, self::concat(distinct: false));

		$this->assertSame(['bouw', 'sloop'], array_column($rows, 0));
		$this->assertEqualsCanonicalizing(['v1', 'v2'], explode(' ', $rows[0][1]));
		$this->assertSame('v3', $rows[1][1]);
	}

	#[DataProvider('dialects')]
	public function testDistinctGroupConcatRunsOnTheDatabase(string $platform): void {
		$group = new Group(input: self::scan(), keys: [], aggregates: [(new Aggregate('GROUP_CONCAT', 'kinds', new ColumnRef('v', 'soort')))->distinct()]);

		$rows = $this->onDatabase($platform, $group);

		$this->assertCount(1, $rows);
		$this->assertEqualsCanonicalizing(['bouw', 'sloop'], explode(' ', $rows[0][0]));
	}
}//end class
