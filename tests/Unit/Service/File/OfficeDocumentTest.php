<?php

/**
 * Tests for OfficeDocument: an office file's bytes and its type.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\OfficeDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OfficeDocument::class)]
final class OfficeDocumentTest extends TestCase {

	/**
	 * The document keeps the bytes and the type it was given, unchanged.
	 *
	 * @return void
	 */
	public function testItHoldsTheBytesAndTheType(): void {
		$document = new OfficeDocument(bytes: "PK\x03\x04", mimeType: 'application/vnd.oasis.opendocument.text');

		$this->assertSame("PK\x03\x04", $document->bytes);
		$this->assertSame('application/vnd.oasis.opendocument.text', $document->mimeType);
	}//end testItHoldsTheBytesAndTheType()
}//end class
