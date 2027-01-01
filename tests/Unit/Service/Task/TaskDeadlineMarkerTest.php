<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\Task\TaskDueSoonWarning;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A deadline's marker is the moment in UTC to the second, so the same moment
 * read in another zone gives the same marker and a warning is sent once.
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-a-task-nearing-its-deadline-warns-its-assignee-once
 */
#[CoversClass(TaskDueSoonWarning::class)]
final class TaskDeadlineMarkerTest extends TestCase {

	public function testTheMarkerIsTheMomentInUtc(): void {
		$deadline = new DateTimeImmutable('2027-03-12 17:00:00', new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame('2027-03-12T16:00:00+00:00', TaskDueSoonWarning::deadlineMarker(deadline: $deadline));
	}//end testTheMarkerIsTheMomentInUtc()

	public function testTheSameMomentInAnotherZoneGivesTheSameMarker(): void {
		$summer = new DateTimeImmutable('2027-07-01 09:30:00', new DateTimeZone('Europe/Amsterdam'));
		$newYork = $summer->setTimezone(new DateTimeZone('America/New_York'));

		$this->assertSame('2027-07-01T07:30:00+00:00', TaskDueSoonWarning::deadlineMarker(deadline: $newYork));
		$this->assertSame(TaskDueSoonWarning::deadlineMarker(deadline: $summer), TaskDueSoonWarning::deadlineMarker(deadline: $newYork));
	}//end testTheSameMomentInAnotherZoneGivesTheSameMarker()

	public function testFractionsOfASecondAreDroppedAndAMutableDateIsLeftAlone(): void {
		$deadline = new DateTime('2027-03-12 16:00:00.750000', new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame('2027-03-12T15:00:00+00:00', TaskDueSoonWarning::deadlineMarker(deadline: $deadline));
		$this->assertSame('Europe/Amsterdam', $deadline->getTimezone()->getName());
	}//end testFractionsOfASecondAreDroppedAndAMutableDateIsLeftAlone()
}//end class
