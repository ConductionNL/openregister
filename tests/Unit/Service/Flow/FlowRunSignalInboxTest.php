<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunSignalInbox;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowRunSignalInboxTest extends TestCase {
	private function suspended(array $context=[]): FlowRun {
		$run = new FlowRun();
		$run->setUuid('r1');
		$run->setStatus(FlowRun::STATUS_SUSPENDED);
		$run->setContext($context);

		return $run;
	}

	private function mapper(): FlowRunMapperInterface {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->method('update')->willReturnArgument(0);

		return $mapper;
	}

	public function testASignalParksTheRunDueWithThePayload(): void {
		$inbox = new FlowRunSignalInbox(mapper: $this->mapper(), logger: $this->createMock(LoggerInterface::class));
		$run = $inbox->deliver(run: $this->suspended(['keep' => 1]), payload: ['approved' => true]);

		$this->assertSame(['keep' => 1, 'signal' => ['approved' => true]], $run->getContext());
		$this->assertNotNull($run->getResumeAt());
		$this->assertNotNull($run->getUpdated());
	}

	public function testARunThatIsNotSuspendedIsNotSignalled(): void {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->expects($this->never())->method('update');
		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_RUNNING);

		$inbox = new FlowRunSignalInbox(mapper: $mapper, logger: $this->createMock(LoggerInterface::class));

		$this->assertNull($inbox->deliver(run: $run, payload: ['a' => 1]));
	}

	public function testALaterSignalAddsMissingKeysAndTheWaitingAnswerStands(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with($this->anything(), $this->callback(static fn (array $c): bool => $c['keys'] === ['a'] && $c['run'] === 'r1'));
		$inbox = new FlowRunSignalInbox(mapper: $this->mapper(), logger: $logger);

		$run = $inbox->deliver(run: $this->suspended(['signal' => ['a' => 1]]), payload: ['a' => 2, 'b' => 3]);

		$this->assertSame(['a' => 1, 'b' => 3], $run->getContext()['signal']);
	}

	public function testAnAgreeingSecondSignalLogsNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$inbox = new FlowRunSignalInbox(mapper: $this->mapper(), logger: $logger);

		$run = $inbox->deliver(run: $this->suspended(['signal' => ['a' => 1]]), payload: ['a' => 1]);

		$this->assertSame(['a' => 1], $run->getContext()['signal']);
	}
}
