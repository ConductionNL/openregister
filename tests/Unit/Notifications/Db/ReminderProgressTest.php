<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Db;

use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use PHPUnit\Framework\TestCase;

/**
 * A reminder's progress moves on by sending or by stopping, never in place.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class ReminderProgressTest extends TestCase {

	public function testStoppingKeepsTheFingerprintAndTheSentCount(): void {
		$running = new ReminderProgress(fingerprint: 'abc', sent: 2);

		$stopped = $running->stoppedBy(reason: 'stopWhen {"status":"closed"}');

		$this->assertSame('abc', $stopped->fingerprint);
		$this->assertSame(2, $stopped->sent);
		$this->assertSame('stopWhen {"status":"closed"}', $stopped->stopped);
		$this->assertNull($running->stopped, 'the original progress is not changed');
	}//end testStoppingKeepsTheFingerprintAndTheSentCount()

	public function testSendingCountsTheSequenceAndRunsAgain(): void {
		$stored = new ReminderProgress(fingerprint: 'abc', sent: 1, stopped: 'an older stop');

		$sent = $stored->sentAs(sequence: 2);

		$this->assertSame('abc', $sent->fingerprint);
		$this->assertSame(2, $sent->sent);
		$this->assertNull($sent->stopped);
		$this->assertSame(1, $stored->sent, 'the original progress is not changed');
	}//end testSendingCountsTheSequenceAndRunsAgain()
}//end class
