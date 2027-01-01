<?php

/**
 * Tests of a plan that groups and counts, run on SQLite through the plan executor.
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
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\MagicMapper\Plan\Aggregate;
use OCA\OpenRegister\Db\MagicMapper\Plan\Binding;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Extend;
use OCA\OpenRegister\Db\MagicMapper\Plan\Group;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Union;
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
use PHPUnit\Framework\TestCase;

/**
 * Groups count only what the scans under them yield, and every scan carries the organisation
 * boundary of user `jan` of tenant A.
 */
final class PlanGroupTest extends TestCase {

	private const METADATA = ['_uuid', '_organisation', '_deleted', '_archived', '_status', '_owner'];

	private const TABLES = ['pand' => ['straat'], 'vergunning' => ['soort'], 'zaak' => ['titel']];

	private static function tenantOf(int $number): string {
		if ($number <= 10) {
			return 'A';
		}

		return 'B';
	}

	private static function database(): PDO {
		$pdo = new PDO('sqlite::memory:');
		foreach (self::TABLES as $table => $columns) {
			$definitions = array_map(static fn (string $c): string => $c.' TEXT', [...self::METADATA, ...$columns]);
			$pdo->exec('CREATE TABLE '.$table.'_table ('.implode(', ', $definitions).')');
		}

		$rows = [
			'pand'       => [['p1', 'A', 'Dorpsstraat'], ['p2', 'A', 'Kerkweg'], ['p-b', 'B', 'Geheim']],
			'vergunning' => [['v1', 'A', 'bouw'], ['v2', 'A', 'bouw'], ['v3', 'A', 'sloop'], ['v-b', 'B', 'bouw']],
			'zaak'       => array_map(static fn (int $i): array => ['z'.$i, self::tenantOf(number: $i), 'zaak '.$i], range(1, 100)),
		];
		foreach ($rows as $table => $tableRows) {
			foreach ($tableRows as [$uuid, $organisation, $value]) {
				$values = [$uuid, $organisation, null, null, null, 'piet', $value];
				$pdo->prepare('INSERT INTO '.$table.'_table VALUES (?, ?, ?, ?, ?, ?, ?)')->execute($values);
			}
		}

		return $pdo;
	}

	private function execute(PlanNode $root): array {
		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->willReturn([]);
		$pdo      = self::database();
		$executor = new PlanExecutor(
			resolve: static fn (Scan $scan): ResolvedScan => new ResolvedScan(
				subject: new ScanSubject(
					schema: ReadableScanColumns::schema(...self::TABLES[$scan->schema]),
					table: new ScanTable(name: $scan->schema.'_table', platform: 'sqlite')
				),
				access: new ScanAccess(organisationScope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']])
			),
			compiler: new ScanCompiler(
				rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: 'jan')),
				columns: new ScanColumns(
					tableColumns: static fn (string $table): array => [...self::METADATA, ...self::TABLES[substr($table, 0, -6)]],
					mayRead: static fn (): bool => true
				)
			),
			dialect: new ScanTable(name: '', platform: 'sqlite'),
			run: static function (string $sql, array $bindings) use ($pdo): array {
				$statement = $pdo->prepare(str_replace('*PREFIX*', '', $sql));
				$statement->execute($bindings);

				return $statement->fetchAll(PDO::FETCH_NUM);
			}
		);

		$rows = $executor->execute(new MagicQueryPlan(root: $root));
		sort($rows);

