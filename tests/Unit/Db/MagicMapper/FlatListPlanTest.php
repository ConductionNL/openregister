<?php

/**
 * A flat list query of one table compiles to a one-scan plan; anything else stays on the list path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\CompiledScan;
use OCA\OpenRegister\Db\MagicMapper\FlatListPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;
use OCA\OpenRegister\Db\MagicMapper\PlanComposer;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FlatListPlanTest extends TestCase {

	/**
	 * The plan of a query on register 27, schema 42.
	 *
	 * @param array<string, mixed> $query The query.
	 *
	 * @return MagicQueryPlan|null
	 */
	private function plan(array $query): ?MagicQueryPlan {
		return (new FlatListPlan(query: $query))->forTable(target: new ScanTarget(register: '27', schema: '42'));
	}//end plan()

	/**
	 * The SQL the plan composes to over a stand-in scan.
	 *
	 * @param MagicQueryPlan $plan The plan.
	 *
	 * @return string
	 */
	private function sql(MagicQueryPlan $plan): string {
		$composer = new PlanComposer(
			compileScan: static fn (Scan $scan): CompiledScan => new CompiledScan(sql: '(SCAN) AS "'.$scan->alias.'"', bindings: []),
			dialect: new ScanTable(name: '', platform: 'postgres')
		);

		return $composer->compose(plan: $plan->root)->sql;
	}//end sql()

	public function testAPlainListIsOneScanOrderedByIdWithoutAWindow(): void {
		$plan = $this->plan(['_rbac' => true, '_multitenancy' => true]);

		$this->assertNotNull($plan);
		$scans = $plan->scans();
		$this->assertCount(1, $scans);
		$this->assertSame('27', $scans[0]->register);
		$this->assertSame('42', $scans[0]->schema);
		$this->assertSame('t', $scans[0]->alias);

		$this->assertInstanceOf(Slice::class, $plan->root);
		$this->assertSame(0, $plan->root->offset);
		$this->assertNull($plan->root->limit);
		$this->assertInstanceOf(Sort::class, $plan->root->input);
		$this->assertSame('t._id', $plan->root->input->keys[0][0]->name());
		$this->assertFalse($plan->root->input->keys[0][1], 'the list path orders by _id ascending');

		$this->assertSame('SELECT * FROM (SCAN) AS "t" ORDER BY "t"."_id" ASC', $this->sql($plan));
	}//end testAPlainListIsOneScanOrderedByIdWithoutAWindow()

	public function testALimitAndAnOffsetBecomeTheWindow(): void {
		$plan = $this->plan(['_limit' => 20, '_offset' => 40]);

		$this->assertSame(20, $plan->root->limit);
		$this->assertSame(40, $plan->root->offset);
		$this->assertStringEndsWith('ORDER BY "t"."_id" ASC LIMIT 20 OFFSET 40', $this->sql($plan));
	}//end testALimitAndAnOffsetBecomeTheWindow()

	public function testAPageStartsAfterThePagesBeforeIt(): void {
		$plan = $this->plan(['_limit' => '25', '_page' => '3']);

		$this->assertSame(25, $plan->root->limit);
		$this->assertSame(50, $plan->root->offset);
	}//end testAPageStartsAfterThePagesBeforeIt()

	public function testAnOffsetWinsOverAPage(): void {
		$plan = $this->plan(['_limit' => 10, '_offset' => 5, '_page' => 4]);

		$this->assertSame(5, $plan->root->offset);
	}//end testAnOffsetWinsOverAPage()

	public function testANegativeOffsetOrPageStartsAtTheFirstRow(): void {
		$this->assertSame(0, $this->plan(['_limit' => 10, '_offset' => -1])->root->offset);
		$this->assertSame(0, $this->plan(['_limit' => 10, '_page' => 0])->root->offset);
	}//end testANegativeOffsetOrPageStartsAtTheFirstRow()

	public function testAPageWithoutALimitHasNoOffset(): void {
		$this->assertSame(0, $this->plan(['_page' => 3])->root->offset);
	}//end testAPageWithoutALimitHasNoOffset()

	public function testTheTargetAndRenderingKeysKeepAQueryFlat(): void {
		$query = [
			'register'      => '27',
			'_schema'       => '42',
			'@self'         => ['register' => '27', 'schema' => '42'],
			'_extend'       => ['owner'],
			'_fields'       => ['name'],
			'_unset'        => ['secret'],
			'_rbac'         => true,
			'_multitenancy' => true,
		];

		$this->assertNotNull($this->plan($query));
	}//end testTheTargetAndRenderingKeysKeepAQueryFlat()

	/**
	 * Queries the list path still answers.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function notFlat(): array {
		return [
			'a property filter'          => [['name' => 'Jan']],
			'an order'                   => [['_order' => ['name' => 'ASC']]],
			'a search term'              => [['_search' => 'jan']],
			'a count'                    => [['_count' => true]],
			'a lens'                     => [['_recentViews' => ['u-1' => '2026-12-01']]],
			'deleted objects'            => [['_includeDeleted' => true]],
			'a metadata filter on @self' => [['@self' => ['register' => '27', 'owner' => 'jan']]],
			'reading without RBAC'       => [['_rbac' => false]],
			'reading across tenants'     => [['_multitenancy' => false]],
			'a scope flag as a string'   => [['_rbac' => 'true']],
		];
	}//end notFlat()

	#[DataProvider('notFlat')]
	public function testAnyOtherKeyLeavesTheQueryToTheListPath(array $query): void {
		$this->assertNull($this->plan($query));
	}//end testAnyOtherKeyLeavesTheQueryToTheListPath()
}//end class
