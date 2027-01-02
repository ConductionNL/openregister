<?php

/**
 * CalendarFeedWork: one piece of calendar feed work and its name for the log.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calendar;

use OCA\OpenRegister\Service\Calendar\CalendarFeedWork;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins what a CalendarFeedWork carries.
 */
#[CoversClass(CalendarFeedWork::class)]
class CalendarFeedWorkTest extends TestCase {

	/**
	 * The work keeps its name and runs the very closure it was given.
	 *
	 * @return void
	 */
	public function testCarriesItsNameAndRunsItsWork(): void {
		$work = new CalendarFeedWork(what: 'Feed render', run: static fn (): string => 'BEGIN:VCALENDAR');

		$this->assertSame('Feed render', $work->what);
		$this->assertSame('BEGIN:VCALENDAR', ($work->run)());
	}//end testCarriesItsNameAndRunsItsWork()
}//end class
