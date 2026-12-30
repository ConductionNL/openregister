<?php

/**
 * Unit tests for ReminderSighting.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Db;

use DateTime;
use OCA\OpenRegister\Notifications\Db\DedupeSighting;
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Notifications\Db\ReminderSighting;
use PHPUnit\Framework\TestCase;

/**
 * The sighting keeps the progress and the sighting it was given.
 */
class ReminderSightingTest extends TestCase {

	/**
	 * Both parts come back as given.
	 *
	 * @return void
	 */
	public function testKeepsTheProgressAndTheSighting(): void {
		$progress = new ReminderProgress(fingerprint: 'fp-1', sent: 2, stopped: 'closed');
		$seen     = new DedupeSighting(fingerprint: 'fp-1', now: new DateTime('2027-03-16T06:00:00Z'), dispatched: false);

		$sighting = new ReminderSighting(progress: $progress, seen: $seen);

		$this->assertSame(expected: $progress, actual: $sighting->progress);
		$this->assertSame(expected: $seen, actual: $sighting->seen);
		$this->assertSame(expected: 2, actual: $sighting->progress->sent);
		$this->assertFalse(condition: $sighting->seen->dispatched);
	}//end testKeepsTheProgressAndTheSighting()
}//end class
