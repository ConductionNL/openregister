<?php

/**
 * SheetHeading: the title, subtitle and font size of a report sheet's heading.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use Error;
use OCA\OpenRegister\Search\Service\Reporting\SheetHeading;
use PHPUnit\Framework\TestCase;

/**
 * A heading keeps what it was given, and cannot be changed after it is made.
 */
class SheetHeadingTest extends TestCase {

	/**
	 * The title, subtitle and font size come back as given.
	 *
	 * @return void
	 */
	public function testItKeepsTheTitleSubtitleAndFontSize(): void {
		$heading = new SheetHeading(title: 'Cases per month', subtitle: 'Closed cases, 2026', fontSize: 16);

		$this->assertSame(expected: 'Cases per month', actual: $heading->title);
		$this->assertSame(expected: 'Closed cases, 2026', actual: $heading->subtitle);
		$this->assertSame(expected: 16, actual: $heading->fontSize);
	}//end testItKeepsTheTitleSubtitleAndFontSize()

	/**
	 * A missing subtitle stays null and an empty one stays empty, so the writer can leave A2 out.
	 *
	 * @return void
	 */
	public function testAMissingOrEmptySubtitleIsKeptAsItIs(): void {
		$this->assertNull(actual: (new SheetHeading(title: 'Totals', subtitle: null, fontSize: 14))->subtitle);
		$this->assertSame(expected: '', actual: (new SheetHeading(title: 'Totals', subtitle: '', fontSize: 14))->subtitle);
	}//end testAMissingOrEmptySubtitleIsKeptAsItIs()

	/**
	 * A subtitle that is not a string (a template value read as is) is not converted.
	 *
	 * @return void
	 */
	public function testANonStringSubtitleIsNotConverted(): void {
		$this->assertSame(expected: 2026, actual: (new SheetHeading(title: 'Year', subtitle: 2026, fontSize: 14))->subtitle);
	}//end testANonStringSubtitleIsNotConverted()

	/**
	 * The heading is read-only once made.
	 *
	 * @return void
	 */
	public function testItCannotBeChangedAfterItIsMade(): void {
		$heading = new SheetHeading(title: 'Cases', subtitle: null, fontSize: 16);

		$this->expectException(exception: Error::class);
		$heading->title = 'Other';
	}//end testItCannotBeChangedAfterItIsMade()
}//end class
