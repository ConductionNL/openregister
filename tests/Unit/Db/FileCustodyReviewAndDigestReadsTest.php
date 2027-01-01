<?php

/**
 * Three file-side reads no test ran, on migrated in-memory SQLite tables.
 *
 * OriginalCustodyMapper: a file's latest custody row, whether the file is
 * the original or the published copy, and the scheduled deletions that are
 * due. RedactionReviewMarkMapper: a file's latest review mark. FileDigestMapper:
 * the open digests after an id, for the integrity sweep's keyset paging.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\FileDigestMapper;
use OCA\OpenRegister\Db\OriginalCustody;
use OCA\OpenRegister\Db\OriginalCustodyMapper;
use OCA\OpenRegister\Db\RedactionReviewMarkMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\OriginalCustodyMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\RedactionReviewMarkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FileDigestMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\FileDigest::class)]
#[UsesClass(\OCA\OpenRegister\Db\OriginalCustody::class)]
#[UsesClass(\OCA\OpenRegister\Db\RedactionReviewMark::class)]
final class FileCustodyReviewAndDigestReadsTest extends TestCase {

	private const CUSTODY = 'openregister_custody';

	private const MARKS = 'openregister_redaction_review_marks';

	/**
	 * The migrated in-memory database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: [self::CUSTODY, self::MARKS, FileDigestMapper::TABLE]);
	}//end setUp()

	private function custody(int $id, int $original, int $copy, string $status, ?string $deleteAfter): void {
		$this->database->insert(
			self::CUSTODY,
			['id' => $id, 'original_file_id' => $original, 'copy_file_id' => $copy, 'status' => $status, 'delete_after' => $deleteAfter]
		);
	}//end custody()

	public function testAFilesLatestCustodyIsFoundFromTheOriginalOrTheCopy(): void {
		$this->custody(1, 10, 20, 'scheduled', null);
		$this->custody(2, 10, 21, 'deleted', null);
		$this->custody(3, 11, 22, 'scheduled', null);
		$mapper = new OriginalCustodyMapper($this->database->idbConnection());

		$this->assertSame(2, $mapper->findLatestForFile(10)?->getId(), 'two rows name original 10; the newest wins');
		$this->assertSame(3, $mapper->findLatestForFile(22)?->getId(), 'the published copy finds its row too');
		$this->assertNull($mapper->findLatestForFile(99));
	}//end testAFilesLatestCustodyIsFoundFromTheOriginalOrTheCopy()

	public function testDueDeletionsAreScheduledRowsPastTheirDateSoonestFirst(): void {
		$this->custody(1, 10, 20, 'scheduled', '2026-12-03 00:00:00');
		$this->custody(2, 11, 21, 'scheduled', '2026-11-01 00:00:00');
		$this->custody(3, 12, 22, 'deleted', '2026-10-01 00:00:00');
		$this->custody(4, 13, 23, 'scheduled', null);
		$this->custody(5, 14, 24, 'scheduled', '2027-01-01 00:00:00');
		$this->custody(6, 15, 25, 'scheduled', '2026-11-01 00:00:00');
		$mapper = new OriginalCustodyMapper($this->database->idbConnection());

		$due = array_map(static fn (OriginalCustody $row): int => (int) $row->getId(), $mapper->findDue(new DateTime('2026-12-06 12:00:00')));

		$this->assertSame([2, 6, 1], $due, 'a deleted row, one without a date and a future one stay out; id breaks the tie');
		$this->assertCount(1, $mapper->findDue(new DateTime('2026-12-06'), 1));
	}//end testDueDeletionsAreScheduledRowsPastTheirDateSoonestFirst()

	public function testAFilesLatestReviewMarkIsTheLastChecked(): void {
		$marks = [
			[1, 7, '2026-12-01 09:00:00'],
			[2, 7, '2026-12-03 09:00:00'],
			[3, 7, '2026-12-03 09:00:00'],
			[4, 7, '2026-12-02 09:00:00'],
			[5, 8, '2026-12-05 09:00:00'],
		];
		foreach ($marks as [$id, $file, $checked]) {
			$this->database->insert(
				self::MARKS,
				['id' => $id, 'file_id' => $file, 'run_fingerprint' => 'fp-' . $id, 'checked_by' => 'alice', 'checked_at' => $checked]
			);
		}

		$mapper = new RedactionReviewMarkMapper($this->database->idbConnection());

		$latest = $mapper->findLatestForFile(7);
		$this->assertSame(3, $latest?->getId(), 'the newest check, the higher id breaking the tie');
		$this->assertSame('fp-3', $latest?->getRunFingerprint());
		$this->assertNull($mapper->findLatestForFile(9));
	}//end testAFilesLatestReviewMarkIsTheLastChecked()

	public function testOpenDigestsAfterAnIdAreReadInIdOrderWithinTheLimit(): void {
		$digests = [[1, null], [2, '2026-12-01 09:00:00'], [3, null], [4, null], [5, null]];
		foreach ($digests as [$id, $unpublished]) {
			$this->database->insert(
				FileDigestMapper::TABLE,
				[
					'id'             => $id,
					'uuid'           => 'd-' . $id,
					'file_id'        => (40 + $id),
					'sha256'         => str_repeat('a', 64),
					'size'           => 1,
					'published_at'   => '2026-11-01 09:00:00',
					'unpublished_at' => $unpublished,
				]
			);
		}

		$mapper = new FileDigestMapper($this->database->idbConnection());
		$ids    = static fn (array $rows): array => array_map(static fn (FileDigest $d): int => (int) $d->getId(), $rows);

		$this->assertSame([3, 4], $ids($mapper->findOpenAfter(1, 2)), 'closed digest 2 is skipped; the limit holds');
		$this->assertSame([5], $ids($mapper->findOpenAfter(4, 10)), 'the id itself is not repeated');
		$this->assertSame([], $mapper->findOpenAfter(5, 10));
	}//end testOpenDigestsAfterAnIdAreReadInIdOrderWithinTheLimit()
}//end class
