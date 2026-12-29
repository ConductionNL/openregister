<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportGroupedSection directly: it applies only to a grouped section that
 * lists metrics, refuses a malformed metric list before anything is read,
 * sends one grouped query (with every metric when there is more than one),
 * and answers with the first metric's groups and the metrics table.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable
 * @uses   \OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery
 * @uses   \OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout
 */
final class ReportGroupedSectionTest extends TestCase {

	/** @var list<AggregationQuery> */
	private array $sent = [];

	private function section(array $answer): ReportGroupedSection {
		$this->sent = [];

		return new ReportGroupedSection(function (AggregationQuery $query) use ($answer): array {
			$this->sent[] = $query;
			return $answer;
		});
	}

	public function testItAppliesOnlyToAGroupedSectionThatListsMetrics(): void {
		$section = $this->section([]);

		$this->assertTrue($section->applies(['groupBy' => 'owner', 'metrics' => [['metric' => 'count']]]));
		$this->assertTrue($section->applies(['type' => 'grouped', 'metrics' => [['metric' => 'count']]]));
		$this->assertFalse($section->applies(['type' => 'grouped', 'groupBy' => 'owner']));
		$this->assertFalse($section->applies(['type' => 'series', 'metrics' => [['metric' => 'count']]]));
	}

	public function testAMalformedMetricListIsRefusedBeforeAnythingIsRead(): void {
		$section = $this->section([]);
		foreach ([['metrics' => []], ['metrics' => [['metric' => 'median']]], ['metrics' => [['metric' => 'sum']]]] as $malformed) {
			try {
				$section->assertValid($malformed);
				$this->fail('a malformed metric list was accepted: ' . json_encode($malformed));
			} catch (InvalidArgumentException $refused) {
				$this->assertNotSame('', $refused->getMessage());
			}
		}

		$this->assertSame([], $this->sent);
	}

	public function testOneMetricSendsOneGroupedQueryWithoutAMetricList(): void {
		$section = ['groupBy' => 'owner', 'metrics' => [['metric' => 'count', 'label' => 'Leads']]];
		$data    = $this->section(['groups' => [['key' => 'anna', 'value' => 4], ['key' => 'bram', 'value' => 1]]])
			->data($section, ['status' => 'open']);

		$this->assertCount(1, $this->sent);
		$this->assertSame('count', $this->sent[0]->metric);
		$this->assertNull($this->sent[0]->field);
		$this->assertSame(['status' => 'open'], $this->sent[0]->filter);
		$this->assertSame(['field' => 'owner'], $this->sent[0]->groupBy);
		$this->assertNull($this->sent[0]->metrics);

		$this->assertSame([['key' => 'anna', 'value' => 4], ['key' => 'bram', 'value' => 1]], $data['groups']);
		$this->assertSame(['owner', 'Leads'], $data['table']['columns']);
		$this->assertSame([['anna', 4], ['bram', 1]], $data['table']['rows']);
	}

	public function testSeveralMetricsGoInOneQueryAndTheGroupsCarryTheFirst(): void {
		$section = [
			'groupBy'  => 'owner',
			'rowLabel' => 'Owner',
			'metrics'  => [['metric' => 'sum', 'field' => 'amount', 'label' => 'Total'], ['metric' => 'count', 'as' => 'n']],
		];
		$answer  = ['groups' => [['key' => 'anna', 'values' => ['sum_amount' => 900, 'n' => 3]], ['key' => 'bram', 'values' => ['n' => 1]]]];
		$data    = $this->section($answer)->data($section, []);

		$this->assertCount(1, $this->sent);
		$this->assertSame('sum', $this->sent[0]->metric);
		$this->assertSame('amount', $this->sent[0]->field);
		$this->assertSame(
			[['metric' => 'sum', 'field' => 'amount', 'as' => 'sum_amount'], ['metric' => 'count', 'field' => null, 'as' => 'n']],
			$this->sent[0]->metrics
		);

		$this->assertSame([['key' => 'anna', 'value' => 900], ['key' => 'bram', 'value' => null]], $data['groups']);
		$this->assertSame(['Owner', 'Total', 'n'], $data['table']['columns']);
		$this->assertSame([['anna', 900, 3], ['bram', null, 1]], $data['table']['rows']);
	}

	public function testAnAnswerWithoutGroupsIsAnEmptySection(): void {
		$data = $this->section([])->data(['groupBy' => 'owner', 'metrics' => [['metric' => 'count']]], []);

		$this->assertSame([], $data['groups']);
		$this->assertSame([], $data['table']['rows']);
	}
}//end class
