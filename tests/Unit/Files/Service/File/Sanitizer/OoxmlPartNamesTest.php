<?php

/**
 * Unit tests for OoxmlPartNames: the relationships part of a part, and a relationship
 * target resolved against its source part.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPartNames;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPartNames
 */
final class OoxmlPartNamesTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function relsNames(): array {
		return [
			'a part in a folder' => ['xl/workbook.xml', 'xl/_rels/workbook.xml.rels'],
			'a nested part' => ['ppt/slides/slide3.xml', 'ppt/slides/_rels/slide3.xml.rels'],
			'a part at the root' => ['[Content_Types].xml', '_rels/[Content_Types].xml.rels'],
			'the package itself' => ['', '_rels/.rels'],
		];
	}//end relsNames()

	#[DataProvider('relsNames')]
	public function testTheRelationshipsPartSitsInTheSourcesRelsFolder(string $part, string $expected): void {
		$this->assertSame($expected, OoxmlPartNames::relsName($part));
	}//end testTheRelationshipsPartSitsInTheSourcesRelsFolder()

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function targets(): array {
		return [
			'relative to the source folder' => ['xl/workbook.xml', 'worksheets/sheet1.xml', 'xl/worksheets/sheet1.xml'],
			'up one folder' => ['xl/workbook.xml', '../docProps/core.xml', 'docProps/core.xml'],
			'absolute from the root' => ['xl/worksheets/sheet1.xml', '/xl/styles.xml', 'xl/styles.xml'],
			'dot and empty segments are dropped' => ['xl/worksheets/sheet1.xml', './../media//./image1.png', 'xl/media/image1.png'],
			'from a part at the root' => ['document.xml', 'media/a.png', 'media/a.png'],
			'from the package itself' => ['', 'word/document.xml', 'word/document.xml'],
			'climbing past the root stays at the root' => ['a/b.xml', '../../../x.xml', 'x.xml'],
		];
	}//end targets()

	#[DataProvider('targets')]
	public function testATargetResolvesToAPartName(string $source, string $target, string $expected): void {
		$this->assertSame($expected, OoxmlPartNames::resolve($source, $target));
	}//end testATargetResolvesToAPartName()
}//end class
