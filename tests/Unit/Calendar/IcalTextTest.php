<?php

/**
 * Unit tests for IcalText, the quote- and escape-aware text helpers of the iCalendar reader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\IcalText;
use PHPUnit\Framework\TestCase;

/**
 * IcalText finds and splits on characters outside double quotes, splits on unescaped commas and unescapes text values.
 *
 * @covers \OCA\OpenRegister\Calendar\IcalText
 */
final class IcalTextTest extends TestCase {

	/**
	 * A separator inside double quotes is skipped; the first one outside is found.
	 *
	 * @return void
	 */
	public function testTheFirstSeparatorOutsideQuotesIsFound(): void {
		$text = new IcalText();

		$this->assertSame(expected: 23, actual: $text->firstUnquoted(text: 'ATTENDEE;CN="Doe: Jane":mailto:jane@example.org', char: ':'));
		$this->assertSame(expected: 7, actual: $text->firstUnquoted(text: 'DTSTART;TZID=Europe/Amsterdam:20260101T090000', char: ';'));
		$this->assertNull(actual: $text->firstUnquoted(text: 'X-NAME="a:b"', char: ':'));
		$this->assertNull(actual: $text->firstUnquoted(text: 'a"b"c', char: '"'));
	}//end testTheFirstSeparatorOutsideQuotesIsFound()

	/**
	 * Splitting keeps quoted separators inside their part and keeps empty parts.
	 *
	 * @return void
	 */
	public function testSplittingKeepsQuotedSeparatorsTogether(): void {
		$text = new IcalText();

		$parts = $text->splitUnquoted(text: 'ATTENDEE;CN="Doe; Jane";ROLE=CHAIR', char: ';');
		$this->assertSame(expected: ['ATTENDEE', 'CN="Doe; Jane"', 'ROLE=CHAIR'], actual: $parts);
		$this->assertSame(expected: ['a', '', 'b'], actual: $text->splitUnquoted(text: 'a;;b', char: ';'));
		$this->assertSame(expected: ['plain'], actual: $text->splitUnquoted(text: 'plain', char: ';'));
	}//end testSplittingKeepsQuotedSeparatorsTogether()

	/**
	 * A comma preceded by a backslash does not split a list value.
	 *
	 * @return void
	 */
	public function testAnEscapedCommaDoesNotSplit(): void {
		$this->assertSame(expected: ['one', 'two\\, three', 'four'], actual: (new IcalText())->splitUnescaped(text: 'one,two\\, three,four'));
	}//end testAnEscapedCommaDoesNotSplit()

	/**
	 * Text escapes are undone in one pass, so an escaped backslash before an n stays a backslash and an n.
	 *
	 * @return void
	 */
	public function testTextEscapesAreUndoneInOnePass(): void {
		$text = new IcalText();

		$unescaped = $text->unescape(text: 'Room 1\\; floor 2\\, east\\nsecond line\\Nthird');
		$this->assertSame(expected: "Room 1; floor 2, east\nsecond line\nthird", actual: $unescaped);
		$this->assertSame(expected: 'C:\\new', actual: $text->unescape(text: 'C:\\\\new'));
	}//end testTextEscapesAreUndoneInOnePass()
}//end class
