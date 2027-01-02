<?php

/**
 * Unit tests for SanitizationRemovedContent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\PresentationHiddenCounts;
use OCA\OpenRegister\Files\Service\File\SanitizationHiddenCounts;
use OCA\OpenRegister\Files\Service\File\SanitizationRemovedContent;
use OCA\OpenRegister\Files\Service\File\SanitizationReport;
use PHPUnit\Framework\TestCase;

/**
 * The removed hidden content and unmaskable fields reach the report.
 */
class SanitizationRemovedContentTest extends TestCase {
	/**
	 * The report carries the hidden counts and the unmaskable fields it was given.
	 *
	 * @return void
	 */
	public function testTheReportCarriesWhatWasRemoved(): void {
		$hidden = new SanitizationHiddenCounts(presentation: new PresentationHiddenCounts(slidesRemoved: 2));
		$fields = [['field' => 'creator', 'reason' => 'not text']];

		$report = new SanitizationReport(removed: new SanitizationRemovedContent(hidden: $hidden, unmaskableFields: $fields));

		$this->assertSame([$hidden, $fields], [$report->hidden, $report->unmaskableFields]);
	}//end testTheReportCarriesWhatWasRemoved()

	/**
	 * A report without removed content has neither.
	 *
	 * @return void
	 */
	public function testWithoutRemovedContentTheReportHasNeither(): void {
		$report = new SanitizationReport();

		$this->assertSame([null, null], [$report->hidden, $report->unmaskableFields]);
	}//end testWithoutRemovedContentTheReportHasNeither()
}//end class
