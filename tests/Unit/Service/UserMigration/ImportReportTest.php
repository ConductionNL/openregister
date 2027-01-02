<?php

/**
 * ImportReport: what a user import restored and what it left out.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\UserMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use OCA\OpenRegister\Service\UserMigration\ImportReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
 */
#[CoversClass(\OCA\OpenRegister\Service\UserMigration\ImportReport::class)]
class ImportReportTest extends TestCase {

	public function testAnEmptyReportSaysNothingWasRestoredOrSkipped(): void {
		$report = new ImportReport();

		$this->assertSame([], $report->notRestored());
		$this->assertSame(['OpenRegister: restored 0, not restored 0.'], $report->lines());
	}

	public function testRestoredItemsAreCountedButNotListed(): void {
		$report = new ImportReport();
		$report->restored('bookmarks');
		$report->restored('saved searches');

		$this->assertSame(['OpenRegister: restored 2, not restored 0.'], $report->lines());
	}

	public function testSkippedItemsAreListedWithTheirReason(): void {
		$report = new ImportReport();
		$report->restored('bookmarks');
		$report->skipped('objects', 'objects are not exported');
		$report->skipped('files', 'not part of the archive');

		$this->assertSame(['objects: objects are not exported', 'files: not part of the archive'], $report->notRestored());
		$this->assertSame(
			[
				'OpenRegister: restored 1, not restored 2.',
				'Not restored: objects: objects are not exported',
				'Not restored: files: not part of the archive',
			],
			$report->lines()
		);
	}
}
