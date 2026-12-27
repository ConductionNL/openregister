<?php

/**
 * Parsing a plain, unencrypted PDF before it is sanitised.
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

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfPlainParser;
use PHPUnit\Framework\TestCase;

/**
 * A non-PDF and an encrypted PDF are refused with their own reason; bytes that do not parse are an internal failure.
 *
 * @covers \OCA\OpenRegister\Files\Service\File\Pdf\PdfPlainParser
 */
final class PdfPlainParserTest extends TestCase {

	/**
	 * A well-formed PDF, leading whitespace allowed, parses into a document.
	 *
	 * @return void
	 */
	public function testAPlainPdfParses(): void {
		$doc = (new PdfPlainParser())->parse(bytes: "\n" . self::pdf(trailer: ''));

		$this->assertInstanceOf(PDFDoc::class, $doc);
	}//end testAPlainPdfParses()

	/**
	 * Bytes without the PDF header are refused as an unsupported type.
	 *
	 * @return void
	 */
	public function testBytesThatAreNoPdfAreRefused(): void {
		$this->assertReason(bytes: 'PK zip bytes', reason: SanitizationException::REASON_UNSUPPORTED_MIME);
	}//end testBytesThatAreNoPdfAreRefused()

	/**
	 * A PDF with an encryption dictionary, by reference or inline, is refused as encrypted.
	 *
	 * @return void
	 */
	public function testAnEncryptedPdfIsRefused(): void {
		$this->assertReason(bytes: self::pdf(trailer: '/Encrypt 5 0 R'), reason: SanitizationException::REASON_ENCRYPTED);
		$this->assertReason(bytes: self::pdf(trailer: '/Encrypt << /Filter /Standard >>'), reason: SanitizationException::REASON_ENCRYPTED);
	}//end testAnEncryptedPdfIsRefused()

	/**
	 * A PDF header over bytes that do not parse is an internal failure.
	 *
	 * @return void
	 */
	public function testBytesThatDoNotParseAreAnInternalFailure(): void {
		$this->assertReason(bytes: "%PDF-1.7\nnot a pdf body", reason: SanitizationException::REASON_INTERNAL);
	}//end testBytesThatDoNotParseAreAnInternalFailure()

	/**
	 * Parsing these bytes is refused for this reason.
	 *
	 * @param string $bytes  The bytes.
	 * @param string $reason The expected reason.
	 *
	 * @return void
	 */
	private function assertReason(string $bytes, string $reason): void {
		try {
			(new PdfPlainParser())->parse(bytes: $bytes);
			$this->fail('Expected a SanitizationException');
		} catch (SanitizationException $e) {
			$this->assertSame($reason, $e->getReason());
		}
	}//end assertReason()

	/**
	 * A one-page PDF with a catalogue and page tree.
	 *
	 * @param string $trailer Extra trailer entries.
	 *
	 * @return string The PDF bytes.
	 */
	private static function pdf(string $trailer): string {
		$objects = [
			1 => '<< /Type /Catalog /Pages 2 0 R >>',
			2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 10 10] >>',
		];
		$out     = "%PDF-1.7\n";
		$offsets = [];
		foreach ($objects as $oid => $body) {
			$offsets[$oid] = strlen($out);
			$out          .= $oid . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xref = strlen($out);
		$out .= "xref\n0 4\n0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$out .= sprintf("%010d 00000 n \n", $offset);
		}

		return $out . "trailer\n<< /Size 4 /Root 1 0 R " . $trailer . " >>\nstartxref\n" . $xref . "\n%%EOF\n";
	}//end pdf()
}//end class
