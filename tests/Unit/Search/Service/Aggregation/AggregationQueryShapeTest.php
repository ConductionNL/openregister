<?php

/**
 * Tests for AggregationQueryShape: the group fields, metric entries and filter of a query in one canonical shape.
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

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AggregationQueryShape::class)]
class AggregationQueryShapeTest extends TestCase {

	public function testEveryGroupByShapeGivesItsFieldsInOrder(): void {
		$this->assertSame(['a', 'b'], AggregationQueryShape::groupByFields(['a', 'b']));
		$this->assertSame(['a', 'b'], AggregationQueryShape::groupByFields(['fields' => ['x' => 'a', 'y' => 'b']]));
		$this->assertSame(['a'], AggregationQueryShape::groupByFields(['field' => 'a']));
		$this->assertSame([], AggregationQueryShape::groupByFields(['interval' => 'month']));
		$this->assertSame([], AggregationQueryShape::groupByFields('a'));
		$this->assertSame([], AggregationQueryShape::groupByFields(null));
	}//end testEveryGroupByShapeGivesItsFieldsInOrder()

	public function testAMetricEntryKeepsItsConditionAndAlias(): void {
		$entry = AggregationQueryShape::normaliseMetricEntry(
			['metric' => 'sum', 'field' => 'amount', 'condition' => ['status' => 'paid'], 'as' => 'paid', 'label' => 'Paid']
		);

		$this->assertSame(['metric' => 'sum', 'field' => 'amount', 'condition' => ['status' => 'paid'], 'as' => 'paid'], $entry);
	}//end testAMetricEntryKeepsItsConditionAndAlias()

	public function testAnEmptyFieldConditionOrAliasIsLeftOut(): void {
		$this->assertSame(
			['metric' => 'count', 'field' => null],
			AggregationQueryShape::normaliseMetricEntry(['metric' => 'count', 'field' => '', 'condition' => [], 'as' => ''])
		);
		$this->assertSame(['metric' => 'count', 'field' => null], AggregationQueryShape::normaliseMetricEntry(['metric' => 'count']));
	}//end testAnEmptyFieldConditionOrAliasIsLeftOut()

	public function testAFilterIsSortedAtBothLevelsSoItsEncodingIsStable(): void {
		$one = AggregationQueryShape::canonicaliseFilter(['status' => 'open', 'amount' => ['lte' => 10, 'gt' => 5]]);
		$two = AggregationQueryShape::canonicaliseFilter(['amount' => ['gt' => 5, 'lte' => 10], 'status' => 'open']);

		$this->assertSame(['amount', 'status'], array_keys($one));
		$this->assertSame(['gt', 'lte'], array_keys($one['amount']));
		$this->assertSame(json_encode($one), json_encode($two));
	}//end testAFilterIsSortedAtBothLevelsSoItsEncodingIsStable()
}//end class
