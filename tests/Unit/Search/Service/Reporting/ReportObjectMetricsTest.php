<?php

/**
 * Tests that ReportObjectMetrics hands each per-object metric call to its own reader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSum;
use OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

/**
 * ReportObjectMetrics: DATEDIFF, SUMPRODUCT and SUMEXPR calls and SUMEXPR sections.
 */
final class ReportObjectMetricsTest extends TestCase {
	private static function source(): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen']],
			section: []
		);
	}

	public function testADateDiffCallIsAveragedByTheDateReader(): void {
		$dates = $this->createMock(ReportDateDifference::class);
		$dates->expects($this->once())->method('average')
			->with(self::source(), [
				'metric' => ReportMetricExpression::DATEDIFF,
				'filter' => ['status' => 'open'],
				'args'   => ['later' => 'closed', 'earlier' => 'opened', 'unit' => 'days'],
			])
			->willReturn(4.5);
		$products = $this->createMock(ReportFieldProduct::class);
		$products->expects($this->never())->method('sum');

		$metrics = new ReportObjectMetrics($dates, $products);

		self::assertSame(4.5, $metrics->answer(
			source: self::source(),
			call: [
				'metric' => ReportMetricExpression::DATEDIFF,
				'filter' => ['status' => 'open'],
				'args'   => ['later' => 'closed', 'earlier' => 'opened', 'unit' => 'days'],
			]
		));
	}

	public function testASumProductCallIsSummedByTheProductReader(): void {
		$call = ['metric' => ReportMetricExpression::SUMPRODUCT, 'filter' => [], 'args' => ['factors' => ['price', 'amount']]];
		$dates = $this->createMock(ReportDateDifference::class);
		$dates->expects($this->never())->method('average');
		$products = $this->createMock(ReportFieldProduct::class);
		$products->expects($this->once())->method('sum')->with(self::source(), $call)->willReturn(120.0);

		self::assertSame(120.0, (new ReportObjectMetrics($dates, $products))->answer(source: self::source(), call: $call));
	}

	public function testANullAnswerIsPassedOn(): void {
		$dates = $this->createMock(ReportDateDifference::class);
		$dates->method('average')->willReturn(null);

		$metrics = new ReportObjectMetrics($dates, $this->createMock(ReportFieldProduct::class));

		self::assertNull($metrics->answer(
			source: self::source(),
			call: ['metric' => ReportMetricExpression::DATEDIFF, 'filter' => [], 'args' => []]
		));
	}

	public function testASumExprCallIsSummedByTheExpressionReader(): void {
		$call = ['metric' => ReportMetricExpression::SUMEXPR, 'filter' => [], 'args' => ['expression' => 'a * b'], 'period' => null];
		$dates = $this->createMock(ReportDateDifference::class);
		$dates->expects($this->never())->method('average');
		$products = $this->createMock(ReportFieldProduct::class);
		$products->expects($this->never())->method('sum');
		$expressions = $this->createMock(ReportExpressionSum::class);
		$expressions->expects($this->once())->method('sum')->with(self::source(), $call)->willReturn(9.0);

		$metrics = new ReportObjectMetrics($dates, $products, null, $expressions);

		self::assertSame(9.0, $metrics->answer(source: self::source(), call: $call));
	}

	public function testASumExprCallWithoutAnExpressionReaderIsRefused(): void {
		$metrics = new ReportObjectMetrics($this->createMock(ReportDateDifference::class), $this->createMock(ReportFieldProduct::class));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('SUMEXPR is not available here');
		$metrics->answer(source: self::source(), call: ['metric' => ReportMetricExpression::SUMEXPR, 'filter' => [], 'args' => []]);
	}

	public function testATotalSumExprSectionIsOneRowWithTheSum(): void {
		$expressions = $this->createMock(ReportExpressionSum::class);
		$expressions->expects($this->once())->method('grouped')->willReturn(['value' => 42.0]);

		$metrics = new ReportObjectMetrics(
			$this->createMock(ReportDateDifference::class),
			$this->createMock(ReportFieldProduct::class),
			null,
			$expressions
		);

		self::assertSame(
			['groups' => [['key' => 'Kosten', 'value' => 42.0]]],
			$metrics->section(request: [
				'source'  => self::source(),
				'section' => ['type' => 'total', 'title' => 'Kosten', 'expression' => 'price * amount'],
				'filter'  => [],
			])
		);
	}

	public function testASumExprSectionWithoutAnExpressionReaderIsRefused(): void {
		$metrics = new ReportObjectMetrics($this->createMock(ReportDateDifference::class), $this->createMock(ReportFieldProduct::class));

		$this->expectException(InvalidArgumentException::class);
		$metrics->section(request: ['source' => self::source(), 'section' => ['type' => 'total', 'expression' => 'a'], 'filter' => []]);
	}
}
