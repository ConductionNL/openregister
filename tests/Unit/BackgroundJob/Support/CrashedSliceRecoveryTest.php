<?php

/**
 * The claim reaper parks a replay-safe sliced step's stream again instead of failing it, and fails it on the third crash.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-iteration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use DateTime;
use OCA\OpenRegister\BackgroundJob\Support\AbandonedFlowClaim;
use OCA\OpenRegister\BackgroundJob\Support\CrashedSliceRecovery;
use OCA\OpenRegister\BackgroundJob\Support\FlowReapRun;
use OCA\OpenRegister\Db\FlowClaim;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowLocatorInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\BackgroundJob\Support\CrashedSliceRecovery::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\CrashedSliceResume::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\AbandonedFlowClaim::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\FlowReapRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowClaim::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowStream::class)]
class CrashedSliceRecoveryTest extends TestCase {

	private FlowRun $run;

	private FlowStream $stream;

	private function recovery(bool $replaySafe): CrashedSliceRecovery {
		$config = ['passesPerRun' => 20, 'collect' => false];
		if ($replaySafe === true) {
			$config['replaySafe'] = true;
		}

		$flows = $this->createMock(FlowLocatorInterface::class);
		$flows->method('resolveFlow')->willReturn(['nodes' => [['id' => 'pages', 'type' => 'openregister.iterate', 'config' => $config]]]);

		$runs = $this->createMock(FlowRunMapperInterface::class);
		$runs->method('findByUuid')->willReturn($this->run);
		$runs->method('update')->willReturnArgument(0);

		$streams = $this->createMock(FlowStreamMapperInterface::class);
		$streams->method('findByRunAndStream')->willReturn($this->stream);
		$streams->method('update')->willReturnArgument(0);

		return new CrashedSliceRecovery(runs: $runs, streams: $streams, flows: $flows);
	}//end recovery()

	private function abandoned(): AbandonedFlowClaim {
		$claim = new FlowClaim();
		$claim->setRunUuid('run-1');
		$claim->setOwner('dead-pass');
		$claim->setStreamId('s-1');
		$claim->setTransition('pages');

		return new AbandonedFlowClaim(claim: $claim, reap: new FlowReapRun(now: new DateTime('2026-12-26 03:00:00'), minutes: 75));
	}//end abandoned()

	protected function setUp(): void {
		$this->run = new FlowRun();
		$this->run->setUuid('run-1');
		$this->run->setFlowId('flow-1');
		$this->run->setStatus(FlowRun::STATUS_RUNNING);
		$this->run->setContext(
			['resumeState' => ['pages' => ['index' => 240, 'cursor' => 'c-240', 'progress' => ['slices' => 12]]]]
		);
		$this->stream = new FlowStream();
		$this->stream->setRunUuid('run-1');
		$this->stream->setStreamId('s-1');
		$this->stream->setStatus(FlowRun::STATUS_RUNNING);
	}//end setUp()

	public function testACrashCostsOneSlice(): void {
		$this->assertTrue($this->recovery(replaySafe: true)->recover(abandoned: $this->abandoned()));

		$this->assertSame(FlowRun::STATUS_SUSPENDED, $this->stream->getStatus());
		$this->assertNull($this->stream->getError());
		$this->assertSame('2026-12-26 03:00:00', $this->stream->getResumeAt()->format('Y-m-d H:i:s'));
		$this->assertSame(FlowRun::STATUS_SUSPENDED, $this->run->getStatus());
		$this->assertNull($this->run->getError());
		$this->assertSame('2026-12-26 03:00:00', $this->run->getResumeAt()->format('Y-m-d H:i:s'));
		$slot = $this->run->getContext()['resumeState']['pages'];
		$this->assertSame(240, $slot['index']);
		$this->assertSame('c-240', $slot['cursor']);
		$this->assertSame(['index' => 240, 'count' => 1], $slot['crashes']);
	}//end testACrashCostsOneSlice()

	public function testAStepThatIsNotReplaySafeIsLeftToTheReaper(): void {
		$this->assertFalse($this->recovery(replaySafe: false)->recover(abandoned: $this->abandoned()));

		$this->assertSame(FlowRun::STATUS_RUNNING, $this->stream->getStatus());
		$this->assertSame(FlowRun::STATUS_RUNNING, $this->run->getStatus());
	}//end testAStepThatIsNotReplaySafeIsLeftToTheReaper()

	public function testTheThirdCrashFailsTheStreamAndTheRun(): void {
		$context = $this->run->getContext();
		$context['resumeState']['pages']['crashes'] = ['index' => 240, 'count' => 2];
		$this->run->setContext($context);

		$this->assertTrue($this->recovery(replaySafe: true)->recover(abandoned: $this->abandoned()));

		$this->assertSame(FlowRun::STATUS_FAILED, $this->stream->getStatus());
		$this->assertSame(FlowRun::STATUS_FAILED, $this->run->getStatus());
		$this->assertNull($this->run->getResumeAt());
		$this->assertStringContainsString('slice 13 of step "pages" (from pass 240) died 3 times', (string)$this->run->getError());
		$this->assertSame($this->run->getError(), $this->stream->getError());
	}//end testTheThirdCrashFailsTheStreamAndTheRun()
}//end class
