<?php

/**
 * Unit tests for PdfInfoField.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use ddn\sapp\pdfvalue\PDFValueObject;
use ddn\sapp\pdfvalue\PDFValueString;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfInfoField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An /Info entry reads, replaces and removes its own key in the dictionary it was taken from.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfInfoField::class)]
class PdfInfoFieldTest extends TestCase {

	private function info(): PDFValueObject {
		return new PDFValueObject(['Author' => new PDFValueString('Alice'), 'Title' => new PDFValueString('Report')]);
	}

	public function testItReadsItsOwnEntry(): void {
		$field = new PdfInfoField(info: $this->info(), name: 'Author');

		$this->assertSame('Author', $field->name);
		$this->assertSame('Alice', $field->value()->val());
	}

	public function testAReplacementChangesOnlyItsOwnEntryInTheDictionary(): void {
		$info  = $this->info();
		$field = new PdfInfoField(info: $info, name: 'Author');

		$field->replace(value: new PDFValueString('[redacted]'));

		$this->assertSame('[redacted]', $info['Author']->val());
		$this->assertSame('Report', $info['Title']->val());
	}

	public function testARemovalTakesOnlyItsOwnEntryOutOfTheDictionary(): void {
		$info = $this->info();

		(new PdfInfoField(info: $info, name: 'Author'))->remove();

		$this->assertSame(['Title'], $info->get_keys());
	}
}//end class
