<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn;

use OCA\OpenRegister\Exception\BpmnImportRefused;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnImportDocument;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnSchemaValidator;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Opening an uploaded BPMN file: the refusals before any mapping.
 *
 * @spec openspec/specs/flow-bpmn-interchange/spec.md
 */
final class BpmnImportDocumentTest extends TestCase {
	/**
	 * An empty or blank file is refused before parsing.
	 *
	 * @return void
	 */
	public function testABlankFileIsRefused(): void {
		$this->expectException(BpmnImportRefused::class);
		$this->expectExceptionMessage('The file is empty.');

		(new BpmnImportDocument(validator: new BpmnSchemaValidator()))->xpathOf(xml: "  \n ");
	}//end testABlankFileIsRefused()

	/**
	 * Malformed XML is refused with libxml's first message.
	 *
	 * @return void
	 */
	public function testMalformedXmlIsRefusedWithTheFirstError(): void {
		$this->expectException(BpmnImportRefused::class);
		$this->expectExceptionMessageMatches('/^The file could not be read: \S/');

		(new BpmnImportDocument(validator: new BpmnSchemaValidator()))->xpathOf(xml: '<definitions><unclosed></definitions>');
	}//end testMalformedXmlIsRefusedWithTheFirstError()

	/**
	 * With no libxml error to quote, the refusal says the document is not well-formed.
	 *
	 * @return void
	 */
	public function testNoErrorToQuoteGivesTheGenericMessage(): void {
		$document = new BpmnImportDocument(validator: new BpmnSchemaValidator());

		$this->assertSame(
			'the document is not well-formed XML',
			(new ReflectionMethod($document, 'firstError'))->invoke($document, [])
		);
	}//end testNoErrorToQuoteGivesTheGenericMessage()
}//end class
