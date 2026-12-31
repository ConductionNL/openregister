<?php

/**
 * PlanComposer recursive walk tests, run on SQLite.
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

use OCA\OpenRegister\Db\MagicMapper\CompiledScan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\RecursionEdge;
use OCA\OpenRegister\Db\MagicMapper\Plan\RecursionWalk;
use OCA\OpenRegister\Db\MagicMapper\Plan\Recursive;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Union;
use OCA\OpenRegister\Db\MagicMapper\PlanComposer;
use OCA\OpenRegister\Db\MagicMapper\PlanRecursion;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A recursive walk follows a relation up to its depth cap, marks a walk the cap cut short,
 * and reads every step through the edge scan's rules.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.3
 */
#[CoversClass(PlanRecursion::class)]
#[CoversClass(Recursive::class)]
#[CoversClass(RecursionWalk::class)]
#[CoversClass(RecursionEdge::class)]
#[UsesClass(CompiledScan::class)]
#[UsesClass(PlanComposer::class)]
#[UsesClass(ColumnRef::class)]
#[UsesClass(Filter::class)]
#[UsesClass(Project::class)]
#[UsesClass(Scan::class)]
#[UsesClass(ScanTarget::class)]
#[UsesClass(Union::class)]
#[UsesClass(ScanTable::class)]
class PlanComposerRecursionTest extends TestCase {

	/**
	 * A composer whose scans see only tenant A's rows.
	 *
	 * @param string $platform The database platform.
	 *
	 * @return PlanComposer
	 */
	private function composer(string $platform = 'sqlite'): PlanComposer {
		return new PlanComposer(
			compileScan: static fn (Scan $scan): ?CompiledScan => new CompiledScan(
				sql: '(SELECT * FROM "'.$scan->schema.'" WHERE "tenant" = ?) AS "'.$scan->alias.'"',
				bindings: ['A']
			),
			dialect: new ScanTable(name: 'node', platform: $platform)
		);
	}//end composer()

	/**
	 * A chain n1 <- n2 <- ... <- n<length>: each object's parent is the one before it.
	 *
	 * @param int                  $length  The number of objects.
	 * @param array<string,string> $tenants Tenant per object id; A when absent.
	 *
	 * @return PDO
	 */
	private static function chain(int $length, array $tenants = []): PDO {
		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE node (id TEXT, parent TEXT, tenant TEXT)');
		for ($i = 1; $i <= $length; $i++) {
			$parent = null;
			if ($i > 1) {
				$parent = 'n'.($i - 1);
			}

			$pdo->prepare('INSERT INTO node VALUES (?, ?, ?)')->execute(['n'.$i, $parent, ($tenants['n'.$i] ?? 'A')]);
		}

		return $pdo;
	}//end chain()

	/**
	 * The walk from a start up the parent relation.
	 *
	 * @param string $start The start object.
	 * @param int    $cap   The depth cap.
	 *
	 * @return Recursive
	 */
	private static function ancestors(string $start, int $cap = RecursionWalk::DEFAULT_CAP): Recursive {
		return new Recursive(
			edges: new Scan(target: new ScanTarget(register: 'tree', schema: 'node'), alias: 'n'),
			walk: new RecursionWalk(edge: new RecursionEdge(from: 'id', to: 'parent'), start: $start, cap: $cap),
			alias: 'a'
		);
	}//end ancestors()

	/**
	 * The rows of a plan, ordered by depth.
	 *
	 * @param PDO                              $pdo  The database.
	 * @param \OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode $plan The plan.
	 *
	 * @return list<array{0: string, 1: int, 2: int}>
	 */
	private function rows(PDO $pdo, $plan): array {
		$statement = $this->composer()->compose($plan);
		$query     = $pdo->prepare($statement->sql);
		$query->execute($statement->bindings);
		$rows = array_map(
			static fn (array $row): array => [(string) $row[0], (int) $row[1], (int) $row[2]],
			$query->fetchAll(PDO::FETCH_NUM)
		);
		usort($rows, static fn (array $a, array $b): int => $a[1] <=> $b[1]);

		return $rows;
	}//end rows()

