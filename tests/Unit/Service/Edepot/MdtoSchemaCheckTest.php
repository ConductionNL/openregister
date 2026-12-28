<?php

/**
 * Unit tests for MdtoSchemaCheck against the vendored MDTO-XML 1.0.1 XSD.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use OCA\OpenRegister\Service\Edepot\MdtoSchemaCheck;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A detached element, an invalid document, and the two edges of turning libxml's result into errors.
 *
 * @covers \OCA\OpenRegister\Service\Edepot\MdtoSchemaCheck
 * @uses   \OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter
 */
class MdtoSchemaCheckTest extends TestCase {

	/**
	 * An element without a document cannot be validated, and says so.
	 *
	 * @return void
	 */
	public function testADetachedElementIsAnError(): void {
		self::assertSame(['the element is detached from its document'], (new MdtoSchemaCheck())->errors(document: null));
	}//end testADetachedElementIsAnError()

	/**
	 * An informatieobject without its required children fails with libxml's lines, and leaves libxml as it was.
	 *
	 * @return void
	 */
	public function testAnIncompleteInformatieobjectFailsWithLibxmlErrors(): void {
		[$dom] = (new MdtoDocumentWriter())->createDocument(kind: 'informatieobject');
		$before = libxml_use_internal_errors(false);

		$errors = (new MdtoSchemaCheck())->errors(document: $dom);

		self::assertNotSame([], $errors);
		self::assertNotContains('schemaValidateSource returned false without an error', $errors);
		self::assertFalse(libxml_use_internal_errors($before));
		self::assertSame([], libxml_get_errors());
	}//end testAnIncompleteInformatieobjectFailsWithLibxmlErrors()

	/**
	 * A valid result has no errors, and an invalid one never has none.
	 *
	 * @return void
	 */
	public function testFailuresNeverHidesAnInvalidResult(): void {
		$failures = new ReflectionMethod(MdtoSchemaCheck::class, 'failures');
		$check    = new MdtoSchemaCheck();

		self::assertSame([], $failures->invoke($check, true, ['ignored']));
		self::assertSame(['line'], $failures->invoke($check, false, ['line']));
		self::assertSame(['schemaValidateSource returned false without an error'], $failures->invoke($check, false, []));
	}//end testFailuresNeverHidesAnInvalidResult()

	/**
	 * The schema is read once per instance, not per validation.
	 *
	 * @return void
	 */
	public function testTheSchemaIsReadOnce(): void {
		$check  = new MdtoSchemaCheck();
		$source = new ReflectionMethod(MdtoSchemaCheck::class, 'schemaSource');

		$first = $source->invoke($check);

		self::assertStringContainsString('<xsd:schema', $first);
		self::assertSame($first, $source->invoke($check));
	}//end testTheSchemaIsReadOnce()
}//end class
