<?php

/**
 * ReportGroupedSection: the aggregation query a grouped section sends and the groups and table it answers with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape;
use OCA\OpenRegister\Search\Service\Reporting\ReportDistribution;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedColumns;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricTokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportGroupedSection::class)]
#[UsesClass(ReportGroupedTable::class)]
#[UsesClass(AggregationQuery::class)]
#[UsesClass(AggregationLayout::class)]
#[UsesClass(AggregationQueryRules::class)]
#[UsesClass(AggregationQueryShape::class)]
#[UsesClass(ReportDistribution::class)]
#[UsesClass(ReportGroupedColumns::class)]
#[UsesClass(ReportMetricExpression::class)]
#[UsesClass(ReportMetricTokens::class)]
final class ReportGroupedSectionTest extends TestCase {
	/**
	 * The queries the section sent, in order.
	 *
	 * @var list<AggregationQuery>
	 */
	private array $sent = [];

	/**
	 * A section whose runner answers with the given envelope and records the query.
	 *
	 * @param array<string, mixed> $envelope The runner's answer.
	 */
	private function section(array $envelope): ReportGroupedSection {
		return new ReportGroupedSection(function (AggregationQuery $query) use ($envelope): array {
			$this->sent[] = $query;

			return $envelope;
		});
	}

	public function testItAppliesToAGroupedSectionThatListsMetrics(): void {
		$section = $this->section([]);

		$this->assertTrue($section->applies(['groupBy' => 'status', 'metrics' => [['metric' => 'count']]]));
		$this->assertTrue($section->applies(['type' => 'grouped', 'groupBy' => 'status', 'metrics' => [['metric' => 'count']]]));
	}

	public function testItDoesNotApplyWithoutMetricsOrToAnotherSectionType(): void {
		$section = $this->section([]);

		$this->assertFalse($section->applies(['groupBy' => 'status']));
		$this->assertFalse($section->applies(['type' => 'pivot', 'metrics' => [['metric' => 'count']]]));
	}

	public function testAMalformedMetricListIsRefusedBeforeAnythingIsRead(): void {
		$section = $this->section([]);

		try {
			$section->assertValid(['metrics' => [['metric' => 'median']]]);
			$this->fail('An unknown metric must be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('MUST be one of', $e->getMessage());
		}

		$this->assertSame([], $this->sent, 'validation sends no query');
	}

	public function testAValidMetricListPassesTheCheck(): void {
		$this->section([])->assertValid(['metrics' => [['metric' => 'sum', 'field' => 'amount']]]);

		$this->addToAssertionCount(1);
	}

	public function testASingleMetricIsSentGroupedByTheSectionsFieldWithTheFilter(): void {
		$section = $this->section(['groups' => [['key' => 'open', 'value' => 4]]]);

		$section->data(['groupBy' => 'status', 'metrics' => [['metric' => 'count']]], ['type' => 'case']);

		$this->assertCount(1, $this->sent);
		$query = $this->sent[0];
		$this->assertSame('count', $query->metric);
		$this->assertSame(['type' => 'case'], $query->filter);
		$this->assertSame('status', $query->getGroupByField());
		$this->assertFalse($query->isMultiMetric());
	}

	public function testSeveralMetricsAreAllSentWithTheirKeys(): void {
		$section = $this->section(['groups' => []]);

		$section->data(
			['groupBy' => 'channel', 'metrics' => [['metric' => 'count'], ['metric' => 'sum', 'field' => 'amount', 'as' => 'total']]],
			[]
		);

		$query = $this->sent[0];
		$this->assertTrue($query->isMultiMetric());
		$this->assertSame('count', $query->metric);
		$this->assertSame(['count', 'total'], array_column($query->getMetrics(), 'as'));
		$this->assertSame(['count', 'sum'], array_column($query->getMetrics(), 'metric'));
	}

	public function testTheGroupsCarryTheFirstMetricsValue(): void {
		$section = $this->section(['groups' => [
			['key' => 'post', 'values' => ['count' => 7, 'total' => 90]],
			['key' => 'web', 'values' => ['count' => 3, 'total' => 10]],
		]]);

		$data = $section->data(
			['groupBy' => 'channel', 'metrics' => [['metric' => 'count'], ['metric' => 'sum', 'field' => 'amount', 'as' => 'total']]],
			[]
		);

		$this->assertSame([['key' => 'post', 'value' => 7], ['key' => 'web', 'value' => 3]], $data['groups']);
	}

	public function testAGroupWithAPlainValueKeepsItAndAMissingKeyIsEmpty(): void {
		$section = $this->section(['groups' => [['key' => 'a', 'value' => 5], ['value' => 1], ['key' => 'c']]]);

		$data = $section->data(['groupBy' => 'x', 'metrics' => [['metric' => 'count']]], []);

		$this->assertSame([['key' => 'a', 'value' => 5], ['key' => '', 'value' => 1], ['key' => 'c', 'value' => null]], $data['groups']);
	}

	public function testTheTableHasOneColumnPerMetricAndOneRowPerGroup(): void {
		$section = $this->section(['groups' => [
			['key' => 'post', 'values' => ['count' => 7, 'total' => 90]],
			['key' => 'web', 'values' => ['count' => 3, 'total' => 10]],
		]]);

		$table = $section->data(
			['groupBy' => 'channel', 'metrics' => [
				['metric' => 'count', 'label' => 'Cases'],
				['metric' => 'sum', 'field' => 'amount', 'as' => 'total', 'label' => 'Amount'],
			]],
			[]
		)['table'];

		$this->assertSame(['Cases', 'Amount'], array_slice($table['columns'], 1));
		$this->assertSame([['post', 7, 90], ['web', 3, 10]], $table['rows']);
	}

	public function testASingleMetricSendsItsFieldAndNoMetricList(): void {
		$this->section(['groups' => []])->data(['groupBy' => 'reserve', 'metrics' => [['metric' => 'sum', 'field' => 'amount']]], []);

		$this->assertNull($this->sent[0]->metrics);
		$this->assertSame('sum', $this->sent[0]->metric);
		$this->assertSame('amount', $this->sent[0]->field);
	}

	public function testTheRowLabelHeadsTheTablesFirstColumn(): void {
		$table = $this->section(['groups' => [['key' => 'A', 'value' => 2]]])->data(
			['groupBy' => 'reserve', 'rowLabel' => 'Reserve', 'metrics' => [['metric' => 'count', 'label' => 'Mutations']]],
			[]
		)['table'];

		$this->assertSame(['Reserve', 'Mutations'], $table['columns']);
		$this->assertSame([['A', 2]], $table['rows']);
	}

	public function testAnAnswerWithoutGroupsGivesEmptyGroupsAndNoRows(): void {
		$data = $this->section([])->data(['groupBy' => 'x', 'metrics' => [['metric' => 'count']]], []);

		$this->assertSame([], $data['groups']);
		$this->assertSame([], $data['table']['rows']);
	}

	public function testMalformedMetricsInDataAreRefusedAndNoQueryIsSent(): void {
		$section = $this->section(['groups' => []]);

		$this->expectException(InvalidArgumentException::class);
		try {
			$section->data(['groupBy' => 'x', 'metrics' => []], []);
		} finally {
			$this->assertSame([], $this->sent);
		}
	}

	public function testItAppliesToATotalSectionThatListsMetrics(): void {
		$section = $this->section([]);

		$this->assertTrue($section->applies(['type' => 'total', 'metrics' => [['metric' => 'count']]]));
		$this->assertFalse($section->applies(['type' => 'total']));
	}

	public function testATotalSectionIsOneRowWithAFigurePerMetricAndNoGrouping(): void {
		$section = $this->section(['value' => 12]);

		$data = $section->data(
			['type' => 'total', 'title' => 'Loyalty', 'metrics' => [['metric' => 'count'], ['metric' => 'sum', 'field' => 'points', 'as' => 'points']]],
			['type' => 'member']
		);

		$this->assertCount(2, $this->sent, 'one ungrouped query per metric');
		$this->assertNull($this->sent[0]->getGroupByField());
		$this->assertSame(['type' => 'member'], $this->sent[1]->filter);
		$this->assertSame([['key' => 'Loyalty', 'value' => 12]], $data['groups']);
		$this->assertSame([['Loyalty', 12, 12]], $data['table']['rows']);
		$this->assertSame(1, $data['groupCount']);
	}

	public function testACalculatedColumnOnATotalSectionIsRefused(): void {
		$section = $this->section([]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('needs a grouped section');

		$section->assertValid(['type' => 'total', 'metrics' => [['metric' => 'count'], ['expression' => 'SUM(points) / SUM(weight)', 'as' => 'half']]]);
	}
}
