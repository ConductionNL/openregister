<?php

/**
 * Unit tests for MdtoSchemaCheck against the vendored MDTO-XML 1.0.1 XSD.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use DOMDocument;
use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use OCA\OpenRegister\Service\Edepot\MdtoSchemaCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A detached element, an invalid document, and libxml's error state afterwards.
 */
#[CoversClass(MdtoSchemaCheck::class)]
#[UsesClass(MdtoDocumentWriter::class)]
class MdtoSchemaCheckTest extends TestCase {

	/**
	 * A detached element has no document to validate, and says so.
	 *
	 * @return void
	 */
	public function testNullDocumentIsReportedAsDetached(): void {
		$this->assertSame(expected: ['the element is detached from its document'], actual: (new MdtoSchemaCheck())->errors(document: null));
	}//end testNullDocumentIsReportedAsDetached()

	/**
	 * A document whose root the XSD does not know fails with libxml's own lines.
	 *
	 * @return void
	 */
	public function testUnknownRootFailsWithErrorLines(): void {
		$dom = new DOMDocument();
		$dom->loadXML('<nietMdto/>');

		$errors = (new MdtoSchemaCheck())->errors(document: $dom);

		$this->assertNotSame(expected: [], actual: $errors);
		foreach ($errors as $line) {
			$this->assertSame(expected: trim($line), actual: $line);
			$this->assertNotSame(expected: '', actual: $line);
		}
	}//end testUnknownRootFailsWithErrorLines()

	/**
	 * An informatieobject without its required elements does not validate.
	 *
	 * @return void
	 */
	public function testIncompleteInformatieobjectFails(): void {
		[$dom] = (new MdtoDocumentWriter())->createDocument(kind: 'informatieobject');

		$this->assertNotSame(expected: [], actual: (new MdtoSchemaCheck())->errors(document: $dom));
	}//end testIncompleteInformatieobjectFails()

	/**
	 * The check leaves libxml's error mode as it found it, so callers' own handling holds.
	 *
	 * @return void
	 */
	public function testRestoresLibxmlErrorMode(): void {
		$before = libxml_use_internal_errors(false);
		$dom    = new DOMDocument();
		$dom->loadXML('<nietMdto/>');

		(new MdtoSchemaCheck())->errors(document: $dom);

		$this->assertFalse(condition: libxml_use_internal_errors($before));
		$this->assertSame(expected: [], actual: libxml_get_errors());
	}//end testRestoresLibxmlErrorMode()
}//end class
