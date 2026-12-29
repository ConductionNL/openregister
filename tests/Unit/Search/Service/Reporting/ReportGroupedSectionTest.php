<?php

/**
 * Tests for ReportGroupedSection: a grouped section with several metrics per group.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportGroupedSection::class)]
#[UsesClass(ReportGroupedTable::class)]
#[UsesClass(AggregationQuery::class)]
#[UsesClass(AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
class ReportGroupedSectionTest extends TestCase {

	/**
	 * The queries the section sent.
	 *
	 * @var array<int, AggregationQuery>
	 */
	private array $queries = [];

	/**
	 * A section whose runner answers the given groups and records each query.
	 *
	 * @param array<int, array<string, mixed>> $groups The runner's groups.
	 *
	 * @return ReportGroupedSection
	 */
	private function section(array $groups): ReportGroupedSection {
		return new ReportGroupedSection(
			function (AggregationQuery $query) use ($groups): array {
				$this->queries[] = $query;
				return ['groups' => $groups];
			}
		);
	}//end section()

	public function testItAppliesOnlyToAGroupedSectionThatListsMetrics(): void {
		$section = $this->section([]);

		$this->assertTrue($section->applies(['groupBy' => 'reserve', 'metrics' => [['metric' => 'count']]]));
		$this->assertFalse($section->applies(['type' => 'total', 'metrics' => [['metric' => 'count']]]));
		$this->assertFalse($section->applies(['groupBy' => 'reserve']));
	}//end testItAppliesOnlyToAGroupedSectionThatListsMetrics()

	public function testSeveralMetricsGoInOneQueryAndComeBackAsATable(): void {
		$groups = [
			['key' => 'A', 'values' => ['count' => 2, 'total' => 150]],
			['key' => 'B', 'values' => ['count' => 1, 'total' => 40]],
		];
		$config = [
			'groupBy'  => 'reserve',
			'rowLabel' => 'Reserve',
			'metrics'  => [
				['metric' => 'count', 'as' => 'count', 'label' => 'Mutations'],
				['metric' => 'sum', 'field' => 'amount', 'as' => 'total', 'label' => 'Total'],
			],
		];

		$data = $this->section($groups)->data($config, ['status' => 'open']);

		$this->assertCount(1, $this->queries, 'All metrics travel in one query.');
		$query = $this->queries[0];
		$this->assertSame('count', $query->metric);
		$this->assertSame(['status' => 'open'], $query->filter);
		$this->assertSame(['field' => 'reserve'], $query->groupBy);
		$this->assertSame(['count', 'total'], array_column($query->metrics ?? [], 'as'));
		$this->assertSame([['key' => 'A', 'value' => 2], ['key' => 'B', 'value' => 1]], $data['groups'], 'The groups show the first metric.');
		$this->assertSame(['Reserve', 'Mutations', 'Total'], $data['table']['columns']);
		$this->assertSame([['A', 2, 150], ['B', 1, 40]], $data['table']['rows']);
	}//end testSeveralMetricsGoInOneQueryAndComeBackAsATable()

	public function testASingleMetricSendsNoMetricList(): void {
		$data = $this->section([['key' => 'A', 'value' => 300]])->data(
			['groupBy' => 'reserve', 'metrics' => [['metric' => 'sum', 'field' => 'amount']]],
			[]
		);

		$this->assertNull($this->queries[0]->metrics);
		$this->assertSame('sum', $this->queries[0]->metric);
		$this->assertSame('amount', $this->queries[0]->field);
		$this->assertSame([['key' => 'A', 'value' => 300]], $data['groups']);
	}//end testASingleMetricSendsNoMetricList()

	public function testAMalformedMetricListIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->section([])->assertValid(['groupBy' => 'reserve', 'metrics' => []]);
	}//end testAMalformedMetricListIsRefused()
}//end class
