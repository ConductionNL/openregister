<?php

/**
 * Direct tests of the slug backfill report lines.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use InvalidArgumentException;
use OCA\OpenRegister\Command\BackfillObjectSlugsReport;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The summary line and the failure lines of the slug backfill command.
 */
class BackfillObjectSlugsReportTest extends TestCase {

	/**
	 * The summary prints the counts in order and notes a dry run.
	 *
	 * @return void
	 */
	public function testSummaryLineNotesDryRun(): void {
		$summary = ['scanned' => 5, 'assigned' => 3, 'collisions' => 1, 'unchanged' => 1, 'duplicates' => 0, 'skipped' => 0];
		$report  = new BackfillObjectSlugsReport();

		$this->assertSame(
			'<info>scanned=5 assigned=3 collisions=1 unchanged=1 duplicates=0 skipped=0</info>',
			$report->summaryLine(summary: $summary, dryRun: false)
		);
		$this->assertStringContainsString('dry run', $report->summaryLine(summary: $summary, dryRun: true));
	}//end testSummaryLineNotesDryRun()

	/**
	 * A bad argument is shown as is; any other failure is named as a failed backfill.
	 *
	 * @return void
	 */
	public function testFailureLinesByErrorKind(): void {
		$report = new BackfillObjectSlugsReport();

		$this->assertSame(['<error>bad</error>'], $report->failureLines(error: new InvalidArgumentException('bad')));
		$this->assertSame(
			['<error>The slug backfill failed: boom</error>'],
			$report->failureLines(error: new RuntimeException('boom'))
		);
	}//end testFailureLinesByErrorKind()
}//end class
