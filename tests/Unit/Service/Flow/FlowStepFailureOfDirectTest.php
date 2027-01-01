<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepAttempts;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStepFailure;
use OCA\OpenRegister\Service\Flow\FlowStreamHop;
use OCA\OpenRegister\Service\Flow\FlowStreamWalk;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

/**
 * FlowStepFailure::of called directly: a failed step retries while its retry policy and the
 * run's resume state allow another attempt, then branches when it declares onError: branch,
 * and otherwise fails.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class FlowStepFailureOfDirectTest extends TestCase {

	private function hop(array $step, array $itemsIn = []): FlowStreamHop {
		$streams = $this->createMock(FlowStreamWalk::class);
		$streams->method('pathOf')->willReturn('1');
		$start = new FlowRunStart(['id' => 'f-1'], $this->createMock(MarkingStoreInterface::class), new stdClass(), $this->createMock(FlowStepDispatcher::class));
		$pass = $start->streamPass($this->createMock(Workflow::class), $streams);
		return new FlowStreamHop($pass, new FlowHopPlan(new Transition('check', 'a', 'b'), $step, $itemsIn), 's-1', ['a' => 1]);
	}//end hop()

	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-06T10:00:00+00:00');
	}//end now()

	public function testWithoutRetryOrBranchTheStepFails(): void {
		$failure = FlowStepFailure::of($this->hop(['type' => 'set']), ['error' => new RuntimeException('boom'), 'state' => new FlowResumeState(), 'now' => self::now()]);

		$this->assertSame(FlowStepFailure::FAILED, $failure->outcome);
		$this->assertSame('failed', $failure->entry['status']);
		$this->assertSame('boom', $failure->entry['error']);
		$this->assertArrayNotHasKey('attempt', $failure->entry);
		$this->assertNull($failure->suspension);
		$this->assertSame([], $failure->items);
	}//end testWithoutRetryOrBranchTheStepFails()

	public function testAFirstFailureWithARetryPolicySuspendsUntilTheDelay(): void {
		$state = new FlowResumeState();
		$failure = FlowStepFailure::of(
			$this->hop(['type' => 'set', 'retry' => ['attempts' => 2, 'delaySeconds' => 30]]),
			['error' => new RuntimeException('boom'), 'state' => $state, 'now' => self::now()]
		);

		$this->assertSame(FlowStepFailure::RETRYING, $failure->outcome);
		$this->assertSame(1, $failure->entry['attempt']);
		$this->assertSame('2026-12-06T10:00:30+00:00', $failure->entry['retryAt']);
		$this->assertSame('2026-12-06T10:00:30+00:00', $failure->suspension?->getResumeAt()?->format(DATE_ATOM));
		$this->assertSame('retrying after failed attempt 1 of 3: boom', $failure->suspension?->getMessage());
		$this->assertSame(1, FlowStepAttempts::failed($state, 'check'));
	}//end testAFirstFailureWithARetryPolicySuspendsUntilTheDelay()

	public function testTheLastAllowedAttemptFailsAndClearsTheCount(): void {
		$state = new FlowResumeState();
		FlowStepAttempts::recordFailure($state, 'check');
		FlowStepAttempts::recordFailure($state, 'check');

		$failure = FlowStepFailure::of(
			$this->hop(['type' => 'set', 'retry' => ['attempts' => 2, 'delaySeconds' => 30]]),
			['error' => new RuntimeException('boom'), 'state' => $state, 'now' => self::now()]
		);

		$this->assertSame(FlowStepFailure::FAILED, $failure->outcome);
		$this->assertSame(3, $failure->entry['attempt']);
		$this->assertNull($failure->suspension);
		$this->assertSame(0, FlowStepAttempts::failed($state, 'check'));
	}//end testTheLastAllowedAttemptFailsAndClearsTheCount()

	public function testWithoutAResumeStateARetryPolicyCannotSuspend(): void {
		$failure = FlowStepFailure::of(
			$this->hop(['type' => 'set', 'retry' => ['attempts' => 2, 'delaySeconds' => 30]]),
			['error' => new RuntimeException('boom'), 'state' => null, 'now' => self::now()]
		);

		$this->assertSame(FlowStepFailure::FAILED, $failure->outcome);
		$this->assertSame(1, $failure->entry['attempt']);
	}//end testWithoutAResumeStateARetryPolicyCannotSuspend()

	public function testAStepThatBranchesOnErrorSendsEveryItemDownTheErrorExit(): void {
		$failure = FlowStepFailure::of(
			$this->hop(['type' => 'set', 'onError' => 'branch'], [['json' => ['a' => 1]], ['json' => ['a' => 2]]]),
			['error' => new RuntimeException('boom'), 'state' => new FlowResumeState(), 'now' => self::now()]
		);

		$this->assertSame(FlowStepFailure::BRANCHED, $failure->outcome);
		$this->assertSame(FlowStepFailure::BRANCHED, $failure->entry['outcome']);
		$this->assertSame(2, $failure->entry['itemsBranched']);
		$this->assertCount(2, $failure->items);
	}//end testAStepThatBranchesOnErrorSendsEveryItemDownTheErrorExit()
}//end class
