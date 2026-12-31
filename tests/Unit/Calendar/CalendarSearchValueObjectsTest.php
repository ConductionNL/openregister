<?php

/**
 * Unit tests for the calendar search value objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use Error;
use OCA\OpenRegister\Calendar\CalendarSearchCriteria;
use OCA\OpenRegister\Calendar\CalendarSearchPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The criteria and page of one calendar search keep what they are given and default to "everything".
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
#[CoversClass(CalendarSearchCriteria::class)]
#[CoversClass(CalendarSearchPage::class)]
class CalendarSearchValueObjectsTest extends TestCase {

	public function testCriteriaDefaultToAnEmptyPatternAndNoOptions(): void {
		$criteria = new CalendarSearchCriteria();

		$this->assertSame('', $criteria->pattern);
		$this->assertSame([], $criteria->options);
	}//end testCriteriaDefaultToAnEmptyPatternAndNoOptions()

	public function testCriteriaKeepThePatternAndOptions(): void {
		$options  = ['timerange' => ['start' => 10, 'end' => 20]];
		$criteria = new CalendarSearchCriteria('stand-up', $options);

		$this->assertSame('stand-up', $criteria->pattern);
		$this->assertSame($options, $criteria->options);
	}//end testCriteriaKeepThePatternAndOptions()

	public function testPageDefaultsToNoLimitAndNoOffset(): void {
		$page = new CalendarSearchPage();

		$this->assertNull($page->limit);
		$this->assertNull($page->offset);
	}//end testPageDefaultsToNoLimitAndNoOffset()

	public function testPageKeepsLimitAndOffsetIndependently(): void {
		$both = new CalendarSearchPage(25, 50);
		$only = new CalendarSearchPage(offset: 5);

		$this->assertSame(25, $both->limit);
		$this->assertSame(50, $both->offset);
		$this->assertNull($only->limit);
		$this->assertSame(5, $only->offset);
	}//end testPageKeepsLimitAndOffsetIndependently()

	public function testTheObjectsAreReadOnly(): void {
		$page = new CalendarSearchPage(1, 2);

		$this->expectException(Error::class);
		$page->limit = 9;
	}//end testTheObjectsAreReadOnly()
}//end class
