<?php

/**
 * Tests for SchemaImportException: a failed standards import with its HTTP status hint.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use LogicException;
use OCA\OpenRegister\Exception\SchemaImportException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Exception\SchemaImportException::class)]
final class SchemaImportExceptionTest extends TestCase {

	/**
	 * A plain import failure is a 400 and keeps its message and cause.
	 *
	 * @return void
	 */
	public function testAPlainFailureIsABadRequestWithItsCause(): void {
		$cause     = new LogicException('broken document');
		$exception = new SchemaImportException(message: 'Malformed source', previous: $cause);

		$this->assertSame(['Malformed source', 400, 0, $cause], [$exception->getMessage(), $exception->getHttpStatus(), $exception->getCode(), $exception->getPrevious()]);
	}//end testAPlainFailureIsABadRequestWithItsCause()

	/**
	 * An unknown reference is a 404 naming the dialect and the reference.
	 *
	 * @return void
	 */
	public function testAnUnknownReferenceIsNotFound(): void {
		$exception = SchemaImportException::unknownReference(reference: 'gwsw:Put', dialect: 'gwsw');

		$this->assertSame(404, $exception->getHttpStatus());
		$this->assertSame('Unknown gwsw reference: gwsw:Put', $exception->getMessage());
	}//end testAnUnknownReferenceIsNotFound()

	/**
	 * An undetectable dialect is a 422 listing the supported dialects.
	 *
	 * @return void
	 */
	public function testAnUndetectableDialectIsUnprocessableAndListsTheDialects(): void {
		$exception = SchemaImportException::undetectableDialect(supported: ['json-schema', 'xsd', 'owl']);

		$this->assertSame(422, $exception->getHttpStatus());
		$this->assertSame(
			'Could not determine the schema dialect of the uploaded document. Pass an explicit "dialect" parameter. Supported dialects: json-schema, xsd, owl.',
			$exception->getMessage()
		);
	}//end testAnUndetectableDialectIsUnprocessableAndListsTheDialects()
}//end class
