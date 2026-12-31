<?php

/**
 * PropertyReadRules hands only a stored schema to the property RBAC handler.
 *
 * Any other Kernel schema is answered closed: no property is readable and the filtered
 * object is empty. A stored schema gets the handler's own answer, unchanged.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\PropertyReadRules;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PropertyReadRules.
 */
class PropertyReadRulesTest extends TestCase {

	/**
	 * A stored schema gets the handler's answer for the property it names.
	 *
	 * @return void
	 */
	public function testCouldReadPropertyAsksTheHandlerForAStoredSchema(): void {
		$schema  = new Schema();
		$handler = $this->createMock(PropertyRbacHandlerInterface::class);
		$handler->expects($this->exactly(2))
			->method('couldReadProperty')
			->willReturnCallback(
				static function (Schema $given, string $property) use ($schema): bool {
					self::assertSame($schema, $given);
					return $property === 'title';
				}
			);

		$rules = new PropertyReadRules($handler);

		$this->assertTrue($rules->couldReadProperty($schema, 'title'));
		$this->assertFalse($rules->couldReadProperty($schema, 'bsn'));
	}//end testCouldReadPropertyAsksTheHandlerForAStoredSchema()

	/**
	 * Another Kernel schema reads no property, and the handler is not asked.
	 *
	 * @return void
	 */
	public function testCouldReadPropertyIsFalseForASchemaThatIsNotStored(): void {
		$handler = $this->createMock(PropertyRbacHandlerInterface::class);
		$handler->expects($this->never())->method('couldReadProperty');

		$rules = new PropertyReadRules($handler);

		$this->assertFalse($rules->couldReadProperty($this->createMock(SchemaInterface::class), 'title'));
	}//end testCouldReadPropertyIsFalseForASchemaThatIsNotStored()

	/**
	 * A stored schema's object is filtered by the handler and returned as the handler gives it.
	 *
	 * @return void
	 */
	public function testFilterReadablePropertiesReturnsTheHandlersFilteredObject(): void {
		$schema   = new Schema();
		$object   = ['title' => 'Permit', 'bsn' => '123456782'];
		$filtered = ['title' => 'Permit'];

		$handler = $this->createMock(PropertyRbacHandlerInterface::class);
		$handler->expects($this->once())
			->method('filterReadableProperties')
			->with($this->identicalTo($schema), $object)
			->willReturn($filtered);

		$rules = new PropertyReadRules($handler);

		$this->assertSame($filtered, $rules->filterReadableProperties($schema, $object));
	}//end testFilterReadablePropertiesReturnsTheHandlersFilteredObject()

	/**
	 * Another Kernel schema filters the whole object away, and the handler is not asked.
	 *
	 * @return void
	 */
	public function testFilterReadablePropertiesIsEmptyForASchemaThatIsNotStored(): void {
		$handler = $this->createMock(PropertyRbacHandlerInterface::class);
		$handler->expects($this->never())->method('filterReadableProperties');

		$rules = new PropertyReadRules($handler);

		$this->assertSame(
			[],
			$rules->filterReadableProperties($this->createMock(SchemaInterface::class), ['title' => 'Permit'])
		);
	}//end testFilterReadablePropertiesIsEmptyForASchemaThatIsNotStored()
}//end class