		return $rows;
	}

	private static function scan(string $register, string $schema, string $alias): Scan {
		return new Scan(target: new ScanTarget(register: $register, schema: $schema), alias: $alias);
	}

	private static function typed(string $register, string $schema, string $alias): Project {
		return new Project(
			input: new Extend(input: self::scan($register, $schema, $alias), binding: new Binding(variable: 't', expression: ['value' => $schema])),
			columns: [new ColumnRef($alias, '_uuid'), new ColumnRef($alias, 't')]
		);
	}

	public function testCountPerTypeCountsOnlyTheRowsTheCallerMayList(): void {
		$types = new Union(self::typed('bag', 'pand', 'p'), self::typed('vergunningen', 'vergunning', 'v'), 'u');
		$group = new Group(input: $types, keys: [new ColumnRef('u', 't')], aggregates: [new Aggregate('COUNT', 'n', new ColumnRef('u', '_uuid'))]);

		$this->assertSame([['pand', 2], ['vergunning', 3]], $this->execute($group));
	}

	public function testCountDoesNotLeakInvisibleRows(): void {
		$group = new Group(input: self::scan('zaken', 'zaak', 'z'), keys: [], aggregates: [new Aggregate('COUNT', 'n')]);

		$this->assertSame([[10]], $this->execute($group));
	}

	public function testTheOtherAggregatesSeeOnlyVisibleRows(): void {
		$aggregates = [
			(new Aggregate('COUNT', 'kinds', new ColumnRef('v', 'soort')))->distinct(),
			new Aggregate('MIN', 'first', new ColumnRef('v', '_uuid')),
			new Aggregate('MAX', 'last', new ColumnRef('v', '_uuid')),
			new Aggregate('SAMPLE', 'one', new ColumnRef('v', 'soort')),
		];
		$group      = new Group(input: self::scan('vergunningen', 'vergunning', 'v'), keys: [], aggregates: $aggregates);

		$this->assertSame([[2, 'v1', 'v3', 'bouw']], $this->execute($group));
	}

	public function testGroupConcatJoinsTheValuesOfAGroupWithASpace(): void {
		$aggregates = [new Aggregate('GROUP_CONCAT', 'ids', new ColumnRef('v', '_uuid'))];
		$group      = new Group(input: self::scan('vergunningen', 'vergunning', 'v'), keys: [new ColumnRef('v', 'soort')], aggregates: $aggregates);

		$rows = $this->execute($group);

		$this->assertSame(['bouw', 'sloop'], array_column($rows, 0));
		$this->assertEqualsCanonicalizing(['v1', 'v2'], explode(' ', $rows[0][1]));
		$this->assertSame('v3', $rows[1][1]);
	}

	/**
	 * SQLite takes no separator with DISTINCT, so a distinct GROUP_CONCAT is refused there
	 * rather than silently joining duplicates.
	 *
	 * @return void
	 */
	public function testADistinctGroupConcatIsRefusedOnSqlite(): void {
		$aggregates = [(new Aggregate('GROUP_CONCAT', 'kinds', new ColumnRef('v', 'soort')))->distinct()];
		$group      = new Group(input: self::scan('vergunningen', 'vergunning', 'v'), keys: [], aggregates: $aggregates);

		$this->expectException(InvalidPlan::class);
		$this->execute($group);
	}

	public function testAnUnknownAggregateIsRefused(): void {
		$this->expectException(InvalidPlan::class);
		new Aggregate('MEDIAN', 'm', new ColumnRef('v', 'soort'));
	}

	public function testADistinctAggregateNeedsAColumn(): void {
		$this->expectException(InvalidPlan::class);
		(new Aggregate('COUNT', 'n'))->distinct();
	}

	public function testOnlyCountGoesWithoutAColumn(): void {
		$this->expectException(InvalidPlan::class);
		new Aggregate('SUM', 's');
	}

	public function testAnAggregateNameMustBeAPlainIdentifier(): void {
		$this->expectException(InvalidPlan::class);
		$this->execute(new Group(input: self::scan('zaken', 'zaak', 'z'), keys: [], aggregates: [new Aggregate('COUNT', 'n" --')]));
	}

	public function testAProjectionOverAGroupIsRefusedForNow(): void {
		$group = new Group(input: self::scan('zaken', 'zaak', 'z'), keys: [], aggregates: [new Aggregate('COUNT', 'n')]);

		$this->expectException(InvalidPlan::class);
		$this->execute(new Project(input: $group, columns: [new ColumnRef('z', '_uuid')]));
	}

	public function testAGroupNeedsAKeyOrAnAggregate(): void {
		$this->expectException(InvalidPlan::class);
		new Group(input: self::scan('zaken', 'zaak', 'z'), keys: [], aggregates: []);
	}
}//end class
