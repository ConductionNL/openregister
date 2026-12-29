<?php

/**
 * PendingReviewSelection: which entries still wait on their reviewer, and the row a reminder shows.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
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

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Archival\PendingReviewQuery;
use OCA\OpenRegister\Service\Archival\PendingReviewEntries;
use OCA\OpenRegister\Service\Archival\PendingReviewSelection;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PendingReviewSelection.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
class PendingReviewSelectionTest extends TestCase {
	/**
	 * The selection under test.
	 *
	 * @var PendingReviewSelection
	 */
	private PendingReviewSelection $selection;

	/**
	 * Build the selection.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->selection = new PendingReviewSelection();
	}//end setUp()

	/**
	 * Four entries: open for alice, answered, unassigned, open for bob.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function entries(): array {
		return [
			['uuid' => 'e1', 'title' => 'Case 1', 'reviewer' => 'alice', 'assignedAt' => '2026-12-01T10:00:00+00:00', 'archiefactiedatum' => '2026-01-01', 'classification' => 'B1'],
			['uuid' => 'e2', 'reviewer' => 'alice', 'decision' => ['answer' => 'destroy']],
			['uuid' => 'e3', 'reviewer' => '  '],
			['uuid' => 'e4', 'reviewer' => 'bob', 'assignedAt' => '2026-12-20T10:00:00+00:00'],
		];
	}//end entries()

	/**
	 * Only assigned, unanswered entries are pending, each naming its list.
	 *
	 * @return void
	 */
	public function testOnlyAssignedUnansweredEntriesArePending(): void {
		$rows = $this->selection->select(
			list: new PendingReviewEntries(entries: $this->entries(), status: 'in_review'),
			query: new PendingReviewQuery(listUuid: 'list-1', reviewer: null, waitingSince: null)
		);

		$this->assertSame(['e1', 'e4'], array_column($rows, 'uuid'));
		$this->assertSame(
			[
				'list' => 'list-1',
				'listStatus' => 'in_review',
				'uuid' => 'e1',
				'title' => 'Case 1',
				'reviewer' => 'alice',
				'assignedAt' => '2026-12-01T10:00:00+00:00',
				'archiefactiedatum' => '2026-01-01',
				'classification' => 'B1',
			],
			$rows[0]
		);
		$this->assertSame('e4', $rows[1]['title']);
	}//end testOnlyAssignedUnansweredEntriesArePending()

	/**
	 * A reviewer sees only their own entries.
	 *
	 * @return void
	 */
	public function testReviewerSeesOnlyTheirOwnEntries(): void {
		$rows = $this->selection->select(
			list: new PendingReviewEntries(entries: $this->entries(), status: null),
			query: new PendingReviewQuery(listUuid: 'list-1', reviewer: 'bob', waitingSince: null)
		);

		$this->assertSame(['e4'], array_column($rows, 'uuid'));
	}//end testReviewerSeesOnlyTheirOwnEntries()

	/**
	 * With a cutoff, an entry assigned after it is left out; one with no readable assignment time counts as waiting.
	 *
	 * @return void
	 */
	public function testCutoffLeavesOutRecentAssignments(): void {
		$entries   = $this->entries();
		$entries[] = ['uuid' => 'e5', 'reviewer' => 'carol'];
		$entries[] = ['uuid' => 'e6', 'reviewer' => 'carol', 'assignedAt' => 'not a date'];

		$rows = $this->selection->select(
			list: new PendingReviewEntries(entries: $entries, status: null),
			query: new PendingReviewQuery(listUuid: 'list-1', reviewer: null, waitingSince: new DateTimeImmutable('2026-12-10T00:00:00+00:00'))
		);

		$this->assertSame(['e1', 'e5', 'e6'], array_column($rows, 'uuid'));
	}//end testCutoffLeavesOutRecentAssignments()

	/**
	 * An entry assigned exactly at the cutoff counts as waiting.
	 *
	 * @return void
	 */
	public function testEntryAssignedAtTheCutoffCounts(): void {
		$rows = $this->selection->select(
			list: new PendingReviewEntries(entries: [['uuid' => 'e1', 'reviewer' => 'alice', 'assignedAt' => '2026-12-10T00:00:00+00:00']], status: null),
			query: new PendingReviewQuery(listUuid: 'list-1', reviewer: null, waitingSince: new DateTimeImmutable('2026-12-10T00:00:00+00:00'))
		);

		$this->assertCount(1, $rows);
	}//end testEntryAssignedAtTheCutoffCounts()

	/**
	 * The reviewer of an entry is a non-blank string, or null.
	 *
	 * @return void
	 */
	public function testReviewerOf(): void {
		$this->assertSame('alice', $this->selection->reviewerOf(entry: ['reviewer' => 'alice']));
		$this->assertNull($this->selection->reviewerOf(entry: ['reviewer' => '   ']));
		$this->assertNull($this->selection->reviewerOf(entry: ['reviewer' => 42]));
		$this->assertNull($this->selection->reviewerOf(entry: []));
	}//end testReviewerOf()
}//end class
