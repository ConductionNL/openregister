<?php

/**
 * Tests that OoxmlPartNames finds a part's relationships file and resolves relationship targets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPartNames;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * OoxmlPartNames: relationship file names and relative target resolution.
 */
final class OoxmlPartNamesTest extends TestCase {
	/**
	 * @return array<string, array{string, string}>
	 */
	public static function relsNames(): array {
		return [
			'the package itself'   => ['', '_rels/.rels'],
			'a part at the root'   => ['[Content_Types].xml', '_rels/[Content_Types].xml.rels'],
			'a part in a folder'   => ['word/document.xml', 'word/_rels/document.xml.rels'],
			'a part two deep'      => ['xl/worksheets/sheet1.xml', 'xl/worksheets/_rels/sheet1.xml.rels'],
		];
	}

	#[DataProvider('relsNames')]
	public function testRelsNameIsBesideThePart(string $part, string $expected): void {
		self::assertSame($expected, OoxmlPartNames::relsName($part));
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function targets(): array {
		return [
			'a sibling'                        => ['word/document.xml', 'media/image1.png', 'word/media/image1.png'],
			'a parent folder'                  => ['xl/worksheets/sheet1.xml', '../drawings/drawing1.xml', 'xl/drawings/drawing1.xml'],
			'an absolute target'               => ['ppt/slides/slide1.xml', '/ppt/media/image2.png', 'ppt/media/image2.png'],
			'from the package root'            => ['', 'word/document.xml', 'word/document.xml'],
			'from a part at the root'          => ['[Content_Types].xml', 'docProps/core.xml', 'docProps/core.xml'],
			'dot and empty segments are dropped' => ['word/document.xml', './media//image1.png', 'word/media/image1.png'],
			'climbing above the root stops'    => ['word/document.xml', '../../../core.xml', 'core.xml'],
		];
	}

	#[DataProvider('targets')]
	public function testResolveGivesThePackagePath(string $source, string $target, string $expected): void {
		self::assertSame($expected, OoxmlPartNames::resolve($source, $target));
	}
}
