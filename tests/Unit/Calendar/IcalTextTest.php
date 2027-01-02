<?php

/**
 * Unit tests for IcalText: quote-aware splitting and RFC 5545 TEXT unescaping.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\IcalText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each public method of IcalText, branch by branch.
 */
class IcalTextTest extends TestCase {

	/**
	 * The helper under test.
	 *
	 * @var IcalText
	 */
	private IcalText $text;

	/**
	 * Build the helper.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->text = new IcalText();
	}//end setUp()

	/**
	 * Cases for firstUnquoted().
	 *
	 * @return array<string, array{0: string, 1: string, 2: int|null}>
	 */
	public static function firstUnquotedCases(): array {
		return [
			'plain match'                  => ['DTSTART;TZID=X:1', ';', 7],
			'no match'                     => ['SUMMARY', ':', null],
			'empty text'                   => ['', ':', null],
			'separator inside quotes skips' => ['A;B="x:y":z', ':', 9],
			'only quoted separator'        => ['"a:b"', ':', null],
			'quote is never the match'     => ['a"b"c', '"', null],
			'first of several'             => ['a,b,c', ',', 1],
		];
	}//end firstUnquotedCases()

	/**
	 * The offset of the first separator outside double quotes, or null.
	 *
	 * @param string   $text     The text.
	 * @param string   $char     The separator.
	 * @param int|null $expected The expected offset.
	 *
	 * @return void
	 */
	#[DataProvider('firstUnquotedCases')]
	public function testFirstUnquoted(string $text, string $char, ?int $expected): void {
		$this->assertSame(expected: $expected, actual: $this->text->firstUnquoted(text: $text, char: $char));
	}//end testFirstUnquoted()

	/**
	 * Cases for splitUnquoted().
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<int, string>}>
	 */
	public static function splitUnquotedCases(): array {
		return [
			'no separator gives one part'   => ['abc', ';', ['abc']],
			'splits every separator'        => ['a;b;c', ';', ['a', 'b', 'c']],
			'keeps quoted separators'       => ['TZID="Europe;Amsterdam";VALUE=DATE', ';', ['TZID="Europe;Amsterdam"', 'VALUE=DATE']],
			'empty parts kept'              => [';a;', ';', ['', 'a', '']],
			'empty text gives one empty part' => ['', ';', ['']],
		];
	}//end splitUnquotedCases()

	/**
	 * Split on separators outside double quotes, keeping empty parts.
	 *
	 * @param string             $text     The text.
	 * @param string             $char     The separator.
	 * @param array<int, string> $expected The expected parts.
	 *
	 * @return void
	 */
	#[DataProvider('splitUnquotedCases')]
	public function testSplitUnquoted(string $text, string $char, array $expected): void {
		$this->assertSame(expected: $expected, actual: $this->text->splitUnquoted(text: $text, char: $char));
	}//end testSplitUnquoted()

	/**
	 * Commas split a TEXT list; an escaped comma does not, and stays escaped.
	 *
	 * @return void
	 */
	public function testSplitUnescapedKeepsEscapedCommas(): void {
		$this->assertSame(expected: ['a', 'b\\,c', 'd'], actual: $this->text->splitUnescaped(text: 'a,b\\,c,d'));
		$this->assertSame(expected: ['single'], actual: $this->text->splitUnescaped(text: 'single'));
		$this->assertSame(expected: [''], actual: $this->text->splitUnescaped(text: ''));
	}//end testSplitUnescapedKeepsEscapedCommas()

	/**
	 * Cases for unescape().
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function unescapeCases(): array {
		return [
			'plain text unchanged'         => ['Meeting room', 'Meeting room'],
			'escaped semicolon'            => ['a\\;b', 'a;b'],
			'escaped comma'                => ['a\\,b', 'a,b'],
			'lower n is a newline'         => ['line1\\nline2', "line1\nline2"],
			'upper N is a newline'         => ['line1\\Nline2', "line1\nline2"],
			'escaped backslash'            => ['C:\\\\temp', 'C:\\temp'],
			'escaped backslash before n'   => ['a\\\\nb', 'a\\nb'],
		];
	}//end unescapeCases()

	/**
	 * RFC 5545 TEXT escapes are undone, longest match first and without rescanning.
	 *
	 * @param string $escaped  The escaped text.
	 * @param string $expected The plain text.
	 *
	 * @return void
	 */
	#[DataProvider('unescapeCases')]
	public function testTextEscapesAreUndoneLongestMatchFirst(string $escaped, string $expected): void {
		$this->assertSame(expected: $expected, actual: $this->text->unescape(text: $escaped));
	}//end testTextEscapesAreUndoneLongestMatchFirst()

}//end class
