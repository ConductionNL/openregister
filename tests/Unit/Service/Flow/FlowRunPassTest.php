<?php

/**
 * Direct tests for FlowRunPass::withFlow().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunPass::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
final class FlowRunPassTest extends TestCase {

	/**
	 * The copy carries the new flow and the same run and subject; the original keeps its flow.
	 *
	 * @return void
	 */
	public function testWithFlowReplacesOnlyTheFlow(): void {
		$run     = new FlowRun();
		$subject = (object)['uuid' => 'obj-1'];
		$pass    = new FlowRunPass($run, ['version' => 1], $subject);

		$next = $pass->withFlow(['version' => 2]);

		$this->assertNotSame($pass, $next);
		$this->assertSame(['version' => 2], $next->flow);
		$this->assertSame($run, $next->run);
		$this->assertSame($subject, $next->subject);
		$this->assertSame(['version' => 1], $pass->flow);
	}
}
