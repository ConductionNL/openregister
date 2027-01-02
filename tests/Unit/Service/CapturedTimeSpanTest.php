<?php

/**
 * Unit tests for CapturedTimeSpan.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\CapturedTime;
use OCA\OpenRegister\Service\CapturedTimeSpan;
use PHPUnit\Framework\TestCase;

/**
 * The start and length of a span reach the captured time, and its end follows from them.
 */
class CapturedTimeSpanTest extends TestCase {
	/**
	 * The captured time takes its start and minutes from the span and ends that many minutes later.
	 *
	 * @return void
	 */
	public function testCapturedTimeReadsStartAndMinutesFromItsSpan(): void {
		$start = new DateTimeImmutable('2026-12-01 13:00:00', new DateTimeZone('UTC'));
		$time  = new CapturedTime(span: new CapturedTimeSpan(start: $start, durationMinutes: 90), note: 'Intake', taskName: 'Zaak 7');

		$this->assertSame([$start, 90], [$time->start, $time->durationMinutes]);
		$this->assertSame('2026-12-01 14:30:00', $time->end()->format('Y-m-d H:i:s'));
		$this->assertSame(CapturedTime::DEFAULT_PROJECT, $time->projectName);
	}//end testCapturedTimeReadsStartAndMinutesFromItsSpan()
}//end class
