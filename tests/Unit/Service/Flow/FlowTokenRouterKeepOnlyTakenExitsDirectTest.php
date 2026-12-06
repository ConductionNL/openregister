<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowTokenRouter;
use OCA\OpenRegister\Service\Flow\FlowWalkHop;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

/**
 * FlowTokenRouter::keepOnlyTakenExits called directly: the output places of the
 * exits not taken are unmarked again; a hop that took every exit is left alone.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowTokenRouterKeepOnlyTakenExitsDirectTest extends TestCase {

	/** @var array<int, array<string, int>> */
	private array $stored = [];

	private function hop(Marking $marking, array $tos, bool $expectWrite): FlowWalkHop {
		$store = $this->createMock(MarkingStoreInterface::class);
		$store->expects($expectWrite === true ? $this->once() : $this->never())->method('setMarking')
			->willReturnCallback(function (object $subject, Marking $written): void {
				$this->stored[] = $written->getPlaces();
			});

		$workflow = $this->createMock(Workflow::class);
		$workflow->method('getMarking')->willReturn($marking);
		$workflow->method('getMarkingStore')->willReturn($store);

		$pass = new FlowWalkPass(['id' => 'f-1'], $workflow, (object)[], $this->createMock(FlowStepDispatcher::class));
		return new FlowWalkHop($pass, new FlowHopPlan(new Transition('kiezen', 'in', $tos), ['type' => 'switch'], []));
	}//end hop()

	public function testTheExitsNotTakenAreUnmarked(): void {
		$hop = $this->hop(new Marking(['ja' => 1, 'nee' => 1, 'elders' => 1]), ['ja', 'nee', 'later'], true);

		(new FlowTokenRouter())->keepOnlyTakenExits($hop, ['ja']);

		$this->assertSame([['ja' => 1, 'elders' => 1]], $this->stored);
	}//end testTheExitsNotTakenAreUnmarked()

	public function testAHopThatTookEveryExitIsLeftAlone(): void {
		$hop = $this->hop(new Marking(['ja' => 1, 'nee' => 1]), ['ja', 'nee'], false);

		(new FlowTokenRouter())->keepOnlyTakenExits($hop, ['ja', 'nee']);

		$this->assertSame([], $this->stored);
	}//end testAHopThatTookEveryExitIsLeftAlone()
}//end class
