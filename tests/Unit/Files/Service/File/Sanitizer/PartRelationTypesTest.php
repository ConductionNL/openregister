<?php

/**
 * Unit tests for PartRelationTypes: which relationship types a sanitiser removes from a part.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Files\Service\File\Sanitizer\PartRelationTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A relationship is covered when the last segment of its type URI is selected.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\PartRelationTypes::class)]
class PartRelationTypesTest extends TestCase {

	private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';

	/**
	 * The selection keeps its part and types.
	 *
	 * @return void
	 */
	public function testCarriesPartAndTypes(): void {
		$from = new PartRelationTypes(part: 'ppt/slides/slide1.xml', types: ['notesSlide']);

		$this->assertSame(expected: 'ppt/slides/slide1.xml', actual: $from->part);
		$this->assertSame(expected: ['notesSlide'], actual: $from->types);
	}//end testCarriesPartAndTypes()

	/**
	 * Only the selected last segments are covered, compared exactly.
	 *
	 * @return void
	 */
	public function testCoversTheSelectedTypesOnly(): void {
		$from = new PartRelationTypes(part: 'ppt/presentation.xml', types: ['commentAuthors', 'authors']);

		$this->assertTrue(condition: $from->covers(type: self::REL . 'commentAuthors'));
		$this->assertTrue(condition: $from->covers(type: 'http://schemas.microsoft.com/office/2018/10/relationships/authors'));
		$this->assertFalse(condition: $from->covers(type: self::REL . 'slide'));
		$this->assertFalse(condition: $from->covers(type: self::REL . 'Authors'));
	}//end testCoversTheSelectedTypesOnly()
}//end class
