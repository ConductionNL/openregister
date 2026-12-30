<?php

/**
 * FlowStepAttempts: the failed attempts of a flow step are counted in the run's resume state, per step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowStepAttempts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlowStepAttempts::class)]
#[UsesClass(FlowResumeState::class)]
#[UsesClass(FlowNodeResumeState::class)]
final class FlowStepAttemptsTest extends TestCase {

	/**
	 * A step that never failed has no failed attempts.
	 *
	 * @return void
	 */
	public function testAStepThatNeverFailedCountsZero(): void {
		$state = new FlowResumeState();

		$this->assertSame(expected: 0, actual: FlowStepAttempts::failed(state: $state, step: 'send'));
	}//end testAStepThatNeverFailedCountsZero()

	/**
	 * Each recorded failure raises the count by one and returns it.
	 *
	 * @return void
	 */
	public function testEachFailureRaisesTheCountByOne(): void {
		$state = new FlowResumeState();

		$this->assertSame(expected: 1, actual: FlowStepAttempts::recordFailure(state: $state, step: 'send'));
		$this->assertSame(expected: 2, actual: FlowStepAttempts::recordFailure(state: $state, step: 'send'));
		$this->assertSame(expected: 2, actual: FlowStepAttempts::failed(state: $state, step: 'send'));
	}//end testEachFailureRaisesTheCountByOne()

	/**
	 * The count is kept per step, in the slot named by the retry prefix.
	 *
	 * @return void
	 */
	public function testTheCountIsPerStep(): void {
		$state = new FlowResumeState();
		FlowStepAttempts::recordFailure(state: $state, step: 'send');

		$this->assertSame(expected: 0, actual: FlowStepAttempts::failed(state: $state, step: 'notify'));
		$this->assertSame(expected: ['failedAttempts' => 1], actual: $state->read(nodeId: FlowStepAttempts::SLOT_PREFIX.'send'));
	}//end testTheCountIsPerStep()

	/**
	 * Clearing a step forgets its count and leaves the other steps alone.
	 *
	 * @return void
	 */
	public function testClearingForgetsOnlyThatStep(): void {
		$state = new FlowResumeState();
		FlowStepAttempts::recordFailure(state: $state, step: 'send');
		FlowStepAttempts::recordFailure(state: $state, step: 'notify');

		FlowStepAttempts::clear(state: $state, step: 'send');

		$this->assertSame(expected: 0, actual: FlowStepAttempts::failed(state: $state, step: 'send'));
		$this->assertSame(expected: 1, actual: FlowStepAttempts::failed(state: $state, step: 'notify'));
	}//end testClearingForgetsOnlyThatStep()
}//end class
