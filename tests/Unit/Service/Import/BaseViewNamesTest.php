<?php

/**
 * The record-view names of a base export's view list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Service\Import\BaseViewNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * BaseViewNames::of().
 */
#[CoversClass(BaseViewNames::class)]
class BaseViewNamesTest extends TestCase {

	/**
	 * A view list that is not a list has no names.
	 *
	 * @return void
	 */
	public function testViewsThatAreNotAListHaveNoNames(): void {
		$this->assertSame([], BaseViewNames::of(views: 'grid'));
		$this->assertSame([], BaseViewNames::of(views: null));
	}//end testViewsThatAreNotAListHaveNoNames()

	/**
	 * Forms and unnamed views are left out, a title stands in for a name, and each name is kept once.
	 *
	 * @return void
	 */
	public function testRecordViewsAreNamedOnceInSourceOrder(): void {
		$names = BaseViewNames::of(
			views: [
				['type' => 'grid', 'name' => ' Alle zaken '],
				['type' => 'FORM', 'name' => 'Aanvraag'],
				['type' => 'kanban', 'title' => 'Bord'],
				['type' => 'grid', 'name' => 'Alle zaken'],
				['type' => 'grid'],
				'not a view',
			]
		);

		$this->assertSame(['Alle zaken', 'Bord'], $names);
	}//end testRecordViewsAreNamedOnceInSourceOrder()
}//end class
