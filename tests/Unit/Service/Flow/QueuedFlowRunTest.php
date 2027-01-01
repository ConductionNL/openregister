<?php

/**
 * Unit tests for QueuedFlowRun.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\QueuedFlowRun;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\QueuedFlowRun
 */
class QueuedFlowRunTest extends TestCase {

	public function testItCarriesTheSameRunAndTheFlowItWasQueuedFor(): void {
		$run = new FlowRun();

		$queued = new QueuedFlowRun(run: $run, flowId: 'flow-1');

		$this->assertSame($run, $queued->run);
		$this->assertSame('flow-1', $queued->flowId);
	}

	public function testTwoRunsOfOneFlowStayApart(): void {
		$first  = new QueuedFlowRun(new FlowRun(), 'flow-1');
		$second = new QueuedFlowRun(new FlowRun(), 'flow-1');

		$this->assertNotSame($first->run, $second->run);
		$this->assertSame($first->flowId, $second->flowId);
	}
}
