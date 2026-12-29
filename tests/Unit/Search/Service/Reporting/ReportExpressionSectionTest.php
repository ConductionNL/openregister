<?php

/**
 * Tests that a section summing an expression asks the expression sums for its total or its groups.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSum;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ReportExpressionSectionTest extends TestCase {

	private ReportExpressionSum&MockObject $sums;

	/**
	 * The calls the sums were asked, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $calls = [];

	private ReportSectionSource $source;

	protected function setUp(): void {
		$this->sums = $this->createMock(ReportExpressionSum::class);
		$this->source = new ReportSectionSource(template: ['dataSource' => ['register' => 'cases', 'schema' => 'case']], section: []);
	}

	/**
	 * Let the sums answer the given envelope and record each call.
	 *
	 * @param array<string, mixed> $envelope The answer.
	 */
	private function answer(array $envelope): void {
		$this->sums->method('grouped')->willReturnCallback(
			function (ReportSectionSource $source, array $call) use ($envelope): array {
				$this->assertSame($this->source, $source);
				$this->calls[] = $call;
				return $envelope;
			}
		);
	}

	/**
	 * The section's data for a section and filter.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The period-narrowed filter.
	 *
	 * @return array<string, mixed>
	 */
	private function data(array $section, array $filter = []): array {
		return (new ReportExpressionSection($this->sums))->data(
			request: ['source' => $this->source, 'section' => $section, 'filter' => $filter]
		);
	}

	public function testItIsTheSumExprMetric(): void {
		$this->assertSame(ReportMetricExpression::SUMEXPR, ReportExpressionSection::METRIC);
	}

	public function testATotalSectionIsOneGroupNamedAfterItsTitle(): void {
		$this->answer(envelope: ['value' => 12.5]);

		$data = $this->data(section: ['type' => 'total', 'title' => 'Commute', 'expression' => 'km * 2'], filter: ['status' => 'open']);

		$this->assertSame(['groups' => [['key' => 'Commute', 'value' => 12.5]]], $data);
		$this->assertCount(1, $this->calls);
		$this->assertSame(['status' => 'open'], $this->calls[0]['filter']);
		$this->assertSame([], $this->calls[0]['groupBy']);
		$this->assertInstanceOf(ReportObjectExpression::class, $this->calls[0]['args']['expression']);
		$this->assertSame(['km'], $this->calls[0]['args']['expression']->fields());
	}

	public function testATotalWithoutATitleIsCalledTotal(): void {
		$this->answer(envelope: ['value' => 0.0]);

		$data = $this->data(section: ['type' => 'total', 'expression' => 'km']);

		$this->assertSame('Total', $data['groups'][0]['key']);
	}

	public function testAGroupedSectionAsksTheSumsPerGroupOfItsField(): void {
		$this->answer(envelope: ['groups' => [['key' => 'bike', 'value' => 3.0], ['key' => 'car', 'value' => 9.0]]]);

		$data = $this->data(section: ['groupBy' => 'mode', 'expression' => 'km * days'], filter: ['year' => 2026]);

		$this->assertSame([['key' => 'bike', 'value' => 3.0], ['key' => 'car', 'value' => 9.0]], $data['groups']);
		$this->assertSame(['mode'], $this->calls[0]['groupBy']);
		$this->assertSame(['year' => 2026], $this->calls[0]['filter']);
		$this->assertEqualsCanonicalizing(['km', 'days'], $this->calls[0]['args']['expression']->fields());
	}

	public function testListedRowsComeFirstInTheirOrderAndMissingOnesAreZero(): void {
		$this->answer(envelope: ['groups' => [['key' => 'car', 'value' => 9.0], ['key' => 'train', 'value' => 4.0]]]);

		$data = $this->data(section: ['groupBy' => 'mode', 'expression' => 'km', 'rows' => ['bike', 'car']]);

		$this->assertSame(
			[['key' => 'bike', 'value' => 0], ['key' => 'car', 'value' => 9.0], ['key' => 'train', 'value' => 4.0]],
			$data['groups']
		);
	}
}
