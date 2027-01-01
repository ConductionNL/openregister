<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionSubject;
use PHPUnit\Framework\TestCase;

/**
 * Pins what a report condition is evaluated against: the row as given and
 * the single "today" the whole report is rendered for.
 */
final class ReportConditionSubjectTest extends TestCase {

	public function testItCarriesTheRowAndTheReportsToday(): void {
		$today   = new DateTimeImmutable('2026-12-27');
		$subject = new ReportConditionSubject(row: ['status' => 'open', 'amount' => 12], today: $today);

		$this->assertSame(['status' => 'open', 'amount' => 12], $subject->row);
		$this->assertSame($today, $subject->today);
	}
}
