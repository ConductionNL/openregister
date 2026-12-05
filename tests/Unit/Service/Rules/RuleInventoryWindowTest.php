<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use DateTime;
use OCA\OpenRegister\Db\RuleRunSummary;
use OCA\OpenRegister\Service\Rules\RuleDescriptor;
use OCA\OpenRegister\Service\Rules\RuleInventoryWindow;
use OCA\OpenRegister\Service\Rules\RuleOrigin;
use PHPUnit\Framework\TestCase;

/**
 * One inventory row per rule: never-run defaults, the last run merged in, and whether it ran inside the idle window.
 */
class RuleInventoryWindowTest extends TestCase {
	/**
	 * A fixed "now".
	 *
	 * @return DateTime
	 */
	private function now(): DateTime {
		return new DateTime(datetime: '2026-12-05T12:00:00+00:00');
	}//end now()

	/**
	 * A rule on schema case.
	 *
	 * @return RuleDescriptor
	 */
	private function descriptor(): RuleDescriptor {
		return new RuleDescriptor(origin: new RuleOrigin(kind: 'validation', schemaSlug: 'case', key: 'deadline', source: 'x-rules.deadline'),
			label: 'Deadline');
	}//end descriptor()

	/**
	 * A summary that last ran at the given moment.
	 *
	 * @param string|null $lastRun The last run, or null.
	 *
	 * @return RuleRunSummary
	 */
	private function summary(?string $lastRun): RuleRunSummary {
		$summary = new RuleRunSummary();
		$summary->setRuleId('other-id');
		$summary->setSchemaSlug('other-schema');
		$summary->setLastVerdict('pass');
		if ($lastRun !== null) {
			$summary->setLastRun(new DateTime(datetime: $lastRun));
		}

		return $summary;
	}//end summary()

	/**
	 * A rule that never ran carries the never-run fields and the window.
	 *
	 * @return void
	 */
	public function testARuleThatNeverRanHasTheNeverRunFields(): void {
		$row = (new RuleInventoryWindow(idleDays: 30, now: $this->now()))->rowOf(descriptor: $this->descriptor(), summary: null);

		$this->assertNull(actual: $row['lastRun']);
		$this->assertNull(actual: $row['lastVerdict']);
		$this->assertNull(actual: $row['lastError']);
		$this->assertNull(actual: $row['lastErrorAt']);
		$this->assertFalse(condition: $row['ranInsideWindow']);
		$this->assertSame(expected: 30, actual: $row['idleWindowDays']);
		$this->assertSame(expected: $this->descriptor()->getId(), actual: $row['id']);
	}//end testARuleThatNeverRanHasTheNeverRunFields()

	/**
	 * A run inside the window counts; the descriptor's id and schema win over the summary's.
	 *
	 * @return void
	 */
	public function testARunInsideTheWindowCountsAndTheDescriptorKeepsItsIdentity(): void {
		$row = (new RuleInventoryWindow(idleDays: 30, now: $this->now()))->rowOf(descriptor: $this->descriptor(),
			summary: $this->summary(lastRun: '2026-11-20T08:00:00+00:00'));

		$this->assertTrue(condition: $row['ranInsideWindow']);
		$this->assertSame(expected: 'pass', actual: $row['lastVerdict']);
		$this->assertSame(expected: '2026-11-20T08:00:00+00:00', actual: $row['lastRun']);
		$this->assertSame(expected: $this->descriptor()->getId(), actual: $row['id']);
		$this->assertSame(expected: 'case', actual: $row['schema']);
	}//end testARunInsideTheWindowCountsAndTheDescriptorKeepsItsIdentity()

	/**
	 * A run before the cutoff does not count; a run exactly on the cutoff does.
	 *
	 * @return void
	 */
	public function testTheCutoffIsInclusive(): void {
		$window = new RuleInventoryWindow(idleDays: 30, now: $this->now());

		$this->assertFalse(condition: $window->rowOf(descriptor: $this->descriptor(),
			summary: $this->summary(lastRun: '2026-11-05T11:59:59+00:00'))['ranInsideWindow']);
		$this->assertTrue(condition: $window->rowOf(descriptor: $this->descriptor(),
			summary: $this->summary(lastRun: '2026-11-05T12:00:00+00:00'))['ranInsideWindow']);
	}//end testTheCutoffIsInclusive()

	/**
	 * A summary without a last run is not inside the window.
	 *
	 * @return void
	 */
	public function testASummaryWithoutALastRunIsNotInsideTheWindow(): void {
		$row = (new RuleInventoryWindow(idleDays: 30, now: $this->now()))->rowOf(descriptor: $this->descriptor(),
			summary: $this->summary(lastRun: null));

		$this->assertFalse(condition: $row['ranInsideWindow']);
	}//end testASummaryWithoutALastRunIsNotInsideTheWindow()

	/**
	 * A window below one day is one day, and the caller's "now" is not moved.
	 *
	 * @return void
	 */
	public function testTheWindowIsAtLeastOneDayAndNowIsNotMoved(): void {
		$now = $this->now();
		$window = new RuleInventoryWindow(idleDays: 0, now: $now);

		$this->assertSame(expected: 1, actual: $window->rowOf(descriptor: $this->descriptor(), summary: null)['idleWindowDays']);
		$this->assertTrue(condition: $window->rowOf(descriptor: $this->descriptor(),
			summary: $this->summary(lastRun: '2026-12-04T13:00:00+00:00'))['ranInsideWindow']);
		$this->assertFalse(condition: $window->rowOf(descriptor: $this->descriptor(),
			summary: $this->summary(lastRun: '2026-12-04T11:00:00+00:00'))['ranInsideWindow']);
		$this->assertSame(expected: '2026-12-05T12:00:00+00:00', actual: $now->format(format: DATE_ATOM));
	}//end testTheWindowIsAtLeastOneDayAndNowIsNotMoved()
}//end class
