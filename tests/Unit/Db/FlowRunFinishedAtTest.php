<?php

/**
 * Tests for the end time a flow run stores once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRun\FlowRunMapperSupport;
use PHPUnit\Framework\TestCase;

/**
 * A run records the moment it finished once, and later writes leave it alone.
 */
class FlowRunFinishedAtTest extends TestCase {

	/**
	 * A run in a status.
	 *
	 * @param string $status The status.
	 *
	 * @return FlowRun
	 */
	private function runIn(string $status): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus($status);
		return $run;
	}//end runIn()

	/**
	 * A run that reaches a terminal status gets its end time when it is written.
	 *
	 * @return void
	 */
	public function testATerminalRunIsStampedWhenItIsWritten(): void {
		$run = $this->runIn(FlowRun::STATUS_COMPLETED);

		(new FlowRunMapperSupport())->persistable($run);

		$this->assertInstanceOf(DateTime::class, $run->getFinishedAt());
	}//end testATerminalRunIsStampedWhenItIsWritten()

	/**
	 * A run that is still going has no end time.
	 *
	 * @return void
	 */
	public function testARunningRunIsNotStamped(): void {
		$run = $this->runIn(FlowRun::STATUS_RUNNING);

		(new FlowRunMapperSupport())->persistable($run);

		$this->assertNull($run->getFinishedAt());
	}//end testARunningRunIsNotStamped()

	/**
	 * A later write of a finished run leaves the stored end time unchanged.
	 *
	 * @return void
	 */
	public function testALaterWriteLeavesTheEndTimeUnchanged(): void {
		$run   = $this->runIn(FlowRun::STATUS_FAILED);
		$fixed = new DateTime('2026-12-30T11:49:17+00:00');
		$run->setFinishedAt($fixed);

		(new FlowRunMapperSupport())->persistable($run);

		$this->assertSame($fixed, $run->getFinishedAt());
	}//end testALaterWriteLeavesTheEndTimeUnchanged()

	/**
	 * The end time is served on the run, so the run page can read it.
	 *
	 * @return void
	 */
	public function testTheEndTimeIsSerialisedOnTheRun(): void {
		$run = $this->runIn(FlowRun::STATUS_COMPLETED);
		$run->setFinishedAt(new DateTime('2026-12-30T11:49:17+00:00'));

		$json = $run->jsonSerialize();

		$this->assertArrayHasKey('finishedAt', $json);
		$this->assertStringStartsWith('2026-12-30T11:49:17', (string)$json['finishedAt']);
	}//end testTheEndTimeIsSerialisedOnTheRun()
}//end class
