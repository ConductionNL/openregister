<?php

/**
 * Tests for odt-styles.json, the fixed XML OdtWriter writes into every ODT package.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export\Odt
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export\Odt;

use OCA\OpenRegister\Service\Export\Odt\OdtFont;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The style sheet file holds exactly what OdtWriter's constants held before it moved to JSON.
 */
#[CoversNothing]
class OdtStyleSheetFileTest extends TestCase {

	/**
	 * The sha256 of the ten constants the file replaced, as a JSON list in this order: NAMESPACES,
	 * LOGO_NAMESPACES, FONT_NAMESPACES, DEFAULT_FONT, FONT_FACE_NAMES, HEADING_STYLES,
	 * PARAGRAPH_STYLES, CELL_STYLES, FONT_FACES, TABLE_STYLE.
	 */
	private const CONSTANTS_SHA256 = '037d0871322b2482ee58636d5b3c5e50bde9009d93569f6928399022fcdf6c98';

	/**
	 * The decoded style sheet.
	 *
	 * @return array<string, mixed>
	 */
	private static function sheet(): array {
		$path = __DIR__.'/../../../../../lib/Service/Export/Odt/odt-styles.json';
		return json_decode((string) file_get_contents($path), true, 8, JSON_THROW_ON_ERROR);
	}//end sheet()

	/**
	 * Rebuilt the way OdtWriter joins them, the entries equal the constants they replaced.
	 *
	 * @return void
	 */
	public function testEntriesEqualTheReplacedConstants(): void {
		$sheet  = self::sheet();
		$values = [
			implode(' ', $sheet['namespaces']).' office:version="'.$sheet['officeVersion'].'"',
			' '.implode(' ', $sheet['logoNamespaces']),
			' '.implode(' ', $sheet['fontNamespaces']),
			$sheet['defaultFont'],
			$sheet['fontFaceNames'],
			$sheet['headingStyles'],
			$sheet['paragraphStyles'],
			$sheet['cellStyles'],
			$sheet['fontFaces'],
			$sheet['tableStyle'],
		];

		$encoded = json_encode($values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$this->assertSame(expected: self::CONSTANTS_SHA256, actual: hash('sha256', $encoded));
	}//end testEntriesEqualTheReplacedConstants()

	/**
	 * Every font role has a font-face name, and every heading style is a paragraph style.
	 *
	 * @return void
	 */
	public function testRolesAndHeadingStylesAreCovered(): void {
		$sheet = self::sheet();

		$this->assertArrayHasKey(key: OdtFont::ROLE_HEADING, array: $sheet['fontFaceNames']);
		$this->assertArrayHasKey(key: OdtFont::ROLE_BODY, array: $sheet['fontFaceNames']);
		foreach ($sheet['headingStyles'] as $name) {
			$this->assertArrayHasKey(key: $name, array: $sheet['paragraphStyles']);
		}

		foreach ($sheet['paragraphStyles'] as $properties) {
			$this->assertCount(expectedCount: 2, haystack: $properties);
		}
	}//end testRolesAndHeadingStylesAreCovered()
}//end class
