<?php

/**
 * Direct tests for FlowHop::stepType() by name: the step type a hop reports for its run-log head
 * and for the dispatcher, read from the step configuration it was planned with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowWalkHop;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkPass::class)]
final class FlowHopStepTypeDirectTest extends TestCase {

	/**
	 * A step with a type reports that type, unchanged.
	 *
	 * @return void
	 */
	public function testStepTypeIsTheConfiguredType(): void {
		$this->assertSame('mail', $this->hop(['type' => 'mail', 'to' => 'a@example.org'])->stepType());
		$this->assertSame('set', $this->hop(['type' => 'set'])->stepType());
	}

	/**
	 * A step without a type, or with a null type, reports the empty string rather than failing.
	 *
	 * @return void
	 */
	public function testStepTypeIsEmptyWithoutAType(): void {
		$this->assertSame('', $this->hop([])->stepType());
		$this->assertSame('', $this->hop(['type' => null, 'value' => 1])->stepType());
	}

	/**
	 * A non-string type is reported as its string form, so the log head always holds a string.
	 *
	 * @return void
	 */
	public function testStepTypeIsCastToAString(): void {
		$this->assertSame('7', $this->hop(['type' => 7])->stepType());
	}

	/**
	 * The type comes from the hop's own step, not from the transition's name.
	 *
	 * @return void
	 */
	public function testStepTypeIsReadFromTheStepNotTheTransition(): void {
		$hop = $this->hop(['type' => 'wait']);

		$this->assertSame('wait', $hop->stepType());
		$this->assertSame('beoordelen', $hop->name());
	}

	/**
	 * A hop over the `beoordelen` transition with the given step and no input items.
	 *
	 * @param array<string, mixed> $step The step configuration.
	 *
	 * @return FlowWalkHop
	 */
	private function hop(array $step): FlowWalkHop {
		$pass = new FlowWalkPass(['id' => 'f-1'], $this->createMock(Workflow::class), (object)[], $this->createMock(FlowStepDispatcher::class));

		return new FlowWalkHop($pass, new FlowHopPlan(new Transition('beoordelen', 'a', 'b'), $step, []));
	}
}
