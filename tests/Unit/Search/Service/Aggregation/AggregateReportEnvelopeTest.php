<?php

/**
 * Unit tests for AggregateReportEnvelope: the report rows, the total, the
 * zero-filled time buckets with their labels, and the `having` filter.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
class AggregateReportEnvelopeTest extends TestCase {

	public function testSingleMetricGroupsBecomeRowsNamedByFieldAndMetric(): void {
		$rows = AggregateReportEnvelope::rows(
			groups: [['key' => 'nieuw', 'value' => 30], ['key' => 'afgehandeld', 'value' => 125]],
			layout: [
				'groupFields' => ['status'],
				'metrics' => [['metric' => 'count', 'field' => null]],
			]
		);

		$this->assertSame([['status' => 'nieuw', 'count' => 30], ['status' => 'afgehandeld', 'count' => 125]], $rows);
	}//end testSingleMetricGroupsBecomeRowsNamedByFieldAndMetric()

	public function testMultiMetricValuesAreNamedByTheirMetric(): void {
		$rows = AggregateReportEnvelope::rows(
			groups: [['key' => 'betaald', 'values' => ['count' => 50, 'sum_bedrag' => 125000.0, 'avg_bedrag' => 2500.0]]],
			layout: [
				'groupFields' => ['status'],
				'metrics' => [
				['metric' => 'count', 'field' => null],
				['metric' => 'sum', 'field' => 'bedrag'],
				['metric' => 'avg', 'field' => 'bedrag'],
			],
			]
		);

		$this->assertSame([['status' => 'betaald', 'count' => 50, 'sum' => 125000.0, 'avg' => 2500.0]], $rows);
	}//end testMultiMetricValuesAreNamedByTheirMetric()

	public function testAMetricUsedTwiceKeepsTheRunnerKey(): void {
		$names = AggregateReportEnvelope::metricNames(
			metrics: [['metric' => 'sum', 'field' => 'bedrag'], ['metric' => 'sum', 'field' => 'btw']]
		);

		$this->assertSame(['sum_bedrag' => 'sum_bedrag', 'sum_btw' => 'sum_btw'], $names);
	}//end testAMetricUsedTwiceKeepsTheRunnerKey()

	public function testThePrimaryMetricNameIsTheFirstEntrysColumn(): void {
		$this->assertSame('avg', AggregateReportEnvelope::primaryMetricName(metrics: [['metric' => 'avg', 'field' => 'bedrag'], ['metric' => 'count', 'field' => null]]));
		$this->assertSame('sum_bedrag', AggregateReportEnvelope::primaryMetricName(metrics: [['metric' => 'sum', 'field' => 'bedrag'], ['metric' => 'sum', 'field' => 'btw']]));
		$this->assertSame('', AggregateReportEnvelope::primaryMetricName(metrics: []));
	}//end testThePrimaryMetricNameIsTheFirstEntrysColumn()

	public function testCrossTabKeysAreReadThroughTheSelfColumn(): void {
		$rows = AggregateReportEnvelope::rows(
			groups: [['keys' => ['status' => 'nieuw', '_created' => '2026-01-01'], 'value' => 3]],
			layout: [
				'groupFields' => ['status', '@self.created'],
				'metrics' => [['metric' => 'count', 'field' => null]],
			]
		);

		$this->assertSame([['status' => 'nieuw', '@self.created' => '2026-01-01', 'count' => 3]], $rows);
	}//end testCrossTabKeysAreReadThroughTheSelfColumn()

	public function testTotalSumsTheCountColumn(): void {
		$this->assertSame(
			200,
			AggregateReportEnvelope::total(rows: [['count' => 30], ['count' => 45], ['count' => 125]])
		);
	}//end testTotalSumsTheCountColumn()

	public function testTotalWithoutCountIsTheRowCount(): void {
		$this->assertSame(2, AggregateReportEnvelope::total(rows: [['sum' => 10.5], ['sum' => 4.0]]));
	}//end testTotalWithoutCountIsTheRowCount()

	public function testSelfFieldsMapToTheirColumns(): void {
		$this->assertSame('_created', AggregateReportEnvelope::column(field: '@self.created'));
		$this->assertSame('_updated', AggregateReportEnvelope::column(field: '@self.updated'));
		$this->assertSame('status', AggregateReportEnvelope::column(field: 'status'));
	}//end testSelfFieldsMapToTheirColumns()

	public function testHavingKeepsOnlyTheRowsEveryConditionHoldsFor(): void {
		$having = AggregateReportEnvelope::parseHaving(raw: ['count' => ['gt' => '10', 'lte' => '50']], columns: ['count']);
		$rows = [['status' => 'a', 'count' => 5], ['status' => 'b', 'count' => 30], ['status' => 'c', 'count' => 60], ['status' => 'd', 'count' => null]];

		$this->assertSame([['status' => 'b', 'count' => 30]], AggregateReportEnvelope::applyHaving(rows: $rows, having: $having));
	}//end testHavingKeepsOnlyTheRowsEveryConditionHoldsFor()

	public function testABareHavingValueMeansEquality(): void {
		$this->assertSame(['sum' => ['eq' => 7.0]], AggregateReportEnvelope::parseHaving(raw: ['sum' => '7'], columns: ['sum']));
	}//end testABareHavingValueMeansEquality()

	public function testNoHavingKeepsEveryRow(): void {
		$rows = [['count' => 1]];

		$this->assertSame([], AggregateReportEnvelope::parseHaving(raw: null, columns: ['count']));
		$this->assertSame($rows, AggregateReportEnvelope::applyHaving(rows: $rows, having: []));
	}//end testNoHavingKeepsEveryRow()

	public function testHavingOnAnUnrequestedMetricIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`having` names "sum", which is not one of the metrics (count)');

		AggregateReportEnvelope::parseHaving(raw: ['sum' => ['gt' => 1]], columns: ['count']);
	}//end testHavingOnAnUnrequestedMetricIsRefused()

	public function testAnUnknownHavingOperatorIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`having` operator "like" MUST be one of eq, ne, gt, gte, lt, lte');

		AggregateReportEnvelope::parseHaving(raw: ['count' => ['like' => 1]], columns: ['count']);
	}//end testAnUnknownHavingOperatorIsRefused()

	public function testANonNumericHavingOperandIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`having[count][gt]` MUST be a number');

		AggregateReportEnvelope::parseHaving(raw: ['count' => ['gt' => 'many']], columns: ['count']);
	}//end testANonNumericHavingOperandIsRefused()

	public function testAScalarHavingIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		AggregateReportEnvelope::parseHaving(raw: 'count>10', columns: ['count']);
	}//end testAScalarHavingIsRefused()

	public function testEveryHavingOperatorHoldsWhereItShould(): void {
		$rows = [['status' => 'a', 'count' => 10], ['status' => 'b', 'count' => 30], ['status' => 'c', 'count' => 50], ['status' => 'd', 'count' => 'n/a']];
		$kept = static fn (array $raw): array => array_column(
			AggregateReportEnvelope::applyHaving(rows: $rows, having: AggregateReportEnvelope::parseHaving(raw: ['count' => $raw], columns: ['count'])),
			'status'
		);

		$this->assertSame(['b'], $kept(['eq' => '30']));
		$this->assertSame(['a', 'c'], $kept(['ne' => '30']));
		$this->assertSame(['b', 'c'], $kept(['gte' => '30']));
		$this->assertSame(['a'], $kept(['lt' => '30']));
		$this->assertSame(['a', 'b'], $kept(['lte' => '30']));
		$this->assertSame(['c'], $kept(['gt' => '30']));
	}//end testEveryHavingOperatorHoldsWhereItShould()
}
