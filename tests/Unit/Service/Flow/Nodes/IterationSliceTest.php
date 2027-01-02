<?php

/**
 * A sliced iteration step: where it resumes, what progress it records after each pass, and when it pauses to go on in a new process.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowPageCursor;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\Nodes\IterationSlice;
use OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-engine/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPageCursor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSuspension::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\IterationSlice::class)]
final class IterationSliceTest extends TestCase {

	/**
	 * A resume slot for node `loop` holding the given values.
	 *
	 * @param array<string, mixed> $values The stored values.
	 *
	 * @return FlowNodeResumeState
	 */
	private function slot(array $values = []): FlowNodeResumeState {
		return new FlowNodeResumeState(parent: new FlowResumeState(['loop' => $values]), nodeId: 'loop');
	}//end slot()

	/**
	 * A slice over a step with this config and slot.
	 *
	 * @param array<string, mixed> $config The step config.
	 * @param FlowNodeResumeState|null $slot The resume slot in the context.
	 *
	 * @return IterationSlice
	 */
	private function slice(array $config, ?FlowNodeResumeState $slot): IterationSlice {
		$context = [];
		if ($slot !== null) {
			$context[FlowNodeResumeState::CONTEXT_KEY] = $slot;
		}

		return new IterationSlice(step: new NodeInvocation(items: [], config: $config, context: $context));
	}//end slice()

	/**
	 * A page cursor that has a next cursor.
	 *
	 * @param mixed $next The next cursor.
	 *
	 * @return FlowPageCursor
	 */
	private function page(mixed $next): FlowPageCursor {
		$page = new FlowPageCursor();
		$page->next(cursor: $next);

		return $page;
	}//end page()

	/**
	 * The first pass and cursor come from the slot; without one the slice starts at 0 with no cursor.
	 *
	 * @return void
	 */
	public function testResumePoint(): void {
		$resumed = $this->slice(config: [], slot: $this->slot(values: ['index' => 7, 'cursor' => 'c-3']));
		$fresh = $this->slice(config: [], slot: null);

		$this->assertSame([7, 'c-3'], [$resumed->firstPass(), $resumed->firstCursor()]);
		$this->assertSame([0, null], [$fresh->firstPass(), $fresh->firstCursor()]);
	}//end testResumePoint()

	/**
	 * A slot that is not a resume state is ignored.
	 *
	 * @return void
	 */
	public function testForeignSlotIsIgnored(): void {
		$slice = new IterationSlice(step: new NodeInvocation(items: [], config: [], context: [FlowNodeResumeState::CONTEXT_KEY => ['index' => 5]]));

		$this->assertSame(0, $slice->firstPass());
	}//end testForeignSlotIsIgnored()

	/**
	 * An unsliced step records nothing.
	 *
	 * @return void
	 */
	public function testUnslicedStepRecordsNothing(): void {
		$slot = $this->slot();
		$this->slice(config: ['other' => 1], slot: $slot)->passed(next: 3, page: $this->page(next: 'x'));

		$this->assertSame([], $slot->all());
	}//end testUnslicedStepRecordsNothing()

	/**
	 * A sliced step records the next pass, its cursor and progress, counting this slice after the earlier ones.
	 *
	 * @return void
	 */
	public function testSlicedStepRecordsProgress(): void {
		$slot = $this->slot(values: ['index' => 4, 'progress' => ['slices' => 2]]);
		$this->slice(config: ['passesPerRun' => 10, 'maxSecondsPerRun' => 3600], slot: $slot)->passed(next: 5, page: $this->page(next: 'c-5'));

		$this->assertSame(
			['index' => 5, 'progress' => ['passesDone' => 5, 'cursor' => 'c-5', 'slices' => 3], 'cursor' => 'c-5'],
			$slot->all()
		);
	}//end testSlicedStepRecordsProgress()

	/**
	 * A sliced step without a page records a null cursor, and the first slice counts as 1.
	 *
	 * @return void
	 */
	public function testFirstSliceWithoutPage(): void {
		$slot = $this->slot();
		$this->slice(config: ['maxSecondsPerRun' => 3600], slot: $slot)->passed(next: 1, page: null);

		$this->assertSame(['passesDone' => 1, 'cursor' => null, 'slices' => 1], $slot->get(key: 'progress'));
		$this->assertTrue($slot->has(key: 'cursor'));
		$this->assertNull($slot->get(key: 'cursor'));
	}//end testFirstSliceWithoutPage()

	/**
	 * Once this slice has done its passes it pauses, naming the pass and the slice size.
	 *
	 * @return void
	 */
	public function testPausesAfterItsPasses(): void {
		$slice = $this->slice(config: ['passesPerRun' => 3, 'maxSecondsPerRun' => 3600], slot: $this->slot(values: ['index' => 10]));
		$slice->passed(next: 11, page: null);
		$slice->passed(next: 12, page: null);

		$this->expectException(FlowSuspension::class);
		$this->expectExceptionMessage('Paused after pass 13 to go on in a new process (slice of 3 passes).');

		$slice->passed(next: 13, page: null);
	}//end testPausesAfterItsPasses()

	/**
	 * A slice whose seconds have run out pauses after its first pass. A size must be a positive
	 * whole number, so the time is really used up: one second is allowed and a little more passes.
	 *
	 * @return void
	 */
	public function testPausesWhenItsTimeIsUsed(): void {
		$slice = $this->slice(config: ['maxSecondsPerRun' => 1], slot: $this->slot());
		usleep(1_100_000);

		$this->expectException(FlowSuspension::class);
		$this->expectExceptionMessage('Paused after pass 1 to go on in a new process (slice of 1 passes).');

		$slice->passed(next: 1, page: null);
	}//end testPausesWhenItsTimeIsUsed()

	/**
	 * Without a slot a sliced step neither records nor pauses.
	 *
	 * @return void
	 */
	public function testWithoutSlotNeverPauses(): void {
		$this->slice(config: ['maxSecondsPerRun' => 1], slot: null)->passed(next: 1, page: null);

		$this->assertSame(600, IterationSlice::DEFAULT_MAX_SECONDS);
		$this->assertSame(['passesPerRun', 'maxSecondsPerRun'], IterationSlice::SLICE_KEYS);
	}//end testWithoutSlotNeverPauses()
}//end class
