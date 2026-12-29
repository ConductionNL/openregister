<?php

/**
 * PdfInputProbeTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\File\PdfInputProbe;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests the checks a PDF passes before it is redacted.
 */
class PdfInputProbeTest extends TestCase {

	/**
	 * Build the probe.
	 *
	 * @return PdfInputProbe
	 */
	private function probe(): PdfInputProbe {
		return new PdfInputProbe(logger: new NullLogger());
	}//end probe()

	/**
	 * A trailer that points at an /Encrypt dictionary is refused as encrypted, before any parsing.
	 *
	 * @return void
	 */
	public function testAnEncryptDictionaryIsRefusedBeforeParsing(): void {
		try {
			$this->probe()->assertTextLayer(content: "%PDF-1.4\ntrailer << /Encrypt 7 0 R >>");
			$this->fail('An encrypted PDF must be refused.');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(PdfAnonymisationException::REASON_ENCRYPTED_PDF, $e->getReason());
			$this->assertSame(['stage' => 'input.encryption_probe'], $e->getDiagnostic());
		}
	}//end testAnEncryptDictionaryIsRefusedBeforeParsing()

	/**
	 * Bytes the parser cannot read are an internal input-parse failure naming the probe stage.
	 *
	 * @return void
	 */
	public function testUnreadableBytesAreAnInputParseFailure(): void {
		try {
			$this->probe()->extractText(content: 'this is not a pdf');
			$this->fail('Unreadable bytes must fail.');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(PdfAnonymisationException::REASON_INTERNAL_ERROR, $e->getReason());
			$this->assertSame('smalot/pdfparser failed on input PDF', $e->getMessage());
			$this->assertNotNull($e->getPrevious());
		}
	}//end testUnreadableBytesAreAnInputParseFailure()

}//end class
