<?php

/**
 * DbalMetricRequest carries the metric, field, filter and shape unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Service\ObjectSource\DbalAggregationShape;
use OCA\OpenRegister\Service\ObjectSource\DbalMetricRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * DbalMetricRequest carries the metric, field, filter and shape unchanged.
 */
#[CoversClass(DbalMetricRequest::class)]
#[UsesClass(DbalAggregationShape::class)]
final class DbalMetricRequestTest extends TestCase {
	public function testCarriesEveryPart(): void {
		$shape   = new DbalAggregationShape(groupBy: ['status'], dateBucket: null);
		$request = new DbalMetricRequest(metric: 'sum', field: 'amount', filter: ['status' => 'open'], shape: $shape);

		self::assertSame('sum', $request->metric);
		self::assertSame('amount', $request->field);
		self::assertSame(['status' => 'open'], $request->filter);
		self::assertSame($shape, $request->shape);
	}
}
