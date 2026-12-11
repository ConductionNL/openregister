<?php

/**
 * DocumentReferenceMapTailTest: a file property the object does not carry is left out.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentReferenceMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * DocumentReferenceMap::rewriteObject() for an absent property.
 */
#[CoversClass(DocumentReferenceMap::class)]
class DocumentReferenceMapTailTest extends TestCase {

	/**
	 * An absent file property is not added; a present one is rewritten.
	 *
	 * @return void
	 */
	public function testAnAbsentPropertyIsNotAdded(): void {
		$rewritten = (new DocumentReferenceMap())->rewriteObject(
			object: ['title' => 'Nota', 'bijlage' => 7],
			properties: ['document', 'bijlage'],
			moved: [7 => 70]
		);

		$this->assertSame(['title' => 'Nota', 'bijlage' => 70], $rewritten);
	}//end testAnAbsentPropertyIsNotAdded()
}//end class
