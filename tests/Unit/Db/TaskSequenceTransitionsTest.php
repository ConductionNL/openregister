<?php

/**
 * Direct tests for TaskSequence::openNow() and TaskSequence::closeAs(): opening stamps the running status and
 * the open moment, closing records status, outcome and the close moment.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\TaskSequence;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\TaskSequence::class)]
final class TaskSequenceTransitionsTest extends TestCase {

	/**
	 * Opening sets the running status and stamps the open moment, leaving the close fields alone.
	 *
	 * @return void
	 */
	public function testOpenNowStampsRunningAndTheOpenMoment(): void {
		$sequence = new TaskSequence();
		$before   = time();

		$sequence->openNow();

		$this->assertSame(TaskSequence::STATUS_RUNNING, $sequence->getStatus());
		$this->assertInstanceOf(DateTime::class, $sequence->getOpenedAt());
		$this->assertGreaterThanOrEqual($before, $sequence->getOpenedAt()->getTimestamp());
		$this->assertLessThanOrEqual(time(), $sequence->getOpenedAt()->getTimestamp());
		$this->assertNull($sequence->getClosedAt());
		$this->assertNull($sequence->getOutcome());
		$this->assertArrayHasKey('status', $sequence->getUpdatedFields());
		$this->assertArrayHasKey('openedAt', $sequence->getUpdatedFields());
	}

	/**
	 * Closing records the given status and outcome and stamps the close moment, keeping the open moment.
	 *
	 * @return void
	 */
	public function testCloseAsRecordsStatusOutcomeAndTheCloseMoment(): void {
		$sequence = new TaskSequence();
		$sequence->openNow();
		$opened = $sequence->getOpenedAt();
		$before = time();

		$sequence->closeAs(TaskSequence::STATUS_REJECTED, 'rejected-by-reviewer');

		$this->assertSame(TaskSequence::STATUS_REJECTED, $sequence->getStatus());
		$this->assertSame('rejected-by-reviewer', $sequence->getOutcome());
		$this->assertInstanceOf(DateTime::class, $sequence->getClosedAt());
		$this->assertGreaterThanOrEqual($before, $sequence->getClosedAt()->getTimestamp());
		$this->assertLessThanOrEqual(time(), $sequence->getClosedAt()->getTimestamp());
		$this->assertSame($opened, $sequence->getOpenedAt());
		$this->assertArrayHasKey('outcome', $sequence->getUpdatedFields());
		$this->assertArrayHasKey('closedAt', $sequence->getUpdatedFields());
	}

	/**
	 * Closing takes the status as given; it does not check it against the terminal set.
	 *
	 * @return void
	 */
	public function testCloseAsTakesTheStatusAsGiven(): void {
		$sequence = new TaskSequence();

		$sequence->closeAs(TaskSequence::STATUS_COMPLETED, '');

		$this->assertSame(TaskSequence::STATUS_COMPLETED, $sequence->getStatus());
		$this->assertSame('', $sequence->getOutcome());
		$this->assertNull($sequence->getOpenedAt());
	}
}//end class
