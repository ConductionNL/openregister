<?php

/**
 * ReportObjectMetricsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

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
 * Which reader answers a per-object metric, and the refusals when a reader is not wired.
 */
class ReportObjectMetricsTest extends TestCase
{
    private function source(): ReportSectionSource
    {
        return new ReportSectionSource(template: ['dataSource' => ['register' => 'r', 'schema' => 's']], section: []);
    }

    public function testEachMetricGoesToItsOwnReader(): void
    {
        $source   = $this->source();
        $dates    = $this->createMock(ReportDateDifference::class);
        $products = $this->createMock(ReportFieldProduct::class);
        $sums     = $this->createMock(ReportExpressionSum::class);
        $dates->method('average')->willReturn(1.5);
        $dates->method('percentileFor')->willReturn(2.5);
        $products->method('sum')->willReturn(3.5);
        $sums->method('sum')->willReturn(4.5);
        $metrics = new ReportObjectMetrics(dates: $dates, products: $products, expressions: $sums);

        $this->assertSame(1.5, $metrics->answer(source: $source, call: ['metric' => 'avg_datediff']));
        $this->assertSame(2.5, $metrics->answer(source: $source, call: ['metric' => ReportMetricExpression::PERCENTILE]));
        $this->assertSame(3.5, $metrics->answer(source: $source, call: ['metric' => ReportMetricExpression::SUMPRODUCT]));
        $this->assertSame(4.5, $metrics->answer(source: $source, call: ['metric' => ReportMetricExpression::SUMEXPR]));
    }

    public function testASumOfExpressionsWithoutItsReaderIsRefused(): void
    {
        $metrics = new ReportObjectMetrics(dates: $this->createMock(ReportDateDifference::class), products: $this->createMock(ReportFieldProduct::class));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('SUMEXPR is not available here');
        $metrics->answer(source: $this->source(), call: ['metric' => ReportMetricExpression::SUMEXPR]);
    }

    public function testAnExpressionSectionWithoutItsReaderIsRefused(): void
    {
        $metrics = new ReportObjectMetrics(dates: $this->createMock(ReportDateDifference::class), products: $this->createMock(ReportFieldProduct::class));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('SUMEXPR is not available here');
        $metrics->section(request: []);
    }

    public function testAHistogramIsReadFromTheDateReader(): void
    {
        $dates = $this->createMock(ReportDateDifference::class);
        $dates->expects($this->once())->method('histogramFor')->willReturn([['key' => '0-5', 'value' => 2]]);
        $metrics = new ReportObjectMetrics(dates: $dates, products: $this->createMock(ReportFieldProduct::class));

        $this->assertSame([['key' => '0-5', 'value' => 2]], $metrics->histogram(source: $this->source(), read: ['value' => []]));
    }
}
