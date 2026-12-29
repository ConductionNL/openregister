<?php

/**
 * Tests the queries a multi-metric grouped section sends and the groups and table it answers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection;
use PHPUnit\Framework\TestCase;

final class ReportGroupedSectionTest extends TestCase {

	/**
	 * The queries the section sent, in order.
	 *
	 * @var array<int, AggregationQuery>
	 */
	private array $sent = [];

	/**
	 * A section that answers the given envelope and records every query it was asked.
	 *
	 * @param array<string, mixed> $envelope The runner's answer.
	 *
	 * @return ReportGroupedSection
	 */
	private function section(array $envelope): ReportGroupedSection {
		return new ReportGroupedSection(
			run: function (AggregationQuery $query) use ($envelope): array {
				$this->sent[] = $query;
				return $envelope;
			}
		);
	}

	public function testOneMetricIsSentAsAPlainGroupedQueryOnTheSectionsField(): void {
		$section = ['groupBy' => 'status', 'metrics' => [['metric' => 'count']]];

		$data = $this->section(envelope: ['groups' => [['key' => 'open', 'value' => 3]]])
			->data(section: $section, filter: ['register' => 7]);

		$this->assertCount(1, $this->sent);
		$query = $this->sent[0];
		$this->assertSame('count', $query->metric);
		$this->assertNull($query->field);
		$this->assertSame(['register' => 7], $query->filter);
		$this->assertSame('status', $query->getGroupByField());
		$this->assertFalse($query->isMultiMetric());
		$this->assertSame([['key' => 'open', 'value' => 3]], $data['groups']);
	}

	public function testSeveralMetricsAreSentTogetherWithTheirKeys(): void {
		$section = ['groupBy' => 'channel', 'metrics' => [
			['metric' => 'sum', 'field' => 'amount', 'as' => 'total'],
			['metric' => 'avg', 'field' => 'duration'],
		]];

		$this->section(envelope: ['groups' => []])->data(section: $section, filter: []);

		$query = $this->sent[0];
		$this->assertSame('sum', $query->metric);
		$this->assertSame('amount', $query->field);
		$this->assertTrue($query->isMultiMetric());
		$this->assertSame(
			[
				['metric' => 'sum', 'field' => 'amount', 'as' => 'total'],
				['metric' => 'avg', 'field' => 'duration', 'as' => 'avg_duration'],
			],
			$query->metrics
		);
	}

	public function testGroupsCarryTheFirstMetricsValueAndTheTableEveryMetric(): void {
		$section = ['groupBy' => 'channel', 'rowLabel' => 'Channel', 'metrics' => [
			['metric' => 'count'],
			['metric' => 'avg', 'field' => 'duration'],
		]];
		$envelope = ['groups' => [
			['key' => 'mail', 'values' => ['count' => 4, 'avg_duration' => 2.5]],
			['key' => 'web', 'values' => ['avg_duration' => 1.0]],
			['values' => ['count' => 2]],
		]];

		$data = $this->section(envelope: $envelope)->data(section: $section, filter: []);

		$this->assertSame(
			[
				['key' => 'mail', 'value' => 4],
				['key' => 'web', 'value' => null],
				['key' => '', 'value' => 2],
			],
			$data['groups']
		);
		$this->assertSame(['Channel', 'count', 'avg_duration'], $data['table']['columns']);
		$this->assertSame([['mail', 4, 2.5], ['web', null, 1.0], ['', 2, null]], $data['table']['rows']);
	}

	public function testAPlainValueOnAGroupWinsOverItsValuesMap(): void {
		$section = ['groupBy' => 'type', 'metrics' => [['metric' => 'count']]];

		$data = $this->section(envelope: ['groups' => [['key' => 'a', 'value' => 9, 'values' => ['count' => 1]]]])
			->data(section: $section, filter: []);

		$this->assertSame([['key' => 'a', 'value' => 9]], $data['groups']);
	}

	public function testAnAnswerWithoutGroupsIsAnEmptySection(): void {
		$section = ['groupBy' => 'type', 'metrics' => [['metric' => 'count']]];

		$data = $this->section(envelope: [])->data(section: $section, filter: []);

		$this->assertSame([], $data['groups']);
		$this->assertSame([], $data['table']['rows']);
	}

	public function testAMalformedMetricListIsRefusedBeforeAnythingIsRead(): void {
		$grouped = $this->section(envelope: ['groups' => []]);

		try {
			$grouped->assertValid(section: ['groupBy' => 'a', 'metrics' => [['metric' => 'median']]]);
			$this->fail('A malformed metric list was accepted.');
		} catch (InvalidArgumentException $exception) {
			$this->assertStringContainsString('MUST be one of', $exception->getMessage());
		}

		$this->expectException(InvalidArgumentException::class);
		$grouped->data(section: ['groupBy' => 'a', 'metrics' => []], filter: []);
	}

	public function testAValidMetricListPassesAndSendsNothing(): void {
		$this->section(envelope: [])->assertValid(section: ['groupBy' => 'a', 'metrics' => [['metric' => 'sum', 'field' => 'x']]]);

		$this->assertSame([], $this->sent);
	}
}