	/**
	 * Scenario "Transitive parent": 12 linked objects, cap 8, give 8 ancestors and a truncated result.
	 *
	 * @return void
	 */
	public function testATwelveObjectChainWithCapEightBindsEightAncestorsAndIsTruncated(): void {
		$rows = $this->rows(pdo: self::chain(length: 12), plan: self::ancestors(start: 'n12', cap: 8));

		$this->assertSame(expected: ['n11', 'n10', 'n9', 'n8', 'n7', 'n6', 'n5', 'n4'], actual: array_column($rows, 0));
		$this->assertSame(expected: [1, 2, 3, 4, 5, 6, 7, 8], actual: array_column($rows, 1));
		$this->assertSame(expected: [1], actual: array_values(array_unique(array_column($rows, 2))));
	}//end testATwelveObjectChainWithCapEightBindsEightAncestorsAndIsTruncated()

	/**
	 * A walk that ends before the cap returns every ancestor and is not truncated.
	 *
	 * @return void
	 */
	public function testAWalkThatEndsBeforeTheCapIsNotTruncated(): void {
		$rows = $this->rows(pdo: self::chain(length: 5), plan: self::ancestors(start: 'n5'));

		$this->assertSame(expected: [['n4', 1, 0], ['n3', 2, 0], ['n2', 3, 0], ['n1', 4, 0]], actual: $rows);
	}//end testAWalkThatEndsBeforeTheCapIsNotTruncated()

	/**
	 * A walk that ends exactly at the cap is not truncated.
	 *
	 * @return void
	 */
	public function testAWalkThatEndsExactlyAtTheCapIsNotTruncated(): void {
		$rows = $this->rows(pdo: self::chain(length: 9), plan: self::ancestors(start: 'n9', cap: 8));

		$this->assertCount(expectedCount: 8, haystack: $rows);
		$this->assertSame(expected: [0], actual: array_values(array_unique(array_column($rows, 2))));
	}//end testAWalkThatEndsExactlyAtTheCapIsNotTruncated()

	/**
	 * Every step reads through the edge scan's rules: a hidden object stops the walk there.
	 *
	 * @return void
	 */
	public function testEveryStepReadsThroughTheEdgeScansRules(): void {
		$rows = $this->rows(pdo: self::chain(length: 6, tenants: ['n3' => 'B']), plan: self::ancestors(start: 'n6'));

		$this->assertSame(expected: [['n5', 1, 0], ['n4', 2, 0], ['n3', 3, 0]], actual: $rows, message: 'n3 is reached through n4, but its own parent link is not visible');
	}//end testEveryStepReadsThroughTheEdgeScansRules()

	/**
	 * The nodes above name the walk's columns with its alias.
	 *
	 * @return void
	 */
	public function testTheNodesAboveNameTheWalksColumnsWithItsAlias(): void {
		$plan = new Project(
			input: new Filter(input: self::ancestors(start: 'n12', cap: 8), condition: ['a.node' => 'n9']),
			columns: [new ColumnRef(alias: 'a', column: 'node'), new ColumnRef(alias: 'a', column: 'depth'), new ColumnRef(alias: 'a', column: 'truncated')]
		);

		$this->assertSame(expected: [['n9', 3, 1]], actual: $this->rows(pdo: self::chain(length: 12), plan: $plan));
	}//end testTheNodesAboveNameTheWalksColumnsWithItsAlias()


