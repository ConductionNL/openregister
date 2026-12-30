<?php

/**
 * PlaceholderStoredRows carries a file's stored rows, and PlaceholderLookup reads them through it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator;
use OCA\OpenRegister\Files\Service\File\PlaceholderLookup;
use OCA\OpenRegister\Files\Service\File\PlaceholderStoredRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\PlaceholderStoredRows::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\PlaceholderLookup::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator::class)]
class PlaceholderStoredRowsTest extends TestCase {

	/**
	 * Empty by default: no rows, no grounds.
	 *
	 * @return void
	 */
	public function testEmptyByDefault(): void {
		$stored = new PlaceholderStoredRows();

		$this->assertSame(expected: [], actual: $stored->entityRows);
		$this->assertSame(expected: [], actual: $stored->grounds);
	}//end testEmptyByDefault()

	/**
	 * The lookup answers from the stored rows it was given.
	 *
	 * @return void
	 */
	public function testTheLookupReadsTheStoredRows(): void {
		$lookup = new PlaceholderLookup(
			skippedValues: ['n.v.t.'],
			stored: new PlaceholderStoredRows(
				entityRows: ['Jan Jansen' => ['id' => 7, 'type' => 'person']],
				grounds: ['Jan Jansen' => ['5.1.2e']]
			),
			translator: PlaceholderIdTranslator::perDocument(),
			maskForms: ['person' => ['form' => 'initials']]
		);

		$this->assertTrue(condition: $lookup->isSkipped(text: 'n.v.t.'));
		$this->assertFalse(condition: $lookup->isSkipped(text: 'Jan Jansen'));
		$this->assertSame(expected: ['5.1.2e'], actual: $lookup->groundsFor(text: ' Jan Jansen '));
		$this->assertSame(expected: [], actual: $lookup->groundsFor(text: 'Piet'));
	}//end testTheLookupReadsTheStoredRows()
}//end class
