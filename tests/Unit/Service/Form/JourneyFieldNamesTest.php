<?php

/**
 * Tests for reading the field names of a journey's field entries and write mappings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\JourneyFieldNames;
use PHPUnit\Framework\TestCase;

/**
 * Tests for JourneyFieldNames.
 */
class JourneyFieldNamesTest extends TestCase {

	/**
	 * A string names itself; a map is named by its first non-empty `field`, `key` or `name`; anything else has no name.
	 *
	 * @return void
	 */
	public function testAFieldEntryIsNamedByItselfOrItsFirstNamingKey(): void {
		$names = new JourneyFieldNames();

		$this->assertSame(expected: 'email', actual: $names->nameOf(field: 'email'));
		$this->assertSame(expected: 'street', actual: $names->nameOf(field: ['field' => 'street', 'key' => 'k', 'name' => 'n']));
		$this->assertSame(expected: 'k', actual: $names->nameOf(field: ['field' => '', 'key' => 'k', 'name' => 'n']));
		$this->assertSame(expected: 'n', actual: $names->nameOf(field: ['field' => 7, 'name' => 'n']));
		$this->assertNull(actual: $names->nameOf(field: ['label' => 'Street']));
		$this->assertNull(actual: $names->nameOf(field: 42));
	}//end testAFieldEntryIsNamedByItselfOrItsFirstNamingKey()

	/**
	 * A plain write's mapping names every field it reads, `item.` fields included.
	 *
	 * @return void
	 */
	public function testAPlainWriteNamesEveryMappedField(): void {
		$names = (new JourneyFieldNames())->ofWrite(
			write: ['mapping' => ['fields' => ['name', ['field' => 'item.city'], ['key' => 'zip']]]]
		);

		$this->assertSame(expected: ['name', 'item.city', 'zip'], actual: $names);
	}//end testAPlainWriteNamesEveryMappedField()

	/**
	 * A repeating write leaves out its `item.<key>` fields: they are read from each item, not asked.
	 *
	 * @return void
	 */
	public function testARepeatingWriteLeavesOutItsItemFields(): void {
		$names = (new JourneyFieldNames())->ofWrite(
			write: ['forEach' => 'children', 'mapping' => ['fields' => ['parent', 'item.name', ['field' => 'item.age']]]]
		);

		$this->assertSame(expected: ['parent'], actual: $names);
	}//end testARepeatingWriteLeavesOutItsItemFields()

	/**
	 * A blank `forEach` is not a repeating write, and a write without a mapping names nothing.
	 *
	 * @return void
	 */
	public function testABlankForEachDoesNotRepeat(): void {
		$names = new JourneyFieldNames();

		$this->assertSame(expected: ['item.name'], actual: $names->ofWrite(write: ['forEach' => '  ', 'mapping' => ['fields' => ['item.name']]]));
		$this->assertSame(expected: [], actual: $names->ofWrite(write: ['schema' => 'person']));
	}//end testABlankForEachDoesNotRepeat()

	/**
	 * Only a non-empty string passes.
	 *
	 * @return void
	 */
	public function testOnlyANonEmptyStringPasses(): void {
		$names = new JourneyFieldNames();

		$this->assertSame(expected: 'intake', actual: $names->nonEmptyString(value: 'intake'));
		$this->assertNull(actual: $names->nonEmptyString(value: ''));
		$this->assertNull(actual: $names->nonEmptyString(value: null));
		$this->assertNull(actual: $names->nonEmptyString(value: 3));
	}//end testOnlyANonEmptyStringPasses()
}//end class