	/**
	 * A walk over more than one relation column follows either relation at every step.
	 *
	 * @return void
	 */
	public function testAWalkOverTwoRelationColumnsFollowsEither(): void {
		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE node (id TEXT, parent TEXT, owner TEXT, tenant TEXT)');
		foreach ([['c', 'b', null], ['b', null, 'o'], ['o', 'r', null], ['r', null, null]] as [$id, $parent, $owner]) {
			$pdo->prepare('INSERT INTO node VALUES (?, ?, ?, ?)')->execute([$id, $parent, $owner, 'A']);
		}

		$edges = new Union(
			left: new Project(input: new Scan(target: new ScanTarget(register: 'tree', schema: 'node'), alias: 'p'), columns: [new ColumnRef(alias: 'p', column: 'id'), new ColumnRef(alias: 'p', column: 'parent')]),
			right: new Project(input: new Scan(target: new ScanTarget(register: 'tree', schema: 'node'), alias: 'o'), columns: [new ColumnRef(alias: 'o', column: 'id'), new ColumnRef(alias: 'o', column: 'owner')]),
			alias: 'e'
		);
		$walk  = new Recursive(edges: $edges, walk: new RecursionWalk(edge: new RecursionEdge(from: 'id', to: 'parent'), start: 'c'), alias: 'a');

		$this->assertSame(expected: [['b', 1, 0], ['o', 2, 0], ['r', 3, 0]], actual: $this->rows(pdo: $pdo, plan: $walk));
	}//end testAWalkOverTwoRelationColumnsFollowsEither()

	/**
	 * The start is bound, never written into the statement.
	 *
	 * @return void
	 */
	public function testTheStartIsBound(): void {
		$statement = $this->composer()->compose(self::ancestors(start: "n1' OR 1=1 --"));

		$this->assertStringNotContainsString(needle: 'OR 1=1', haystack: $statement->sql);
		$this->assertSame(expected: ['A', "n1' OR 1=1 --", 'A'], actual: $statement->bindings);
		$this->assertStringStartsWith(prefix: 'SELECT * FROM (WITH RECURSIVE "walk"("node", "depth") AS (', string: $statement->sql);
	}//end testTheStartIsBound()

	/**
	 * MySQL gets backtick-quoted identifiers.
	 *
	 * @return void
	 */
	public function testMysqlQuotesWithBackticks(): void {
		$statement = $this->composer(platform: 'mysql')->compose(self::ancestors(start: 'n1'));

		$this->assertStringContainsString(needle: 'WITH RECURSIVE `walk`(`node`, `depth`) AS (', haystack: $statement->sql);
		$this->assertStringContainsString(needle: 'AS `a`', haystack: $statement->sql);
	}//end testMysqlQuotesWithBackticks()

	/**
	 * An injection-shaped edge column is refused.
	 *
	 * @return void
	 */
	public function testAnInjectionShapedEdgeColumnIsRefused(): void {
		$walk = new Recursive(
			edges: new Scan(target: new ScanTarget(register: 'tree', schema: 'node'), alias: 'n'),
			walk: new RecursionWalk(edge: new RecursionEdge(from: 'id', to: 'parent" --'), start: 'n1'),
			alias: 'a'
		);

		$this->expectException(exception: InvalidPlan::class);
		$this->composer()->compose($walk);
	}//end testAnInjectionShapedEdgeColumnIsRefused()

	/**
	 * A cap below one, an empty edge column and an empty alias are refused.
	 *
	 * @return void
	 */
	public function testAnInvalidWalkIsRefused(): void {
		foreach ([
			static fn () => new RecursionWalk(edge: new RecursionEdge(from: 'id', to: 'parent'), start: 'n1', cap: 0),
			static fn () => new RecursionEdge(from: '', to: 'parent'),
			static fn () => new Recursive(edges: self::ancestors(start: 'n1')->edges, walk: self::ancestors(start: 'n1')->walk, alias: ''),
		] as $index => $build) {
			try {
				$build();
				$this->fail(message: 'case '.$index.' was accepted');
			} catch (InvalidPlan) {
				$this->addToAssertionCount(count: 1);
			}
		}
	}//end testAnInvalidWalkIsRefused()
}//end class
