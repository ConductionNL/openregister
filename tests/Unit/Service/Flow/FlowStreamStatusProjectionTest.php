<?php

/**
 * FlowStreamStatusProjection: the run status its streams project, and the earliest wake of a parked stream.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Service\Flow\FlowStreamStatusProjection;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for FlowStreamStatusProjection.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
 */
class FlowStreamStatusProjectionTest extends TestCase {
	/**
	 * The projection under test.
	 *
	 * @var FlowStreamStatusProjection
	 */
	private FlowStreamStatusProjection $projection;

	/**
	 * Build the projection.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->projection = new FlowStreamStatusProjection();
	}//end setUp()

	/**
	 * A stream with the given status and wake time.
	 *
	 * @param string        $status   The stream's status.
	 * @param DateTime|null $resumeAt When it wakes, or null.
	 *
	 * @return FlowStream
	 */
	private function stream(string $status, ?DateTime $resumeAt=null): FlowStream {
		$stream = new FlowStream();
		$stream->setStatus($status);
		$stream->setResumeAt($resumeAt);
		return $stream;
	}//end stream()

	/**
	 * An enabled transition makes the run queued, whatever its streams say.
	 *
	 * @return void
	 */
	public function testEnabledTransitionIsQueued(): void {
		$streams = [$this->stream(status: FlowRun::STATUS_FAILED)];

		$this->assertSame(FlowRun::STATUS_QUEUED, $this->projection->status(streams: $streams, enabled: true));
	}//end testEnabledTransitionIsQueued()

	/**
	 * A parked stream makes the run suspended, before any terminal one.
	 *
	 * @return void
	 */
	public function testParkedStreamIsSuspended(): void {
		$streams = [$this->stream(status: FlowRun::STATUS_FAILED), $this->stream(status: FlowRun::STATUS_SUSPENDED)];

		$this->assertSame(FlowRun::STATUS_SUSPENDED, $this->projection->status(streams: $streams, enabled: false));
	}//end testParkedStreamIsSuspended()

	/**
	 * The most severe terminal status wins: failed, dead letter, stopped, completed.
	 *
	 * @return void
	 */
	public function testSeverestTerminalWins(): void {
		$streams = [
			$this->stream(status: FlowRun::STATUS_COMPLETED),
			$this->stream(status: FlowRun::STATUS_DEAD_LETTER),
			$this->stream(status: FlowRun::STATUS_STOPPED),
		];
		$this->assertSame(FlowRun::STATUS_DEAD_LETTER, $this->projection->status(streams: $streams, enabled: false));

		$streams[] = $this->stream(status: FlowRun::STATUS_FAILED);
		$this->assertSame(FlowRun::STATUS_FAILED, $this->projection->status(streams: $streams, enabled: false));

		$this->assertSame(
			FlowRun::STATUS_STOPPED,
			$this->projection->status(streams: [$this->stream(status: FlowRun::STATUS_STOPPED), $this->stream(status: FlowRun::STATUS_COMPLETED)], enabled: false)
		);
	}//end testSeverestTerminalWins()

	/**
	 * With no terminal stream and nothing enabled or parked, the run is completed.
	 *
	 * @return void
	 */
	public function testNoTerminalStreamIsCompleted(): void {
		$this->assertSame(FlowRun::STATUS_COMPLETED, $this->projection->status(streams: [], enabled: false));
		$this->assertSame(
			FlowRun::STATUS_COMPLETED,
			$this->projection->status(streams: [$this->stream(status: FlowRun::STATUS_RUNNING)], enabled: false)
		);
	}//end testNoTerminalStreamIsCompleted()

	/**
	 * The earliest wake is the smallest wake time of the parked streams.
	 *
	 * @return void
	 */
	public function testEarliestWakeOfParkedStreams(): void {
		$early = new DateTime('2026-12-27T09:00:00+00:00');
		$late = new DateTime('2026-12-27T12:00:00+00:00');
		$streams = [
			$this->stream(status: FlowRun::STATUS_SUSPENDED, resumeAt: $late),
			$this->stream(status: FlowRun::STATUS_SUSPENDED),
			$this->stream(status: FlowRun::STATUS_RUNNING, resumeAt: new DateTime('2026-12-27T08:00:00+00:00')),
			$this->stream(status: FlowRun::STATUS_SUSPENDED, resumeAt: $early),
		];

		$this->assertSame($early, $this->projection->earliestWake(streams: $streams));
	}//end testEarliestWakeOfParkedStreams()

	/**
	 * No wake when every parked stream waits on a signal.
	 *
	 * @return void
	 */
	public function testNoWakeWhenParkedStreamsWaitOnASignal(): void {
		$streams = [$this->stream(status: FlowRun::STATUS_SUSPENDED), $this->stream(status: FlowRun::STATUS_COMPLETED)];

		$this->assertNull($this->projection->earliestWake(streams: $streams));
	}//end testNoWakeWhenParkedStreamsWaitOnASignal()
}//end class
