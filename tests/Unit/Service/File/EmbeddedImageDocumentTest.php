<?php

/**
 * Tests for EmbeddedImageDocument: a document's bytes, its type and its name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\EmbeddedImageDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmbeddedImageDocument::class)]
final class EmbeddedImageDocumentTest extends TestCase {

	/**
	 * The document keeps the bytes, the type and the name it was given, unchanged.
	 *
	 * @return void
	 */
	public function testItHoldsTheBytesTheTypeAndTheName(): void {
		$document = new EmbeddedImageDocument(bytes: "%PDF-1.7\n", mimeType: 'application/pdf', fileName: 'besluit.pdf');

		$this->assertSame("%PDF-1.7\n", $document->bytes);
		$this->assertSame('application/pdf', $document->mimeType);
		$this->assertSame('besluit.pdf', $document->fileName);
	}//end testItHoldsTheBytesTheTypeAndTheName()
}//end class
