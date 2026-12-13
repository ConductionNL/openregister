<?php

/**
 * Direct tests for PdfSanitizationReport: how the two sanitising passes' results become the report.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Files\Service\File\PdfSanitizationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PdfSanitizationReport::class)]
final class PdfSanitizationReportTest extends TestCase {

	/**
	 * A report of nothing removed: every count zero, no XMP scrub, nothing kept.
	 *
	 * @return void
	 */
	public function testEmptyReport(): void {
		$this->assertSame(
			[
				'metadataFieldsScrubbed' => 0,
				'xmpScrubbed' => false,
				'annotationsRemoved' => 0,
				'embeddedFilesRemoved' => 0,
				'javascriptRemoved' => 0,
				'openActionsRemoved' => 0,
				'additionalActionsRemoved' => 0,
				'preservedAttachments' => [],
			],
			(new PdfSanitizationReport())->jsonSerialize()
		);
	}//end testEmptyReport()

	/**
	 * Each pass's keys land on the report's fields, under the report's own names.
	 *
	 * @return void
	 */
	public function testMapsBothPasses(): void {
		$report = new PdfSanitizationReport(
			metadata: ['info_fields_stripped' => 3, 'xmp_stripped' => true],
			payload: [
				'annotationsRemoved' => 1,
				'embeddedFilesRemoved' => 2,
				'javascriptRemoved' => 4,
				'openActionsRemoved' => 5,
				'additionalActionsRemoved' => 6,
				'preservedAttachments' => [['name' => 'mdto.xml', 'relationship' => 'Source']],
			]
		);

		$this->assertSame(
			[
				'metadataFieldsScrubbed' => 3,
				'xmpScrubbed' => true,
				'annotationsRemoved' => 1,
				'embeddedFilesRemoved' => 2,
				'javascriptRemoved' => 4,
				'openActionsRemoved' => 5,
				'additionalActionsRemoved' => 6,
				'preservedAttachments' => [['name' => 'mdto.xml', 'relationship' => 'Source']],
			],
			$report->jsonSerialize()
		);
		$this->assertSame(6, $report->additionalActionsRemoved);
	}//end testMapsBothPasses()
}//end class
