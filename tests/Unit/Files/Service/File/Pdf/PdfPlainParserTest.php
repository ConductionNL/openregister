<?php

/**
 * PdfPlainParserTest
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfPlainParser;
use PHPUnit\Framework\TestCase;

/**
 * The parser behind the PDF sanitiser: a plain PDF parses, anything else is refused with its reason.
 */
class PdfPlainParserTest extends TestCase {

	/**
	 * A one-page PDF with a classic xref table, plus extra trailer entries.
	 *
	 * @param array<int, string> $extra   Extra objects by id.
	 * @param string             $trailer Extra trailer entries.
	 *
	 * @return string The PDF bytes.
	 */
	private static function pdf(array $extra = [], string $trailer = ''): string {
		$objects = [
			1 => '<< /Type /Catalog /Pages 2 0 R >>',
			2 => '<< /Type /Pages /Kids [ 3 0 R ] /Count 1 >>',
			3 => '<< /Type /Page /Parent 2 0 R /MediaBox [ 0 0 612 792 ] >>',
		] + $extra;
		ksort($objects);
		$out     = "%PDF-1.7\n";
		$offsets = [];
		foreach ($objects as $oid => $body) {
			$offsets[$oid] = strlen($out);
			$out          .= $oid . " 0 obj\n" . $body . "\nendobj\n";
		}

		$size = max(array_keys($objects)) + 1;
		$xref = strlen($out);
		$out .= "xref\n0 " . $size . "\n0000000000 65535 f \n";
		for ($oid = 1; $oid < $size; $oid++) {
			$out .= isset($offsets[$oid]) ? sprintf("%010d 00000 n \n", $offsets[$oid]) : "0000000000 65535 f \n";
		}

		return $out . "trailer\n<< /Size " . $size . ' /Root 1 0 R ' . $trailer . " >>\nstartxref\n" . $xref . "\n%%EOF\n";

	}//end pdf()

	/**
	 * The reason a parse of $bytes is refused with.
	 *
	 * @param string $bytes The bytes.
	 *
	 * @return array{0: string, 1: string} The reason and the message.
	 */
	private static function refusal(string $bytes): array {
		try {
			(new PdfPlainParser())->parse(bytes: $bytes);
		} catch (SanitizationException $e) {
			return [$e->getReason(), $e->getMessage()];
		}

		self::fail('The bytes must be refused.');

	}//end refusal()

	public function testAPlainPdfParsesIntoADocument(): void {
		$doc = (new PdfPlainParser())->parse(bytes: self::pdf());

		$this->assertInstanceOf(PDFDoc::class, $doc);

	}//end testAPlainPdfParsesIntoADocument()

	public function testBytesWithoutAPdfHeaderAreAnUnsupportedType(): void {
		$this->assertSame(
			[SanitizationException::REASON_UNSUPPORTED_MIME, 'The bytes are not a PDF'],
			self::refusal('PK zip bytes')
		);

	}//end testBytesWithoutAPdfHeaderAreAnUnsupportedType()

	public function testAnEncryptDictionaryReferenceIsRefusedAsEncrypted(): void {
		[$reason] = self::refusal(self::pdf([8 => '<< /Filter /Standard /V 2 /R 3 >>'], '/Encrypt 8 0 R'));

		$this->assertSame(SanitizationException::REASON_ENCRYPTED, $reason);

	}//end testAnEncryptDictionaryReferenceIsRefusedAsEncrypted()

	public function testAnInlineEncryptDictionaryIsRefusedAsEncrypted(): void {
		[$reason, $message] = self::refusal(self::pdf([], '/Encrypt << /Filter /Standard /V 2 >>'));

		$this->assertSame(SanitizationException::REASON_ENCRYPTED, $reason);
		$this->assertSame('The PDF is encrypted; decrypt it before sanitising', $message);

	}//end testAnInlineEncryptDictionaryIsRefusedAsEncrypted()

	public function testAHeaderWithoutAParsableBodyIsAnInternalFailure(): void {
		$this->assertSame(
			[SanitizationException::REASON_INTERNAL, 'The PDF could not be parsed'],
			self::refusal("%PDF-1.7\nnot a pdf body")
		);

	}//end testAHeaderWithoutAParsableBodyIsAnInternalFailure()

	public function testACyclicPageTreeIsAnInternalFailureNotAFatal(): void {
		$bytes = str_replace('/Kids [ 3 0 R ]', '/Kids [ 2 0 R ]', self::pdf());

		$this->assertSame([SanitizationException::REASON_INTERNAL, 'The PDF could not be parsed'], self::refusal($bytes));

	}//end testACyclicPageTreeIsAnInternalFailureNotAFatal()
}//end class
