<?php

/**
 * PlanComposer union and inline-row tests, run on SQLite.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;
use OCA\OpenRegister\Db\MagicMapper\Plan\Union;
use OCA\OpenRegister\Db\MagicMapper\Plan\Values;
use OCA\OpenRegister\Db\MagicMapper\PlanComposer;
use OCA\OpenRegister\Db\MagicMapper\PlanInlineRows;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each scan compiles to a derived table that keeps tenant A only, as ScanCompiler does with
 * the organisation boundary. A union must not let a row of tenant B in through either side.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanComposer::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanInlineRows::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanUnion::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Union::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Values::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\CompiledScan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Filter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Project::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Scan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Sort::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanTable::class)]
class PlanComposerUnionTest extends TestCase {

	/**
	 * The composer over tenant-A scans.
	 *
	 * @return PlanComposer The composer.
	 */
	private function composer(): PlanComposer {
		return new PlanComposer(
			compileScan: static fn (Scan $scan): ?CompiledScan => new CompiledScan(
				sql: '(SELECT * FROM "'.$scan->schema.'" WHERE "tenant" = ?) AS "'.$scan->alias.'"',
				bindings: ['A']
			),
			dialect: new ScanTable(name: 'zaak', platform: 'sqlite')
		);
	}

	/**
	 * The rows of a composed plan over zaak and besluit rows of two tenants.
	 *
	 * @param PlanNode $plan The plan.
	 *
	 * @return list<list<string|null>> The rows, sorted.
	 */
	private function rows(PlanNode $plan): array {
		$statement = $this->composer()->compose($plan);

		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE zaak (id TEXT, title TEXT, tenant TEXT)');
		$pdo->exec('CREATE TABLE besluit (id TEXT, title TEXT, tenant TEXT)');
		foreach ([['1', 'z1', 'A'], ['2', 'z2-secret', 'B']] as $row) {
			$pdo->prepare('INSERT INTO zaak VALUES (?, ?, ?)')->execute($row);
		}
		foreach ([['3', 'b1', 'A'], ['4', 'b2-secret', 'B']] as $row) {
			$pdo->prepare('INSERT INTO besluit VALUES (?, ?, ?)')->execute($row);
		}
		$query = $pdo->prepare($statement->sql);
		$query->execute($statement->bindings);
		$rows = $query->fetchAll(PDO::FETCH_NUM);
		sort($rows);

		return $rows;
	}

	/**
	 * A projected scan of one schema.
	 *
	 * @param string $schema The schema.
	 * @param string $alias  The scan alias.
	 *
	 * @return Project The projection of its title.
	 */
	private static function titles(string $schema, string $alias): Project {
		return new Project(
			input: new Scan(target: new ScanTarget(register: 'zaken', schema: $schema), alias: $alias),
			columns: [new ColumnRef($alias, 'title')]
		);
	}

	/**
	 * A union appends the visible rows of both sides and nothing of tenant B.
	 *
	 * @return void
	 */
	public function testAUnionAppendsOnlyVisibleRowsOfBothSides(): void {
		$union = new Union(self::titles('zaak', 'z'), self::titles('besluit', 'b'));

		$this->assertSame([['b1'], ['z1']], $this->rows(new Project(input: $union, columns: [new ColumnRef('z', 'title')])));
	}

	/**
	 * The nodes above a union name its columns with its own alias when it has one.
	 *
	 * @return void
	 */
	public function testTheNodesAboveAUnionNameItsColumnsWithItsAlias(): void {
		$union = new Union(self::titles('zaak', 'z'), self::titles('besluit', 'b'), 'u');
		$plan  = new Sort(
			input: new Filter(input: $union, condition: ['u.title' => 'b1']),
			keys: [[new ColumnRef('u', 'title'), false]]
		);

		$this->assertSame([['b1']], $this->rows($plan));
	}

	/**
	 * A union with sides of a different width is refused before it reaches the database.
	 *
	 * @return void
	 */
	public function testAUnionOfDifferentWidthsIsRefused(): void {
		$wide = new Project(
			input: new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 'z'),
			columns: [new ColumnRef('z', 'id'), new ColumnRef('z', 'title')]
		);

		$this->expectException(InvalidPlan::class);
		$this->composer()->compose(new Union($wide, self::titles('besluit', 'b')));
	}

	/**
	 * A union with an alias that is not a plain identifier is refused.
	 *
	 * @return void
	 */
	public function testAnInjectionShapedUnionAliasIsRefused(): void {
		$this->expectException(InvalidPlan::class);
		$this->composer()->compose(new Union(self::titles('zaak', 'z'), self::titles('besluit', 'b'), 'u" --'));
	}

	/**
	 * Inline rows come back as written, with every value bound.
	 *
	 * @return void
	 */
	public function testInlineRowsComeBackBound(): void {
		$values = new Values(['s', 'o'], [['x', "'; DROP TABLE zaak; --"], ['y', null]], 'v');

		$this->assertSame([['x', "'; DROP TABLE zaak; --"], ['y', null]], $this->rows($values));
	}

	/**
	 * Inline rows without rows give no row.
	 *
	 * @return void
	 */
	public function testInlineRowsWithoutRowsGiveNoRow(): void {
		$this->assertSame([], $this->rows(new Values(['s'], [])));
	}

	/**
	 * A union of a scan and inline rows keeps the scan's rule on the scan's side.
	 *
	 * @return void
	 */
	public function testAUnionOfAScanAndInlineRowsKeepsTheScanRule(): void {
		$union = new Union(self::titles('zaak', 'z'), new Values(['title'], [['inline']]));

		$this->assertSame([['inline'], ['z1']], $this->rows($union));
	}

	/**
	 * Inline rows with a variable that is not a plain identifier are refused.
	 *
	 * @return void
	 */
	public function testAnInjectionShapedVariableIsRefused(): void {
		$this->expectException(InvalidPlan::class);
		(new PlanInlineRows(dialect: new ScanTable(name: 'zaak', platform: 'sqlite')))->compile(new Values(['s" FROM x --'], [['1']]));
	}

	/**
	 * Empty aliases are refused when the node is built.
	 *
	 * @return void
	 */
	public function testEmptyAliasesAreRefused(): void {
		$refused = 0;
		foreach ([static fn () => new Values(['s'], [], ''), static fn () => new Union(new Values(['s'], []), new Values(['s'], []), '')] as $build) {
			try {
				$build();
			} catch (InvalidPlan) {
				$refused++;
			}
		}

		$this->assertSame(2, $refused);
	}
}
