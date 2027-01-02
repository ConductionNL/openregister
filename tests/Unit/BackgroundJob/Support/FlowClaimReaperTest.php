<?php

/**
 * FlowClaimReaper: an abandoned place claim is released and its branch failed, or its run re-armed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use DateTime;
use OCA\OpenRegister\BackgroundJob\Support\AbandonedFlowClaim;
use OCA\OpenRegister\BackgroundJob\Support\FlowClaimReaper;
use OCA\OpenRegister\BackgroundJob\Support\FlowReapRun;
use OCA\OpenRegister\Db\FlowClaim;
use OCA\OpenRegister\Db\FlowClaimMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowLocatorInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\AbandonedFlowClaim::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\CrashedSliceRecovery::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\FlowReapRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowErrorPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExitPlaces::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTokenRouter::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowClaim::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowStream::class)]
#[CoversClass(\OCA\OpenRegister\BackgroundJob\Support\FlowClaimReaper::class)]
final class FlowClaimReaperTest extends TestCase {

	/** @var FlowRunMapperInterface&MockObject */
	private FlowRunMapperInterface $runs;

	/** @var FlowClaimMapperInterface&MockObject */
	private FlowClaimMapperInterface $claims;

	/** @var FlowStreamMapperInterface&MockObject */
	private FlowStreamMapperInterface $streams;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private FlowRun $run;

	private FlowStream $stream;

	/**
	 * A running run with one running stream.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->runs = $this->createMock(FlowRunMapperInterface::class);
		$this->claims = $this->createMock(FlowClaimMapperInterface::class);
		$this->streams = $this->createMock(FlowStreamMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->run = new FlowRun();
		$this->run->setUuid('run-1');
		$this->run->setFlowId('flow-1');
		$this->run->setStatus(FlowRun::STATUS_RUNNING);
		$this->run->setResumeAt(new DateTime('2026-12-25'));
		$this->runs->method('findByUuid')->with('run-1')->willReturn($this->run);
		$this->runs->method('update')->willReturnArgument(0);

		$this->stream = $this->stream('s-1', FlowRun::STATUS_RUNNING);
		$this->streams->method('findByRunAndStream')->willReturnCallback(
			fn (string $runUuid, string $streamId): ?FlowStream => $streamId === 's-1' ? $this->stream : null
		);
		$this->streams->method('update')->willReturnArgument(0);
	}//end setUp()

	/**
	 * A stream of run-1.
	 *
	 * @param string $id The stream id.
	 * @param string $status Its status.
	 *
	 * @return FlowStream
	 */
	private function stream(string $id, string $status): FlowStream {
		$stream = new FlowStream();
		$stream->setRunUuid('run-1');
		$stream->setStreamId($id);
		$stream->setStatus($status);

		return $stream;
	}//end stream()

	/**
	 * The reaper, optionally with a flow whose step "work" has the given error policy.
	 *
	 * @param string|null $onError The step's onError, or null for no flow locator.
	 *
	 * @return FlowClaimReaper
	 */
	private function reaper(?string $onError = null): FlowClaimReaper {
		$flows = null;
		if ($onError !== null) {
			$flows = $this->createMock(FlowLocatorInterface::class);
			$flows->method('resolveFlow')->with('flow-1')->willReturn(['nodes' => [['id' => 'work', 'type' => 'openregister.http', 'onError' => $onError]]]);
		}

		return new FlowClaimReaper(runs: $this->runs, claims: $this->claims, streams: $this->streams, flows: $flows, logger: $this->logger);
	}//end reaper()

	/**
	 * The claim pass "dead" left on stream s-1 at the given step.
	 *
	 * @param string|null $transition The step.
	 * @param string|null $streamId The stream.
	 *
	 * @return AbandonedFlowClaim
	 */
	private function abandoned(?string $transition = 'work', ?string $streamId = 's-1'): AbandonedFlowClaim {
		$claim = new FlowClaim();
		$claim->setRunUuid('run-1');
		$claim->setOwner('dead');
		$claim->setStreamId($streamId);
		$claim->setTransition($transition);

		return new AbandonedFlowClaim(claim: $claim, reap: new FlowReapRun(now: new DateTime('2026-12-26 03:00:00'), minutes: 75));
	}//end abandoned()

	/**
	 * Without a flow locator the claim is released, the branch and the run fail, and it is logged.
	 *
	 * @return void
	 */
	public function testTheBranchAndTheRunFail(): void {
		$abandoned = $this->abandoned();
		$this->claims->expects($this->once())->method('releaseByOwner')->with('run-1', 'dead');
		$this->runs->expects($this->once())->method('update')->with($this->run);
		$this->streams->expects($this->never())->method('findByRun');
		$this->logger->expects($this->once())->method('warning')->with(
			'[FlowRunWorker] Released an abandoned place claim and failed its branch',
			$this->callback(static fn (array $context): bool => $context['run'] === 'run-1' && $context['stream'] === 's-1'
				&& $context['transition'] === 'work' && $context['owner'] === 'dead')
		);

		$this->reaper()->reap($abandoned);

		$this->assertSame(FlowRun::STATUS_FAILED, $this->stream->getStatus());
		$this->assertSame($abandoned->error, $this->stream->getError());
		$this->assertSame('2026-12-26 03:00:00', $this->stream->getUpdated()->format('Y-m-d H:i:s'));
		$this->assertSame(FlowRun::STATUS_FAILED, $this->run->getStatus());
		$this->assertSame($abandoned->error, $this->run->getError());
		$this->assertNull($this->run->getResumeAt());
		$this->assertSame('2026-12-26 03:00:00', $this->run->getUpdated()->format('Y-m-d H:i:s'));
	}//end testTheBranchAndTheRunFail()

	/**
	 * A branch whose stream row is gone still fails the run.
	 *
	 * @return void
	 */
	public function testAMissingStreamStillFailsTheRun(): void {
		$this->streams->expects($this->never())->method('update');

		$this->reaper()->reap($this->abandoned(streamId: 's-gone'));

		$this->assertSame(FlowRun::STATUS_FAILED, $this->run->getStatus());
		$this->assertSame(FlowRun::STATUS_RUNNING, $this->stream->getStatus());
	}//end testAMissingStreamStillFailsTheRun()

	/**
	 * A step that continues on error, with a sibling still live, re-arms the run instead of failing it.
	 *
	 * @return void
	 */
	public function testAContinuingStepWithALiveSiblingRearmsTheRun(): void {
		$this->streams->method('findByRun')->with('run-1')->willReturn([
			$this->stream,
			$this->stream('s-2', FlowRun::STATUS_COMPLETED),
			$this->stream('s-3', FlowRun::STATUS_RUNNING),
		]);

		$this->reaper('continue')->reap($this->abandoned());

		$this->assertSame(FlowRun::STATUS_FAILED, $this->stream->getStatus());
		$this->assertSame(FlowRun::STATUS_QUEUED, $this->run->getStatus());
		$this->assertNull($this->run->getError());
		$this->assertNull($this->run->getResumeAt());
	}//end testAContinuingStepWithALiveSiblingRearmsTheRun()

	/**
	 * A continuing step whose other branches have all ended fails the run, even when its own stream still reads as running.
	 *
	 * @return void
	 */
	public function testAContinuingStepWithoutALiveSiblingFailsTheRun(): void {
		$this->streams->method('findByRun')->willReturn([
			$this->stream('s-1', FlowRun::STATUS_RUNNING),
			$this->stream('s-2', FlowRun::STATUS_COMPLETED),
		]);

		$this->reaper('continue')->reap($this->abandoned());

		$this->assertSame(FlowRun::STATUS_FAILED, $this->run->getStatus());
	}//end testAContinuingStepWithoutALiveSiblingFailsTheRun()

	/**
	 * A step that stops on error, or a claim without a step, fails the run whatever its siblings do.
	 *
	 * @return void
	 */
	public function testAStoppingStepOrNoStepFailsTheRun(): void {
		$this->streams->method('findByRun')->willReturn([$this->stream, $this->stream('s-3', FlowRun::STATUS_RUNNING)]);

		$this->reaper('stop')->reap($this->abandoned());
		$this->assertSame(FlowRun::STATUS_FAILED, $this->run->getStatus());

		// A claim without a step does not pick up a node whose id is blank.
		$flows = $this->createMock(FlowLocatorInterface::class);
		$flows->method('resolveFlow')->willReturn(['nodes' => [['id' => ' ', 'type' => 'openregister.http', 'onError' => 'continue']]]);
		$this->run->setStatus(FlowRun::STATUS_RUNNING);
		(new FlowClaimReaper(runs: $this->runs, claims: $this->claims, streams: $this->streams, flows: $flows, logger: $this->logger))
			->reap($this->abandoned(transition: null));
		$this->assertSame(FlowRun::STATUS_FAILED, $this->run->getStatus());
	}//end testAStoppingStepOrNoStepFailsTheRun()

	/**
	 * A flow that does not resolve, or fails to, fails the run and is saved, without an error logged.
	 *
	 * @return void
	 */
	public function testAnUnresolvableFlowFailsTheRun(): void {
		$this->streams->method('findByRun')->willReturn([$this->stream, $this->stream('s-3', FlowRun::STATUS_RUNNING)]);
		$this->logger->expects($this->never())->method('error');
		$this->runs->expects($this->exactly(2))->method('update');
		foreach ([null, new RuntimeException('gone')] as $answer) {
			$flows = $this->createMock(FlowLocatorInterface::class);
			if ($answer === null) {
				$flows->method('resolveFlow')->willReturn(null);
			} else {
				$flows->method('resolveFlow')->willThrowException($answer);
			}

			$this->run->setStatus(FlowRun::STATUS_RUNNING);
			(new FlowClaimReaper(runs: $this->runs, claims: $this->claims, streams: $this->streams, flows: $flows, logger: $this->logger))
				->reap($this->abandoned());

			$this->assertSame(FlowRun::STATUS_FAILED, $this->run->getStatus());
		}
	}//end testAnUnresolvableFlowFailsTheRun()

	/**
	 * A replay-safe sliced step is recovered by the crash recovery and the run is not failed.
	 *
	 * @return void
	 */
	public function testAReplaySafeSliceIsRecoveredInstead(): void {
		$this->run->setContext(['resumeState' => ['pages' => ['index' => 4, 'cursor' => 'c-4', 'progress' => ['slices' => 1]]]]);
		$flows = $this->createMock(FlowLocatorInterface::class);
		$flows->method('resolveFlow')->willReturn(
			['nodes' => [['id' => 'pages', 'type' => 'openregister.iterate', 'config' => ['passesPerRun' => 20, 'collect' => false, 'replaySafe' => true]]]]
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'[FlowRunWorker] Released an abandoned place claim at a replay-safe sliced step',
			$this->callback(static fn (array $context): bool => $context['transition'] === 'pages')
		);

		(new FlowClaimReaper(runs: $this->runs, claims: $this->claims, streams: $this->streams, flows: $flows, logger: $this->logger))
			->reap($this->abandoned(transition: 'pages'));

		$this->assertSame(FlowRun::STATUS_SUSPENDED, $this->run->getStatus());
		$this->assertSame(FlowRun::STATUS_SUSPENDED, $this->stream->getStatus());
	}//end testAReplaySafeSliceIsRecoveredInstead()

	/**
	 * A failure while reaping is logged, never thrown.
	 *
	 * @return void
	 */
	public function testAFailureWhileReapingIsLogged(): void {
		$this->claims->method('releaseByOwner')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')->with(
			'[FlowRunWorker] Could not reap an abandoned claim',
			$this->callback(static fn (array $context): bool => $context['run'] === 'run-1' && $context['error'] === 'db down')
		);
		$this->runs->expects($this->never())->method('update');

		$this->reaper()->reap($this->abandoned());
	}//end testAFailureWhileReapingIsLogged()
}//end class
