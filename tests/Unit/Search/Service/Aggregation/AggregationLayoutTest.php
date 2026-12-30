<?php

/**
 * Tests for AggregationLayout: how a query groups, buckets and lists its metrics.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AggregationLayout::class)]
class AggregationLayoutTest extends TestCase {

	public function testALayoutWithoutArgumentsIsAPlainUngroupedQuery(): void {
		$layout = new AggregationLayout();

		$this->assertNull($layout->groupBy);
		$this->assertNull($layout->dateBucket);
		$this->assertNull($layout->metrics);
		$this->assertFalse($layout->cumulative);
	}//end testALayoutWithoutArgumentsIsAPlainUngroupedQuery()

	public function testALayoutKeepsItsGroupingBucketMetricsAndCumulativeFlag(): void {
		$metrics = [['metric' => 'count', 'field' => null, 'as' => 'n']];
		$layout = new AggregationLayout(
			groupBy: ['field' => 'status'],
			dateBucket: ['field' => '_created', 'interval' => 'month'],
			metrics: $metrics,
			cumulative: true
		);

		$this->assertSame(['field' => 'status'], $layout->groupBy);
		$this->assertSame(['field' => '_created', 'interval' => 'month'], $layout->dateBucket);
		$this->assertSame($metrics, $layout->metrics);
		$this->assertTrue($layout->cumulative);
	}//end testALayoutKeepsItsGroupingBucketMetricsAndCumulativeFlag()
}//end class
