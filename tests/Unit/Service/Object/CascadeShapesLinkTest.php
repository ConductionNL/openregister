<?php

/**
 * Unit tests for CascadeShapes::cascadeLink().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\CascadeShapes;
use PHPUnit\Framework\TestCase;

/**
 * The link from a root's table through one cascade property.
 */
class CascadeShapesLinkTest extends TestCase {

	/**
	 * The link holds the root's table and the property's name and definition, and points at no child yet.
	 *
	 * @return void
	 */
	public function testTheLinkHoldsTheTableAndTheProperty(): void {
		$owner = new RegisterSchema(register: new Register(), schema: new Schema());

		$link = (new CascadeShapes())->cascadeLink(owner: $owner, name: 'lines', definition: ['type' => 'array', 'cascade' => true]);

		$this->assertSame(expected: $owner, actual: $link->owner);
		$this->assertSame(expected: 'lines', actual: $link->property->name);
		$this->assertSame(expected: ['type' => 'array', 'cascade' => true], actual: $link->property->definition);
		$this->assertNull(actual: $link->childTable);
		$this->assertSame(expected: '', actual: $link->id);
	}//end testTheLinkHoldsTheTableAndTheProperty()

	/**
	 * Two links built for different properties do not share state.
	 *
	 * @return void
	 */
	public function testEachCallBuildsItsOwnLink(): void {
		$shapes = new CascadeShapes();
		$owner  = new RegisterSchema(register: new Register(), schema: new Schema());

		$lines = $shapes->cascadeLink(owner: $owner, name: 'lines', definition: []);
		$notes = $shapes->cascadeLink(owner: $owner, name: 'notes', definition: ['cascade' => true]);

		$this->assertNotSame(expected: $lines, actual: $notes);
		$this->assertSame(expected: 'lines', actual: $lines->property->name);
		$this->assertSame(expected: 'notes', actual: $notes->property->name);
		$this->assertSame(expected: [], actual: $lines->property->definition);
	}//end testEachCallBuildsItsOwnLink()
}//end class
