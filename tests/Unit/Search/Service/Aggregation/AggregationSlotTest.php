<?php

/**
 * Tests for AggregationSlot: which cached aggregation a query fills.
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

use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationSlot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AggregationSlot::class)]
#[UsesClass(RegisterSchemaRef::class)]
#[UsesClass(AggregationQuery::class)]
#[UsesClass(AggregationLayout::class)]
#[UsesClass(AggregationQueryRules::class)]
class AggregationSlotTest extends TestCase {

	public function testANamedSlotKeepsWhatItIsGiven(): void {
		$slot = new AggregationSlot('cases', 'case', 'per-status', ['status' => 'open']);

		$this->assertSame('cases', $slot->registerSlug);
		$this->assertSame('case', $slot->schemaSlug);
		$this->assertSame('per-status', $slot->name);
		$this->assertSame(['status' => 'open'], $slot->filter);
	}//end testANamedSlotKeepsWhatItIsGiven()

	public function testAnAdhocSlotIsNamedAfterTheWholeQuery(): void {
		$table = new RegisterSchemaRef(register: 4, schema: 'case');
		$query = AggregationQuery::create(metric: 'count', filter: ['status' => 'open']);

		$slot = AggregationSlot::fromAdhocQuery($table, $query);

		$this->assertSame('4', $slot->registerSlug, 'A numeric register is kept as text.');
		$this->assertSame('case', $slot->schemaSlug);
		$this->assertSame(['status' => 'open'], $slot->filter);
		$this->assertSame('adhoc:' . sha1((string) json_encode($query->toArray())), $slot->name);
	}//end testAnAdhocSlotIsNamedAfterTheWholeQuery()

	public function testTwoDifferentQueriesNeverShareASlotAndTheSameQueryAlwaysDoes(): void {
		$table = new RegisterSchemaRef(register: 'cases', schema: 'case');
		$open = AggregationSlot::fromAdhocQuery($table, AggregationQuery::create(metric: 'count', filter: ['status' => 'open']));
		$again = AggregationSlot::fromAdhocQuery($table, AggregationQuery::create(metric: 'count', filter: ['status' => 'open']));
		$closed = AggregationSlot::fromAdhocQuery($table, AggregationQuery::create(metric: 'count', filter: ['status' => 'closed']));

		$this->assertSame($open->name, $again->name);
		$this->assertNotSame($open->name, $closed->name);
	}//end testTwoDifferentQueriesNeverShareASlotAndTheSameQueryAlwaysDoes()
}//end class
