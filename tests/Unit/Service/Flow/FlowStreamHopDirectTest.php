<?php

/**
 * Direct tests for a stream hop: FlowStreamHop's order of taken places, its stream stamp, the committed
 * entry, the firing it hands the walk, and how it stops, parks and ends its stream.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStop;
use OCA\OpenRegister\Service\Flow\FlowStreamHalt;
use OCA\OpenRegister\Service\Flow\FlowStreamHop;
use OCA\OpenRegister\Service\Flow\FlowStreamPass;
use OCA\OpenRegister\Service\Flow\FlowStreamWalk;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowStreamHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStart::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamHalt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStreamPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSuspension::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowFiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPendingCommit::class)]
final class FlowStreamHopDirectTest extends TestCase {

	/**
	 * The stream collaborator.
	 *
	 * @var FlowStreamWalk&MockObject
	 */
	private FlowStreamWalk&MockObject $streams;

	/**
	 * The Petri net.
	 *
	 * @var Workflow&MockObject
	 */
	private Workflow&MockObject $workflow;

	/**
	 * Fresh doubles per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->streams  = $this->createMock(FlowStreamWalk::class);
		$this->workflow = $this->createMock(Workflow::class);
	}

	/**
	 * Taken places come back in the transition's own `tos` order, compared as strings; others are dropped.
	 *
	 * @return void
	 */
	public function testTakenInOrderFollowsTheTransitionsTos(): void {
		$hop = $this->hop(new Transition('splits', 'a', ['b', 'c', '7', 'd']));

		$this->assertSame(['b', '7', 'd'], $hop->takenInOrder(['d', 7, 'b', 'x']));
		$this->assertSame([], $hop->takenInOrder([]));
	}

	/**
	 * An entry is stamped with the stream id and the stream's ordinal path; other keys stay.
	 *
	 * @return void
	 */
	public function testOnStreamStampsIdAndPath(): void {
		$this->streams->expects($this->once())->method('pathOf')->with('s-2')->willReturn('1.2');

		$this->assertSame(
			['status' => 'completed', 'streamId' => 's-2', 'ordinalPath' => '1.2'],
			$this->hop()->onStream(['status' => 'completed'])
		);
	}

	/**
	 * A committed entry is marked recorded, stamped with its stream, and carries the firing count last.
	 *
	 * @return void
	 */
	public function testCommittedEntry(): void {
		$this->streams->method('pathOf')->willReturn('1');

		$this->assertSame(
			['status' => 'completed', 'recorded' => true, 'streamId' => 's-2', 'ordinalPath' => '1', 'firings' => 4],
			$this->hop()->committedEntry(['status' => 'completed'], 4)
		);
	}

	/**
	 * The firing names the stream, the transition, its froms as strings and the taken places, and
	 * carries the hop's claimed places.
	 *
	 * @return void
	 */
	public function testFiringCarriesTheClaim(): void {
		$firing = $this->hop(new Transition('beoordelen', ['a', 'b'], ['c']))->firing(['c']);

		$this->assertSame('s-2', $firing->streamId);
		$this->assertSame('beoordelen', $firing->transition);
		$this->assertSame(['a', 'b'], $firing->froms);
		$this->assertSame(['c'], $firing->taken);
		$this->assertSame(['a' => 1], $firing->getClaimedPlaces());
	}

	/**
	 * A stop releases the claim, logs a stream-stamped stopped entry, finalises with the stop's status and
	 * returns the pass result without an error.
	 *
	 * @return void
	 */
	public function testStoppedReleasesLogsAndFinalises(): void {
		$this->streams->method('pathOf')->willReturn('1');
		$this->streams->expects($this->once())->method('release')->with(['a' => 1]);
		$this->streams->expects($this->once())->method('finalize')->with(false, FlowEngine::STATUS_STOPPED);

		$hop    = $this->hop();
		$result = $hop->stopped(new FlowStop('niets te doen', false, 'check-1'));

		$this->assertSame(FlowEngine::STATUS_STOPPED, $result['status']);
		$this->assertNull($result['error']);
		$this->assertCount(1, $result['log']);
		$entry = $result['log'][0];
		$this->assertSame('stopped', $entry['status']);
		$this->assertSame('niets te doen', $entry['reason']);
		$this->assertSame('check-1', $entry['checkId']);
		$this->assertSame('s-2', $entry['streamId']);
		$this->assertSame($result['log'], $hop->pass->log);
	}

	/**
	 * An error stop finalises as failed and carries its message as the run error.
	 *
	 * @return void
	 */
	public function testErrorStopFails(): void {
		$this->streams->expects($this->once())->method('finalize')->with(false, FlowEngine::STATUS_FAILED);

		$result = $this->hop()->stopped(new FlowStop('kapot', true));

		$this->assertSame(FlowEngine::STATUS_FAILED, $result['status']);
		$this->assertSame('kapot', $result['error']);
	}

	/**
	 * A park logs the suspended entry and parks the stream with its claim, the reason, the resume moment,
	 * and work-remains asked with this stream settling.
	 *
	 * @return void
	 */
	public function testParkedParksTheStream(): void {
		$enabled  = [new Transition('t', 'a', 'b')];
		$resumeAt = new DateTime('2026-12-07T09:00:00+00:00');
		$this->workflow->method('getEnabledTransitions')->willReturn($enabled);
		$this->streams->method('pathOf')->willReturn('1');
		$this->streams->expects($this->once())->method('workRemains')->with($enabled, new \OCA\OpenRegister\Service\Flow\FlowPendingCommit(settling: 's-2'))->willReturn(true);
		$this->streams->expects($this->once())->method('park')->with(
			$this->callback(
				static fn (FlowStreamHalt $halt): bool => $halt->streamId === 's-2'
					&& $halt->claimed === ['a' => 1]
					&& $halt->enabled === true
					&& $halt->reason() === 'wacht op termijn'
			),
			$resumeAt
		);

		$hop = $this->hop();
		$hop->parked(new FlowSuspension($resumeAt, 'wacht op termijn'));

		$this->assertCount(1, $hop->pass->log);
		$this->assertSame('suspended', $hop->pass->log[0]['status']);
		$this->assertSame('wacht op termijn', $hop->pass->log[0]['reason']);
		$this->assertSame('s-2', $hop->pass->log[0]['streamId']);
	}

	/**
	 * An ended stream fails the run by default: the stream ends failed with the error as its reason, and the
	 * run finalises failed with that error.
	 *
	 * @return void
	 */
	public function testEndedFailsByDefault(): void {
		$this->streams->method('pathOf')->willReturn('1');
		$this->streams->expects($this->once())->method('endStream')->with(
			$this->callback(
				static fn (FlowStreamHalt $halt): bool => $halt->streamId === 's-2'
					&& $halt->claimed === ['a' => 1]
					&& $halt->enabled === false
					&& $halt->reason() === 'SMTP weigert'
			),
			FlowEngine::STATUS_FAILED
		);
		$this->streams->expects($this->once())->method('finalize')->with(false, FlowEngine::STATUS_FAILED);

		$hop    = $this->hop();
		$result = $hop->ended(['status' => 'failed', 'error' => 'SMTP weigert']);

		$this->assertSame(FlowEngine::STATUS_FAILED, $result['status']);
		$this->assertSame('SMTP weigert', $result['error']);
		$this->assertSame([['status' => 'failed', 'error' => 'SMTP weigert', 'streamId' => 's-2', 'ordinalPath' => '1']], $result['log']);
	}

	/**
	 * A step whose onError is dead-letter ends its stream and the run as dead letter.
	 *
	 * @return void
	 */
	public function testEndedDeadLettersWhenTheStepSaysSo(): void {
		$this->streams->expects($this->once())->method('endStream')->with($this->anything(), FlowEngine::STATUS_DEAD_LETTER);
		$this->streams->expects($this->once())->method('finalize')->with(false, FlowEngine::STATUS_DEAD_LETTER);

		$result = $this->hop(null, ['type' => 'set', 'onError' => FlowEngine::ON_ERROR_DEAD_LETTER])->ended(['error' => 'weg']);

		$this->assertSame(FlowEngine::STATUS_DEAD_LETTER, $result['status']);
		$this->assertSame('weg', $result['error']);
	}

	/**
	 * A stream hop on stream `s-2` holding place `a`.
	 *
	 * @param Transition|null      $transition The transition, `beoordelen` from a to b by default.
	 * @param array<string, mixed> $step       The step.
	 *
	 * @return FlowStreamHop
	 */
	private function hop(?Transition $transition = null, array $step = ['type' => 'set']): FlowStreamHop {
		$start = (new FlowRunStart(
			['id' => 'f-1'],
			$this->createMock(MarkingStoreInterface::class),
			new stdClass(),
			$this->createMock(FlowStepDispatcher::class)
		))->withStreams($this->streams);
		$pass  = new FlowStreamPass($start, $this->workflow);
		$plan  = new FlowHopPlan($transition ?? new Transition('beoordelen', 'a', 'b'), $step, []);

		return new FlowStreamHop($pass, $plan, 's-2', ['a' => 1]);
	}
}
