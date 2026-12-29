<?php

/**
 * PlanComposer tests: a scan with its Sort and Slice composed into one statement, run on SQLite.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\CompiledScan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Binding;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Distinct;
use OCA\OpenRegister\Db\MagicMapper\Plan\Extend;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\SliceBounds;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;
use OCA\OpenRegister\Db\MagicMapper\PlanComposer;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * The scan compiler is stubbed with the derived table a ScanCompiler gives: a subquery that
 * already applies a scan rule (here: tenant = ?). The composer must keep that rule and its
 * binding, and add only the ORDER BY and LIMIT the plan asks for.
 */
class PlanComposerTest extends TestCase {

	/**
	 * A composer whose scan compiles to the given derived table, by default one that keeps tenant A only.
	 *
	 * @param CompiledScan|null $compiled The derived table the scan compiles to.
	 *
	 * @return PlanComposer The composer.
	 */
	private function composer(?CompiledScan $compiled = null): PlanComposer {
		$compiled ??= new CompiledScan(sql: '(SELECT * FROM "zaak" WHERE "tenant" = ?) AS "z"', bindings: ['A']);

		return new PlanComposer(
			compileScan: static fn (Scan $scan): ?CompiledScan => $compiled,
			dialect: new ScanTable(name: 'zaak', platform: 'sqlite')
		);
	}

	/**
	 * A scan of the zaak schema under alias z.
	 *
	 * @return Scan The scan.
	 */
	private function scan(): Scan {
		return new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z');
	}

	/**
	 * Run the composed statement on a table holding rows of two tenants.
	 *
	 * @param CompiledScan $statement The composed statement.
	 *
	 * @return list<string> The titles, in the order the statement returns them.
	 */
	private function rows(CompiledScan $statement): array {
		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE zaak (title TEXT, tenant TEXT, rank INTEGER)');
		foreach ([['b', 'A', 2], ['a', 'A', 1], ['c', 'A', 3], ['secret', 'B', 0], ['d', 'A', 4]] as $row) {
			$pdo->prepare('INSERT INTO zaak VALUES (?, ?, ?)')->execute($row);
		}
		$query = $pdo->prepare($statement->sql);
		$query->execute($statement->bindings);

		return $query->fetchAll(PDO::FETCH_COLUMN);
	}

	/**
	 * A scan alone keeps its rule and binding.
	 *
	 * @return void
	 */
	public function testAScanAloneKeepsItsRuleAndBinding(): void {
		$statement = $this->composer()->compose($this->scan());

		$this->assertSame('SELECT * FROM (SELECT * FROM "zaak" WHERE "tenant" = ?) AS "z"', $statement->sql);
		$this->assertSame(['A'], $statement->bindings);
		$this->assertNotContains('secret', $this->rows($statement));
	}

	/**
	 * A sort orders inside the scan rule.
	 *
	 * @return void
	 */
	public function testASortOrdersInsideTheScanRule(): void {
		$plan = new Sort(input: $this->scan(), keys: [[new ColumnRef('z', 'rank'), true]]);

		$this->assertSame(['d', 'c', 'b', 'a'], $this->rows($this->composer()->compose($plan)));
	}

	/**
	 * A slice over a sort pages the visible rows only.
	 *
	 * @return void
	 */
	public function testASliceOverASortPagesTheVisibleRowsOnly(): void {
		$plan = new Slice(
			input: new Sort(input: $this->scan(), keys: [[new ColumnRef('z', 'rank'), false]]),
			bounds: new SliceBounds(offset: 1, limit: 2)
		);

		$statement = $this->composer()->compose($plan);

		$this->assertStringEndsWith(' ORDER BY "z"."rank" ASC LIMIT 2 OFFSET 1', $statement->sql);
		// The row of tenant B (rank 0) would be first; the scan rule keeps it out of the page.
		$this->assertSame(['b', 'c'], $this->rows($statement));
	}

	/**
	 * An offset without a limit still runs.
	 *
	 * @return void
	 */
	public function testAnOffsetWithoutALimitStillRuns(): void {
		$plan = new Slice(
			input: new Sort(input: $this->scan(), keys: [[new ColumnRef('z', 'rank'), false]]),
			bounds: new SliceBounds(offset: 3)
		);

		$this->assertSame(['d'], $this->rows($this->composer()->compose($plan)));
	}

