<?php

/**
 * ReportPivotSection unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportPivotSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

/**
 * A pivot section asks for its row totals, column totals and cells as three grouped runs, and lays them out.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportPivotSectionTest extends TestCase {

	/**
	 * The queries the section ran, in order.
	 *
	 * @var array<int, AggregationQuery>
	 */
	private array $queries = [];

	/**
	 * A section over a fake aggregation run that answers per grouping.
	 *
	 * @param array<string, array> $answers The groups to answer, keyed by the grouped field(s) joined with '+'.
	 *
	 * @return ReportPivotSection
	 */
	private function section(array $answers): ReportPivotSection {
		$source = new ReportSectionSource(['dataSource' => ['register' => 'r', 'schema' => 's']], []);
		$run    = function (ReportSectionSource $seen, AggregationQuery $query) use ($source, $answers): array {
			$this->assertSame($source, $seen);
			$this->queries[] = $query;
			$groupBy         = (array) $query->groupBy;
			$key             = (string) ($groupBy['field'] ?? implode('+', (array) ($groupBy['fields'] ?? [])));

			return ['groups' => ($answers[$key] ?? [])];
		};

		return new ReportPivotSection($source, \Closure::fromCallable($run));
	}//end section()

	/**
	 * Rows, columns, cells and both totals come from their own run; listed rows come first, empty ones as zero, and an entry that is no group is skipped.
	 *
	 * @return void
	 */
	public function testThePivotIsBuiltFromThreeGroupedRuns(): void {
		$section = $this->section(
			[
				'status'          => [['key' => 'open', 'value' => 3], ['key' => 'closed', 'value' => 2], 'noise'],
				'team'            => [['key' => 'A', 'value' => 4], ['key' => 'B', 'value' => 1]],
				'status+team'     => [
					['keys' => ['status' => 'open', 'team' => 'A'], 'value' => 3],
					['keys' => ['status' => 'closed', 'team' => 'B'], 'value' => 1],
					['keys' => ['status' => 'closed']],
					'not a group',
				],
			]
		);

		$data = $section->data(['groupBy' => 'status', 'columnBy' => 'team', 'rows' => ['new', 'closed']], ['year' => 2026]);

		$this->assertSame(['new', 'closed', 'open'], $data['pivot']['rows']);
		$this->assertSame(['A', 'B'], $data['pivot']['columns']);
		$this->assertSame(
			[
				['row' => 'open', 'column' => 'A', 'value' => 3],
				['row' => 'closed', 'column' => 'B', 'value' => 1],
				['row' => 'closed', 'column' => '', 'value' => 0],
			],
			$data['pivot']['cells']
		);
		$this->assertSame([['key' => 'new', 'value' => 0], ['key' => 'closed', 'value' => 2], ['key' => 'open', 'value' => 3]], $data['groups']);
		$this->assertSame($data['groups'], $data['pivot']['rowTotals']);
		$this->assertSame([['key' => 'A', 'value' => 4], ['key' => 'B', 'value' => 1]], $data['pivot']['columnTotals']);
		$this->assertIsArray($data['table']);

		$this->assertCount(3, $this->queries);
		foreach ($this->queries as $query) {
			$this->assertSame(['year' => 2026], $query->filter);
			$this->assertSame(AggregationQuery::METRIC_COUNT, $query->metric);
			$this->assertNull($query->field);
		}

		$this->assertSame(['fields' => ['status', 'team']], $this->queries[2]->groupBy);
	}//end testThePivotIsBuiltFromThreeGroupedRuns()

	/**
	 * A metric other than count takes the section's field; a count never does.
	 *
	 * @return void
	 */
	public function testAMetricOtherThanCountTakesTheField(): void {
		$this->section([])->data(['groupBy' => 'status', 'columnBy' => 'team', 'metric' => 'sum', 'field' => 'amount'], []);
		$this->section([])->data(['groupBy' => 'status', 'columnBy' => 'team', 'metric' => 'count', 'field' => 'amount'], []);

		$this->assertSame('sum', $this->queries[0]->metric);
		$this->assertSame('amount', $this->queries[0]->field);
		$this->assertSame('count', $this->queries[3]->metric);
		$this->assertNull($this->queries[3]->field);
	}//end testAMetricOtherThanCountTakesTheField()

	/**
	 * A run without groups gives an empty pivot.
	 *
	 * @return void
	 */
	public function testARunWithoutGroupsGivesAnEmptyPivot(): void {
		$data = $this->section([])->data(['groupBy' => 'status', 'columnBy' => 'team'], []);

		$this->assertSame([], $data['pivot']['rows']);
		$this->assertSame([], $data['pivot']['columns']);
		$this->assertSame([], $data['pivot']['cells']);
		$this->assertSame([], $data['groups']);
	}//end testARunWithoutGroupsGivesAnEmptyPivot()
}//end class
