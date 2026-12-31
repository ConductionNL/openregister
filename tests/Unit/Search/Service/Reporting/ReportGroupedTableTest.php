<?php

/**
 * Tests the declaration and table shape of a pivot or multi-metric grouped section.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportGroupedTableTest extends TestCase {

	public function testAPlainGroupedSectionNeedsNoTable(): void {
		$this->assertFalse(condition: ReportGroupedTable::applies(section: ['groupBy' => 'status']));
	}

	public function testAMetricListNeedsATable(): void {
		$this->assertTrue(condition: ReportGroupedTable::applies(section: ['groupBy' => 'type', 'metrics' => [['metric' => 'count']]]));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusals(): array {
		return [
			'unknown metric'        => [['groupBy' => 'a', 'metrics' => [['metric' => 'median']]], 'MUST be one of'],
			'sum without field'     => [['groupBy' => 'a', 'metrics' => [['metric' => 'sum']]], 'MUST name its `field`'],
			'empty metric list'     => [['groupBy' => 'a', 'metrics' => []], 'non-empty list'],
			'entry is not a map'    => [['groupBy' => 'a', 'metrics' => ['count']], 'MUST be one of'],
			'avg with empty field'  => [['groupBy' => 'a', 'metrics' => [['metric' => 'avg', 'field' => '']]], 'MUST name its `field`'],
			'repeated key'          => [['groupBy' => 'a', 'metrics' => [['metric' => 'count'], ['metric' => 'count']]], 'share the key `count`'],
			'repeated alias'        => [['groupBy' => 'a', 'metrics' => [['metric' => 'sum', 'field' => 'x', 'as' => 'n'], ['metric' => 'avg', 'field' => 'y', 'as' => 'n']]], 'share the key `n`'],
		];
	}

	/**
	 * @param array<string, mixed> $section The section.
	 * @param string               $message Part of the message.
	 */
	#[DataProvider('refusals')]
	public function testAMalformedSectionIsRefused(array $section, string $message): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: $message);

		ReportGroupedTable::metrics(section: $section);
	}

	public function testMetricsKeepTheConfiguredOrderAndNameTheirColumns(): void {
		$metrics = ReportGroupedTable::metrics(section: ['groupBy' => 'channel', 'metrics' => [
			['metric' => 'count', 'label' => 'Cases'],
			['metric' => 'avg', 'field' => 'duration'],
			['metric' => 'sum', 'field' => 'amount', 'as' => 'total'],
		]]);

		$this->assertSame(expected: ['count', 'avg_duration', 'total'], actual: array_column($metrics, 'as'));
		$this->assertSame(expected: ['Cases', 'avg_duration', 'total'], actual: array_column($metrics, 'label'));
	}

	public function testSeveralMetricsPerGroupAreOneRowWithOneColumnPerMetric(): void {
		$section = ['groupBy' => 'channel', 'rowLabel' => 'Channel', 'metrics' => [['metric' => 'count'], ['metric' => 'avg', 'field' => 'duration']]];
		$table = ReportGroupedTable::metricsTable(section: $section, groups: [
			['key' => 'mail', 'values' => ['count' => 4, 'avg_duration' => 2.5]],
			['key' => 'web', 'values' => ['count' => 1]],
		]);

		$this->assertSame(expected: ['Channel', 'count', 'avg_duration'], actual: $table['columns']);
		$this->assertSame(expected: [['mail', 4, 2.5], ['web', 1, null]], actual: $table['rows']);
	}

	public function testACountReadsNoFieldEvenWhenOneIsNamed(): void {
		$metrics = ReportGroupedTable::metrics(section: ['groupBy' => 'a', 'metrics' => [['metric' => 'count', 'field' => 'amount']]]);

		$this->assertSame(expected: [['metric' => 'count', 'field' => null, 'as' => 'count', 'label' => 'count']], actual: $metrics);
	}

	public function testOnlyAGroupedSectionWithMetricsIsAMetricsSection(): void {
		$grouped = new ReportGroupedSection(run: static fn (): array => []);

		$this->assertTrue(condition: $grouped->applies(section: ['groupBy' => 'a', 'metrics' => [['metric' => 'count']]]));
		$this->assertTrue(condition: $grouped->applies(section: ['type' => 'grouped', 'groupBy' => 'a', 'metrics' => [['metric' => 'count']]]));
		$this->assertFalse(condition: $grouped->applies(section: ['type' => 'metric', 'metrics' => [['metric' => 'count']]]));
		$this->assertFalse(condition: $grouped->applies(section: ['groupBy' => 'a']));
	}
}
