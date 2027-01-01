<?php

/**
 * Unit tests for PatchOperation and ObjectPatch.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\ObjectRef;
use OCA\OpenRegister\Service\Sparql\SchemaRef;
use OCA\OpenRegister\Service\Sparql\Update\ObjectPatch;
use OCA\OpenRegister\Service\Sparql\Update\PatchOperation;
use PHPUnit\Framework\TestCase;


/**
 * PatchOperation changes the JSON at its pointer; ObjectPatch applies its
 * operations in order.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
class PatchOperationTest extends TestCase {

	/**
	 * Set writes the value, creating the nested nodes on the way.
	 *
	 * @return void
	 */
	public function testSetWritesNestedValues(): void {
		$data = (new PatchOperation(op: 'set', path: '/adres/straat', value: 'Kerkstraat'))->applyTo(data: ['adres' => 'oud']);
		$this->assertSame(['adres' => ['straat' => 'Kerkstraat']], $data);
		$this->assertSame(['bouwjaar' => 1950], (new PatchOperation(op: 'set', path: '/bouwjaar', value: 1950))->applyTo(data: ['bouwjaar' => 1900]));
	}//end testSetWritesNestedValues()

	/**
	 * Append starts or extends a list; pull removes the equal elements.
	 *
	 * @return void
	 */
	public function testAppendAndPullChangeLists(): void {
		$this->assertSame(['tags' => ['a']], (new PatchOperation(op: 'append', path: '/tags', value: 'a'))->applyTo(data: []));
		$this->assertSame(['tags' => ['a', 'b']], (new PatchOperation(op: 'append', path: '/tags', value: 'b'))->applyTo(data: ['tags' => [3 => 'a']]));
		$this->assertSame(['tags' => ['b']], (new PatchOperation(op: 'pull', path: '/tags', value: 'a'))->applyTo(data: ['tags' => ['a', 'b', 'a']]));
		$this->assertSame([], (new PatchOperation(op: 'pull', path: '/tags', value: 'a'))->applyTo(data: []));
	}//end testAppendAndPullChangeLists()

	/**
	 * Unset clears the value only when it holds the given one.
	 *
	 * @return void
	 */
	public function testUnsetClearsOnlyTheMatchingValue(): void {
		$this->assertSame(['naam' => null], (new PatchOperation(op: 'unset', path: '/naam', value: 'Huis'))->applyTo(data: ['naam' => 'Huis']));
		$this->assertSame(['naam' => 'Schuur'], (new PatchOperation(op: 'unset', path: '/naam', value: 'Huis'))->applyTo(data: ['naam' => 'Schuur']));
		$this->assertSame([], (new PatchOperation(op: 'unset', path: '/naam', value: 'Huis'))->applyTo(data: []));
	}//end testUnsetClearsOnlyTheMatchingValue()

	/**
	 * An empty pointer leaves the JSON as it is.
	 *
	 * @return void
	 */
	public function testEmptyPathChangesNothing(): void {
		$this->assertSame(['a' => 1], (new PatchOperation(op: 'set', path: '/', value: 2))->applyTo(data: ['a' => 1]));
	}//end testEmptyPathChangesNothing()

	/**
	 * ObjectPatch lists its operations and applies them in order.
	 *
	 * @return void
	 */
	public function testObjectPatchAppliesInOrder(): void {
		$patch = new ObjectPatch(target: new ObjectRef(table: new SchemaRef(register: 'bag', schema: 'pand'), uuid: '1'), create: true);
		$patch->add(operation: new PatchOperation(op: 'set', path: '/naam', value: 'Huis'));
		$patch->add(operation: new PatchOperation(op: 'unset', path: '/naam', value: 'Huis'));
		$patch->add(operation: new PatchOperation(op: 'append', path: '/tags', value: 'x'));
		$this->assertSame([['op' => 'set', 'path' => '/naam', 'value' => 'Huis'], ['op' => 'unset', 'path' => '/naam', 'value' => 'Huis'], ['op' => 'append', 'path' => '/tags', 'value' => 'x']], $patch->operations());
		$this->assertSame(['naam' => null, 'tags' => ['x']], $patch->applyTo(data: []));
	}//end testObjectPatchAppliesInOrder()
}//end class
