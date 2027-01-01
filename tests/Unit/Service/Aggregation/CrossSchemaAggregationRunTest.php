<?php

/**
 * The cross-schema aggregation run reads its spec with its own defaults
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Aggregation\CrossSchemaAggregationRun;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRun;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unlike the intra-schema run, the cross-schema run counts when no metric is
 * declared and lets `where` win over its alias `filter`; the other reads pass
 * through to the parent run.
 *
 * @spec openspec/specs/aggregations-backend-native/spec.md
 */
final class CrossSchemaAggregationRunTest extends TestCase {

	/**
	 * Specs with the metric each run reads: the cross-schema one, then the
	 * intra-schema parent.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function metrics(): array {
		return [
			'nothing declared counts'  => [[], 'count', ''],
			'metric'                   => [['metric' => 'sum'], 'sum', 'sum'],
			'select alias'             => [['select' => 'avg'], 'avg', 'avg'],
			'metric wins over select'  => [['metric' => 'max', 'select' => 'min'], 'max', 'max'],
			'a null metric falls back' => [['metric' => null, 'select' => 'min'], 'min', 'min'],
		];
	}//end metrics()

	/**
	 * The cross-schema metric defaults to `count` where the parent's is empty.
	 *
	 * @param array<string, mixed> $spec     The declared spec.
	 * @param string               $expected The cross-schema metric.
	 * @param string               $parent   The intra-schema metric.
	 *
	 * @return void
	 */
	#[DataProvider('metrics')]
	public function testTheMetricDefaultsToCount(array $spec, string $expected, string $parent): void {
		$run = $this->crossRun($spec);

		$this->assertSame($expected, $run->getMetric());
		$this->assertSame($parent, $run->parent->getMetric());
	}//end testTheMetricDefaultsToCount()

	/**
	 * Specs with the raw clause the run reads.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<mixed>}>
	 */
	public static function clauses(): array {
		return [
			'none'                 => [[], []],
			'where'                => [['where' => ['status' => 'open']], ['status' => 'open']],
			'filter alias'         => [['filter' => ['status' => 'closed']], ['status' => 'closed']],
			'where wins'           => [['where' => ['a' => 1], 'filter' => ['b' => 2]], ['a' => 1]],
			'a scalar is wrapped'  => [['where' => 'status'], ['status']],
		];
	}//end clauses()

	/**
	 * The raw clause is `where`, then `filter`, as an array.
	 *
	 * @param array<string, mixed> $spec     The declared spec.
	 * @param array<mixed>         $expected The raw clause.
	 *
	 * @return void
	 */
	#[DataProvider('clauses')]
	public function testWhereWinsOverFilter(array $spec, array $expected): void {
		$this->assertSame($expected, $this->crossRun($spec)->getRawWhere());
	}//end testWhereWinsOverFilter()

	/**
	 * The `from` reference is text, empty when absent; field, groupBy and
	 * metrics pass through to the parent's reads.
	 *
	 * @return void
	 */
	public function testTheOtherReadsPassThrough(): void {
		$run = $this->crossRun(
			[
				'from'    => 'zaken/zaak',
				'field'   => 'amount',
				'groupBy' => ['status'],
				'metrics' => [['metric' => 'sum', 'field' => 'amount']],
			]
		);

		$this->assertSame('zaken/zaak', $run->getFromRef());
		$this->assertSame('amount', $run->getField());
		$this->assertSame('amount', $run->getStringField());
		$this->assertSame(['status'], $run->getGroupBy());
		$this->assertSame(['status'], $run->getGroupByArg());
		$this->assertSame([['metric' => 'sum', 'field' => 'amount']], $run->getMetrics());

		$bare = $this->crossRun(['field' => ['amount'], 'groupBy' => 'status', 'metrics' => []]);

		$this->assertSame('', $bare->getFromRef());
		$this->assertSame(['amount'], $bare->getField());
		$this->assertNull($bare->getStringField());
		$this->assertNull($bare->getMetrics());
	}//end testTheOtherReadsPassThrough()

	/**
	 * The envelope leads with name, metric, string field, from, the backend
	 * and whether the fallback was truncated, in that order.
	 *
	 * @return void
	 */
	public function testTheEnvelopeLeadsWithTheRunsIdentity(): void {
		$run = $this->crossRun(['from' => 'zaken/zaak', 'field' => 'amount'], 'open-amount');

		$this->assertSame(
			['name' => 'open-amount', 'metric' => 'count', 'field' => 'amount', 'from' => 'zaken/zaak', 'backend' => 'sql', 'truncated' => false],
			$run->envelope('sql')
		);

		$run->truncated = true;

		$this->assertSame(
			['name', 'metric', 'field', 'from', 'backend', 'truncated'],
			array_keys($run->envelope('php'))
		);
		$this->assertSame('php', $run->envelope('php')['backend']);
		$this->assertTrue($run->envelope('php')['truncated']);
	}//end testTheEnvelopeLeadsWithTheRunsIdentity()

	/**
	 * A fresh run keeps what it was built with and starts with no user,
	 * clause, cache key or truncation.
	 *
	 * @return void
	 */
	public function testAFreshRunKeepsItsTarget(): void {
		$schema   = new Schema();
		$register = new Register();
		$parent   = new NamedAggregationRun(new Register(), new Schema(), 'n');
		$run      = new CrossSchemaAggregationRun($parent, ['id' => 7], $schema, $register);

		$this->assertSame($parent, $run->parent);
		$this->assertSame(['id' => 7], $run->parentRow);
		$this->assertSame($schema, $run->targetSchema);
		$this->assertSame($register, $run->targetRegister);
		$this->assertNull($run->userId);
		$this->assertSame([], $run->where);
		$this->assertSame([], $run->cacheKey);
		$this->assertFalse($run->truncated);
	}//end testAFreshRunKeepsItsTarget()

	/**
	 * A cross-schema run over a parent declaring the given spec.
	 *
	 * @param array<string, mixed> $spec The declared spec.
	 * @param string               $name The aggregation's name.
	 *
	 * @return CrossSchemaAggregationRun
	 */
	private function crossRun(array $spec, string $name='agg'): CrossSchemaAggregationRun {
		$parent       = new NamedAggregationRun(new Register(), new Schema(), $name);
		$parent->spec = $spec;

		return new CrossSchemaAggregationRun($parent, [], new Schema(), new Register());
	}//end crossRun()
}//end class