	/**
	 * An empty slice adds nothing.
	 *
	 * @return void
	 */
	public function testAnEmptySliceAddsNothing(): void {
		$statement = $this->composer()->compose(new Slice(input: $this->scan()));

		$this->assertStringNotContainsString('LIMIT', $statement->sql);
	}

	/**
	 * A scan that cannot compile makes the plan uncomposable.
	 *
	 * @return void
	 */
	public function testAScanThatCannotCompileMakesThePlanUncomposable(): void {
		$composer = new PlanComposer(
			compileScan: static fn (Scan $scan): ?CompiledScan => null,
			dialect: new ScanTable(name: 'zaak', platform: 'sqlite')
		);

		$this->assertNull($composer->compose(new Slice(input: $this->scan(), bounds: new SliceBounds(limit: 1))));
	}

	/**
	 * A sort column that is not a plain identifier is refused.
	 *
	 * @return void
	 */
	public function testASortColumnThatIsNotAPlainIdentifierIsRefused(): void {
		$this->expectException(InvalidPlan::class);

		$this->composer()->compose(new Sort(input: $this->scan(), keys: [[new ColumnRef('z', 'rank" DESC; --'), false]]));
	}

	/**
	 * An extend expression not compiled yet is refused.
	 *
	 * @return void
	 */
	public function testAnExtendExpressionNotCompiledYetIsRefused(): void {
		$this->expectException(InvalidPlan::class);

		$this->composer()->compose(new Extend(input: $this->scan(), binding: new Binding(variable: 'x', expression: ['regex' => 'x'])));
	}

	/**
	 * Mysql quotes with backticks.
	 *
	 * @return void
	 */
	public function testMysqlQuotesWithBackticks(): void {
		$composer = new PlanComposer(
			compileScan: static fn (Scan $scan): ?CompiledScan => new CompiledScan(sql: '(SELECT 1) AS `z`'),
			dialect: new ScanTable(name: 'zaak', platform: 'mysql')
		);

		$statement = $composer->compose(new Sort(input: $this->scan(), keys: [[new ColumnRef('z', 'rank'), true]]));

		$this->assertStringEndsWith(' ORDER BY `z`.`rank` DESC', $statement->sql);
	}

	/**
	 * A projection selects only its columns, and Distinct folds equal rows, inside the scan rule.
	 *
	 * @return void
	 */
	public function testAProjectionWithDistinctSelectsOnlyItsColumnsOfVisibleRows(): void {
		$plan = new Slice(
			input: new Distinct(input: new Project(input: $this->scan(), columns: [new ColumnRef('z', 'tenant')])),
			bounds: new SliceBounds(limit: 10)
		);

		$statement = $this->composer()->compose($plan);

		$this->assertStringStartsWith('SELECT DISTINCT "z"."tenant" FROM ', $statement->sql);
		// Four rows of tenant A fold into one; tenant B's row is never seen.
		$this->assertSame(['A'], $this->rows($statement));
	}

	/**
	 * A projected column that is not a plain identifier is refused.
	 *
	 * @return void
	 */
	public function testAProjectedColumnThatIsNotAPlainIdentifierIsRefused(): void {
		$this->expectException(InvalidPlan::class);

		$this->composer()->compose(new Project(input: $this->scan(), columns: [new ColumnRef('z', '*')]));
	}

	/**
	 * A distinct projection sorted by a column it does not select is refused; by one it selects, it runs.
	 *
	 * @return void
	 */
	public function testADistinctProjectionSortsOnlyByItsOwnColumns(): void {
		$sorted = static fn (string $column): Distinct => new Distinct(
			input: new Project(
				input: new Sort(
					input: new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z'),
					keys: [[new ColumnRef('z', $column), false]]
				),
				columns: [new ColumnRef('z', 'tenant')]
			)
		);

		$this->assertSame(['A'], $this->rows($this->composer()->compose($sorted('tenant'))));

		$this->expectException(InvalidPlan::class);
		$this->composer()->compose($sorted('rank'));
	}
}
