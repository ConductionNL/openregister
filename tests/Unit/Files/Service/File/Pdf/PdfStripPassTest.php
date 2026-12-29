<?php

/**
 * PdfStripPass: the running counts of one strip.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use PHPUnit\Framework\Attributes\CoversClass;
use ddn\sapp\PDFDoc;
use ddn\sapp\pdfvalue\PDFValueObject;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStripPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStripPass::class)]
class PdfStripPassTest extends TestCase {

	public function testANewPassCountsNothingAndKeepsTheDocumentAndAssociatedIds(): void {
		$doc  = new PDFDoc();
		$pass = new PdfStripPass(doc: $doc, associated: [4, 7]);

		$this->assertSame($doc, $pass->doc);
		$this->assertSame([4, 7], $pass->associated);
		$this->assertSame(
			[
				'annotationsRemoved' => 0,
				'embeddedFilesRemoved' => 0,
				'javascriptRemoved' => 0,
				'openActionsRemoved' => 0,
				'additionalActionsRemoved' => 0,
				'preservedAttachments' => [],
			],
			$pass->counts()
		);
	}

	public function testItAddsRemovalsPerKindAndListsKeptAttachmentsByNameAndRelationship(): void {
		$pass = new PdfStripPass(doc: new PDFDoc(), associated: []);
		$pass->count(kind: 'javascriptRemoved');
		$pass->count(kind: 'javascriptRemoved', amount: 3);
		$pass->count(kind: 'embeddedFilesRemoved', amount: 0);
		$pass->preserve(attachment: ['name' => 'factuur.xml', 'relationship' => 'Data', 'key' => 'k', 'reference' => '5 0 R']);

		$counts = $pass->counts();

		$this->assertSame(4, $counts['javascriptRemoved']);
		$this->assertSame(0, $counts['embeddedFilesRemoved']);
		$this->assertSame([['name' => 'factuur.xml', 'relationship' => 'Data']], $counts['preservedAttachments']);
		$this->assertSame('preservedAttachments', array_key_last($counts));
	}

	public function testItDropsAdditionalActionsAndCountsThemOnlyWhenPresent(): void {
		$pass  = new PdfStripPass(doc: new PDFDoc(), associated: []);
		$value = new PDFValueObject(['AA' => new PDFValueObject([]), 'Type' => '/Page']);

		$this->assertTrue($pass->dropAdditionalActions(value: $value));
		$this->assertFalse(isset($value['AA']));
		$this->assertFalse($pass->dropAdditionalActions(value: $value));
		$this->assertSame(1, $pass->counts()['additionalActionsRemoved']);
	}
}
