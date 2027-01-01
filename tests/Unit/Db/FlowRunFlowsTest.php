<?php

/**
 * Tests for FlowRunFlows: the flows a run-history read is restricted to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRunFilter;
use OCA\OpenRegister\Db\FlowRunFlows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlowRunFlows::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRunFilter::class)]
final class FlowRunFlowsTest extends TestCase {

	/**
	 * The flows keep the one flow and the flow set they were given.
	 *
	 * @return void
	 */
	public function testItHoldsTheFlowAndTheFlowSet(): void {
		$flows = new FlowRunFlows(flowId: 'flow-1', flowIds: ['a', 'b']);

		$this->assertSame('flow-1', $flows->flowId);
		$this->assertSame(['a', 'b'], $flows->flowIds);
	}//end testItHoldsTheFlowAndTheFlowSet()

	/**
	 * A filter without flows restricts neither the one flow nor the set.
	 *
	 * @return void
	 */
	public function testAFilterWithoutFlowsRestrictsNone(): void {
		$filter = new FlowRunFilter();

		$this->assertNull($filter->flows->flowId);
		$this->assertSame([], $filter->flows->flowIds);
	}//end testAFilterWithoutFlowsRestrictsNone()
}//end class
