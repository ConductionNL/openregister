<?php

/**
 * ReportRelationAggregates: the pure row helpers of the relation reader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-relation-path-filters/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationAggregates;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationRowFilter;
use PHPUnit\Framework\TestCase;

final class ReportRelationAggregatesTest extends TestCase {
	public function testARowAddsOneToACountAndItsNumberToAFieldMetric(): void {
		$this->assertSame([1], ReportRelationAggregates::valueOf(row: ['amount' => 'x'], field: null));
		$this->assertSame([12.5], ReportRelationAggregates::valueOf(row: ['amount' => 12.5], field: 'amount'));
		$this->assertSame([], ReportRelationAggregates::valueOf(row: ['amount' => '12.5'], field: 'amount'));
		$this->assertSame([], ReportRelationAggregates::valueOf(row: [], field: 'amount'));
	}

	public function testEachMetricOverItsValues(): void {
		$values = [4, 1, 7];

		$this->assertSame(12, ReportRelationAggregates::aggregate(metric: 'sum', values: $values));
		$this->assertSame(12, ReportRelationAggregates::aggregate(metric: 'count', values: $values));
		$this->assertSame(4.0, ReportRelationAggregates::aggregate(metric: 'avg', values: $values));
		$this->assertSame(1, ReportRelationAggregates::aggregate(metric: 'min', values: $values));
		$this->assertSame(7, ReportRelationAggregates::aggregate(metric: 'max', values: $values));
		$this->assertSame(0, ReportRelationAggregates::aggregate(metric: 'sum', values: []));
		$this->assertNull(ReportRelationAggregates::aggregate(metric: 'avg', values: []));
		$this->assertSame(['a' => 3, 'b' => 0], ReportRelationAggregates::aggregated(metric: 'sum', values: ['a' => [1, 2], 'b' => []]));
	}

	public function testGroupsAreSortedByKeyWithUnknownLast(): void {
		$sorted = ReportRelationAggregates::sorted(counts: ['unknown' => 1, 'b' => 2, 'a' => 3]);

		$this->assertSame([['key' => 'a', 'value' => 3], ['key' => 'b', 'value' => 2], ['key' => 'unknown', 'value' => 1]], $sorted);
	}

	public function testAGroupKeyIsTheValueAsTextAndUnknownWithoutOne(): void {
		$this->assertSame('Sales', ReportRelationAggregates::groupKey(value: 'Sales'));
		$this->assertSame('unknown', ReportRelationAggregates::groupKey(value: null));
		$this->assertSame('unknown', ReportRelationAggregates::groupKey(value: ''));
	}

	public function testAFieldMetricNeedsAPlainFieldOfItsOwnObjects(): void {
		$this->assertNull(ReportRelationAggregates::metricField(metric: 'count', section: []));
		$this->assertSame('amount', ReportRelationAggregates::metricField(metric: 'sum', section: ['field' => 'amount']));
		$this->assertFalse(ReportRelationAggregates::isPlainField(field: 'account.amount'));

		$this->expectException(InvalidArgumentException::class);
		ReportRelationAggregates::metricField(metric: 'sum', section: ['field' => 'account.amount']);
	}

	public function testTheRelationFilterOfACallIsTakenOnlyWhenBothPartsAreThere(): void {
		$rows = ReportRelationRowFilter::split(filter: ['transaction.status' => 'settled'], dateField: '@self.created');
		$period = new ReportPeriod(from: '2026-03-01', to: '2026-03-31');

		$this->assertSame(['rows' => $rows, 'period' => $period], ReportRelationAggregates::relationFilter(call: ['rows' => $rows, 'period' => $period]));
		$this->assertSame([], ReportRelationAggregates::relationFilter(call: ['rows' => $rows]));
		$this->assertSame([], ReportRelationAggregates::relationFilter(call: []));
	}
}
