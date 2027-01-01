<?php

/**
 * Tests for FlowRunQueueExpirer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\FlowRun;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRun\FlowRunQueueExpirer;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowRunQueueExpiry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-queue-fairness/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\FlowRun\FlowRunQueueExpirer::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRunQueueExpiry::class)]
class FlowRunQueueExpirerTest extends TestCase {

	public function testAZeroLimitReadsNothing(): void {
		$runs = $this->createMock(FlowRunMapperInterface::class);
		$runs->expects($this->never())->method('queuedBefore');
		$runs->expects($this->never())->method('update');

		$expirer = new FlowRunQueueExpirer(runs: $runs);
		$this->assertSame([], $expirer->expire(expiry: new FlowRunQueueExpiry(before: new DateTime(), reason: 'r', limit: 0)));
	}

	public function testReadsWithTheCutOffAndCapAndFailsOnlyQueuedRuns(): void {
		$before = new DateTime('2026-12-01T00:00:00Z');
		$queued = new FlowRun();
		$queued->setUuid('q-1');
		$queued->setStatus(FlowRun::STATUS_QUEUED);
		$done = new FlowRun();
		$done->setUuid('d-1');
		$done->setStatus(FlowRun::STATUS_COMPLETED);

		$runs = $this->createMock(FlowRunMapperInterface::class);
		$runs->expects($this->once())->method('queuedBefore')
			->with($before, 7)
			->willReturn([$queued, $done]);
		$runs->expects($this->once())->method('update')->with($queued)->willReturnArgument(0);

		$expired = (new FlowRunQueueExpirer(runs: $runs))->expire(
			expiry: new FlowRunQueueExpiry(before: $before, reason: 'Too old.', limit: 7)
		);

		$this->assertSame([$queued], $expired);
		$this->assertSame(FlowRun::STATUS_FAILED, $queued->getStatus());
		$this->assertSame('Too old.', $queued->getError());
		$this->assertNotNull($queued->getUpdated());
		$this->assertSame(FlowRun::STATUS_COMPLETED, $done->getStatus());
	}
}
