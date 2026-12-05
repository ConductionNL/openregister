<?php

/**
 * A PDF Info dictionary text: literal escapes, octal bytes, hex strings and their encodings.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use ddn\sapp\pdfvalue\PDFValueHexString;
use ddn\sapp\pdfvalue\PDFValueString;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfInfoText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PdfInfoText.
 */
class PdfInfoTextTest extends TestCase {

	/**
	 * A literal string is unescaped and read as Latin-1.
	 *
	 * @param string $literal The literal as stored, without its parentheses.
	 * @param string $text    The text it reads as.
	 *
	 * @return void
	 */
	#[DataProvider('literals')]
	public function testALiteralIsUnescaped(string $literal, string $text): void {
		$this->assertSame(expected: $text, actual: PdfInfoText::read(value: new PDFValueString($literal)));
	}//end testALiteralIsUnescaped()

	/**
	 * The literals.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function literals(): array {
		return [
			'plain' => ['Besluit 2026', 'Besluit 2026'],
			'named escapes' => ['a\\tb\\rc\\fd', "a\tb\rc\x0Cd"],
			'escaped backslash' => ['c:\\\\map', 'c:\\map'],
			'one-digit octal' => ['\\7x', "\x07x"],
			'three-digit octal stops at three' => ['\\1011', 'A1'],
			'octal above a byte wraps' => ['\\777', "\u{FF}"],
			'latin-1 byte' => ['caf\\351', 'café'],
			'line continuation LF' => ["een \\\ntwee", 'een twee'],
			'line continuation CRLF' => ["een \\\r\ntwee", 'een twee'],
			'line continuation CR' => ["een \\\rtwee", 'een twee'],
			'unknown escape drops the backslash' => ['\\q', 'q'],
			'trailing backslash is kept' => ['eind\\', 'eind\\'],
		];
	}//end literals()

	/**
	 * A hex string ignores whitespace, pads an odd digit, and reads UTF-16 behind a byte-order mark.
	 *
	 * @return void
	 */
	public function testAHexStringIsDecoded(): void {
		$this->assertSame(expected: 'AB', actual: PdfInfoText::read(value: new PDFValueHexString('41 42')));
		$this->assertSame(expected: 'AP', actual: PdfInfoText::read(value: new PDFValueHexString('415')));
		$this->assertSame(expected: 'Zaak €', actual: PdfInfoText::read(value: new PDFValueHexString('FEFF005A00610061006B002020AC')));
	}//end testAHexStringIsDecoded()

	/**
	 * A value that is not a string is not text.
	 *
	 * @return void
	 */
	public function testANonStringIsNotText(): void {
		$this->assertNull(actual: PdfInfoText::read(value: null));
		$this->assertNull(actual: PdfInfoText::read(value: 'Besluit'));
	}//end testANonStringIsNotText()

	/**
	 * Printable ASCII is written as an escaped literal; anything else as UTF-16 hex with a byte-order mark.
	 *
	 * @return void
	 */
	public function testTextIsWrittenAsLiteralOrHex(): void {
		$ascii = PdfInfoText::write(text: 'Besluit (concept)');
		$this->assertNotInstanceOf(expected: PDFValueHexString::class, actual: $ascii);
		$this->assertSame(expected: 'Besluit \\(concept\\)', actual: $ascii->val());

		$accented = PdfInfoText::write(text: 'é');
		$this->assertInstanceOf(expected: PDFValueHexString::class, actual: $accented);
		$this->assertSame(expected: 'FEFF00E9', actual: $accented->val());

		$tab = PdfInfoText::write(text: "a\tb");
		$this->assertInstanceOf(expected: PDFValueHexString::class, actual: $tab);
		$this->assertSame(expected: "a\tb", actual: PdfInfoText::read(value: $tab));
	}//end testTextIsWrittenAsLiteralOrHex()
}//end class
