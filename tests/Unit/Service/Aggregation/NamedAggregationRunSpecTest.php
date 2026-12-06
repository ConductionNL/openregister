<?php

/**
 * Direct tests for NamedAggregationRun's spec readers and envelope().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRun;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Aggregation\NamedAggregationRun
 */
final class NamedAggregationRunSpecTest extends TestCase {

	/**
	 * A run over the given spec.
	 *
	 * @param array<string, mixed> $spec The aggregation spec.
	 *
	 * @return NamedAggregationRun
	 */
	private function run(array $spec): NamedAggregationRun {
		$run       = new NamedAggregationRun(new Register(), new Schema(), 'perStatus');
		$run->spec = $spec;
		return $run;
	}//end run()

	/**
	 * An empty spec reads as empty everywhere.
	 *
	 * @return void
	 */
	public function testAnEmptySpecReadsAsEmpty(): void {
		$run = $this->run([]);

		$this->assertSame('', $run->getMetric());
		$this->assertNull($run->getMetrics());
		$this->assertNull($run->getField());
		$this->assertNull($run->getStringField());
		$this->assertSame([], $run->getFieldNames());
		$this->assertNull($run->getGroupBy());
		$this->assertNull($run->getGroupByArg());
		$this->assertNull($run->getJoin());
		$this->assertNull($run->getJoinArg());
		$this->assertSame([], $run->getDeclaredFilter());
		$this->assertNull($run->getFromSchema());
	}//end testAnEmptySpecReadsAsEmpty()

	/**
	 * metric wins over the older select; select alone still names the metric.
	 *
	 * @return void
	 */
	public function testMetricWinsOverSelect(): void {
		$this->assertSame('sum', $this->run(['metric' => 'sum', 'select' => 'count'])->getMetric());
		$this->assertSame('count', $this->run(['select' => 'count'])->getMetric());
	}//end testMetricWinsOverSelect()

	/**
	 * Only a non-empty metrics array counts as several metrics.
	 *
	 * @return void
	 */
	public function testMetricsMustBeANonEmptyArray(): void {
		$this->assertSame([['metric' => 'count']], $this->run(['metrics' => [['metric' => 'count']]])->getMetrics());
		$this->assertNull($this->run(['metrics' => []])->getMetrics());
		$this->assertNull($this->run(['metrics' => 'count'])->getMetrics());
	}//end testMetricsMustBeANonEmptyArray()

	/**
	 * A text field is the string field; another value is kept raw but has no string form.
	 *
	 * @return void
	 */
	public function testFieldReaders(): void {
		$text = $this->run(['field' => 'bedrag']);
		$this->assertSame('bedrag', $text->getField());
		$this->assertSame('bedrag', $text->getStringField());
		$this->assertSame(['bedrag'], $text->getFieldNames());

		$number = $this->run(['field' => 7]);
		$this->assertSame(7, $number->getField());
		$this->assertNull($number->getStringField());
		$this->assertSame(['7'], $number->getFieldNames());
	}//end testFieldReaders()

	/**
	 * groupBy and join are kept raw, and given as an argument only when they are arrays.
	 *
	 * @return void
	 */
	public function testGroupByAndJoinArgumentsAreArraysOnly(): void {
		$listed = $this->run(['groupBy' => ['status'], 'join' => ['schema' => 'klant']]);
		$this->assertSame(['status'], $listed->getGroupByArg());
		$this->assertSame(['schema' => 'klant'], $listed->getJoinArg());

		$text = $this->run(['groupBy' => 'status', 'join' => 'klant']);
		$this->assertSame('status', $text->getGroupBy());
		$this->assertNull($text->getGroupByArg());
		$this->assertSame('klant', $text->getJoin());
		$this->assertNull($text->getJoinArg());
	}//end testGroupByAndJoinArgumentsAreArraysOnly()

	/**
	 * filter wins over where; a scalar filter is cast to an array.
	 *
	 * @return void
	 */
	public function testDeclaredFilterPrefersFilterOverWhere(): void {
		$this->assertSame(['status' => 'open'], $this->run(['filter' => ['status' => 'open'], 'where' => ['x' => 1]])->getDeclaredFilter());
		$this->assertSame(['x' => 1], $this->run(['where' => ['x' => 1]])->getDeclaredFilter());
		$this->assertSame(['open'], $this->run(['filter' => 'open'])->getDeclaredFilter());
	}//end testDeclaredFilterPrefersFilterOverWhere()

	/**
	 * from names another schema only as non-empty text.
	 *
	 * @return void
	 */
	public function testFromSchemaIsNonEmptyTextOnly(): void {
		$this->assertSame('klant', $this->run(['from' => 'klant'])->getFromSchema());
		$this->assertNull($this->run(['from' => ''])->getFromSchema());
		$this->assertNull($this->run(['from' => 12])->getFromSchema());
	}//end testFromSchemaIsNonEmptyTextOnly()

	/**
	 * The envelope names the run, its metric, its string field, the backend and truncation.
	 *
	 * @return void
	 */
	public function testEnvelope(): void {
		$run            = $this->run(['select' => 'avg', 'field' => ['nested']]);
		$run->truncated = true;

		$this->assertSame(
			['name' => 'perStatus', 'metric' => 'avg', 'field' => null, 'backend' => 'sql', 'truncated' => true],
			$run->envelope('sql')
		);
	}//end testEnvelope()
}//end class
