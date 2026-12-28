<?php

/**
 * PlanFilterCompiler tests: a Filter's flat condition as a bound WHERE clause, run on SQLite.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\PlanComposer;
use OCA\OpenRegister\Db\MagicMapper\PlanFilterCompiler;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * The filter is applied over the derived table, so it narrows only what the scan rules already let through.
 */
class PlanFilterCompilerTest extends TestCase {

	/**
	 * A filter over the zaak scan under alias z.
	 *
	 * @param array<string, mixed> $condition The condition.
	 *
	 * @return Filter The filter.
	 */
	private function filter(array $condition): Filter {
		return new Filter(input: new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z'), condition: $condition);
	}

	/**
	 * The titles the composed plan returns from rows of two tenants, the scan keeping tenant A only.
	 *
	 * @param array<string, mixed> $condition The filter condition.
	 *
	 * @return list<string> The titles, sorted.
	 */
	private function titles(array $condition): array {
		$composer  = new PlanComposer(
			compileScan: static fn (Scan $scan): ?CompiledScan => new CompiledScan(sql: '(SELECT * FROM "zaak" WHERE "tenant" = ?) AS "z"', bindings: ['A']),
			dialect: new ScanTable(name: 'zaak', platform: 'sqlite')
		);
		$statement = $composer->compose($this->filter($condition));

		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE zaak (title TEXT, tenant TEXT, rank INTEGER, closed TEXT)');
		foreach ([['a', 'A', 1, null], ['b', 'A', 2, 'x'], ['c', 'A', 3, null], ['secret', 'B', 2, null]] as $row) {
			$pdo->prepare('INSERT INTO zaak VALUES (?, ?, ?, ?)')->execute($row);
		}
		$query = $pdo->prepare($statement->sql);
		$query->execute($statement->bindings);
		$titles = $query->fetchAll(PDO::FETCH_COLUMN);
		sort($titles);

		return $titles;
	}

	/**
	 * An equality binds its value and never reaches a row the scan refuses.
	 *
	 * @return void
	 */
	public function testAnEqualityStaysInsideTheScanRule(): void {
		$this->assertSame(['b'], $this->titles(['z.rank' => 2]));
	}

	/**
	 * A list is IN, null is IS NULL, and the conditions are joined by AND.
	 *
	 * @return void
	 */
	public function testAListAndANullCombine(): void {
		$this->assertSame(['a', 'c'], $this->titles(['z.rank' => [1, 3], 'z.closed' => null]));
	}

	/**
	 * Comparison operators bind their operands.
	 *
	 * @return void
	 */
	public function testComparisonOperators(): void {
		$this->assertSame(['b', 'c'], $this->titles(['z.rank' => ['gte' => 2, 'lt' => 4]]));
		$this->assertSame(['a', 'c'], $this->titles(['z.rank' => ['ne' => 2]]));
	}

	/**
	 * The SQL holds placeholders only; the values are bindings after the scan's own.
	 *
	 * @return void
	 */
	public function testValuesAreBoundNeverWritten(): void {
		$where = (new PlanFilterCompiler(dialect: new ScanTable(name: 'zaak', platform: 'sqlite')))->where($this->filter(['z.title' => "x' OR 1=1 --"]));

		$this->assertSame(' WHERE "z"."title" = ?', $where->sql);
		$this->assertSame(["x' OR 1=1 --"], $where->bindings);
	}

	/**
	 * A key that is not alias.column with plain identifiers is refused.
	 *
	 * @return void
	 */
	public function testAKeyThatIsNotAliasDotColumnIsRefused(): void {
		$this->expectException(InvalidPlan::class);

		(new PlanFilterCompiler(dialect: new ScanTable(name: 'zaak', platform: 'sqlite')))->where($this->filter(['rank' => 1]));
	}

	/**
	 * An operator not compiled yet is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownOperatorIsRefused(): void {
		$this->expectException(InvalidPlan::class);

		(new PlanFilterCompiler(dialect: new ScanTable(name: 'zaak', platform: 'sqlite')))->where($this->filter(['z.title' => ['like' => 'a%']]));
	}

	/**
	 * A value that is not a scalar is refused.
	 *
	 * @return void
	 */
	public function testANestedValueIsRefused(): void {
		$this->expectException(InvalidPlan::class);

		(new PlanFilterCompiler(dialect: new ScanTable(name: 'zaak', platform: 'sqlite')))->where($this->filter(['z.rank' => [[1]]]));
	}
}
