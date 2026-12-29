<?php

/**
 * FlowNodeResumeScope gives a node its own resume slot and withholds the resume
 * signal from every node but the one that suspended.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeResumeScope;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlowNodeResumeScope::class)]
#[UsesClass(FlowResumeState::class)]
#[UsesClass(FlowNodeResumeState::class)]
class FlowNodeResumeScopeTest extends TestCase {

	public function testWithoutRunStateThereIsNoSlotAndTheSignalIsWithheld(): void {
		$context = ['signal' => ['decision' => 'approved'], 'other' => 1];

		$scoped = (new FlowNodeResumeScope())->apply(['id' => 'ask'], $context);

		$this->assertNull($scoped);
		$this->assertSame(['other' => 1], $context);
	}//end testWithoutRunStateThereIsNoSlotAndTheSignalIsWithheld()

	public function testANodeWithoutAnIdGetsNoSlot(): void {
		$context = ['resumeState' => new FlowResumeState()];

		$this->assertNull((new FlowNodeResumeScope())->apply(['id' => '  '], $context));
		$this->assertArrayNotHasKey('resume', $context);
	}//end testANodeWithoutAnIdGetsNoSlot()

	public function testTheSuspendedNodeKeepsTheSignalAndGetsItsOwnSlot(): void {
		$state   = new FlowResumeState(['ask' => ['cursor' => 3]]);
		$context = ['resumeState' => $state, 'signal' => ['decision' => 'approved']];

		$scoped = (new FlowNodeResumeScope())->apply(['id' => 'ask'], $context);

		$this->assertInstanceOf(FlowNodeResumeState::class, $scoped);
		$this->assertSame('ask', $scoped->nodeId());
		$this->assertSame($scoped, $context['resume']);
		$this->assertSame(3, $scoped->get('cursor'));
		$this->assertSame(['decision' => 'approved'], $context['signal']);
	}//end testTheSuspendedNodeKeepsTheSignalAndGetsItsOwnSlot()

	public function testAnotherNodeOfTheResumedWalkDoesNotReadTheSignal(): void {
		$state   = new FlowResumeState(['ask' => ['cursor' => 3]]);
		$context = ['resumeState' => $state, 'signal' => ['decision' => 'approved']];

		$scoped = (new FlowNodeResumeScope())->apply(['id' => 'second-approval'], $context);

		$this->assertNotNull($scoped);
		$this->assertFalse($scoped->isResuming());
		$this->assertArrayNotHasKey('signal', $context);
	}//end testAnotherNodeOfTheResumedWalkDoesNotReadTheSignal()
}//end class
