<?php

/**
 * MagicHandlerSlots: the handlers a MagicMapper builds on first use, held in one object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicHandlerSlots;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Pins that every slot starts empty, that a mapper keeps one slots object, and that the test
 * helper reaches a slot and a plain mapper field alike.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicHandlerSlots::class)]
#[CoversClass(\OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields::class)]
class MagicHandlerSlotsTest extends TestCase {

	/**
	 * Every handler slot is null until the mapper builds that handler.
	 *
	 * @return void
	 */
	public function testEverySlotStartsEmpty(): void {
		$slots = new MagicHandlerSlots();
		$names = array_map(
			static fn (ReflectionProperty $property): string => $property->getName(),
			(new ReflectionClass(objectOrClass: MagicHandlerSlots::class))->getProperties()
		);

		$this->assertCount(expectedCount: 12, haystack: $names);
		foreach ($names as $name) {
			$this->assertNull(actual: $slots->$name, message: $name);
		}
	}//end testEverySlotStartsEmpty()

	/**
	 * A mapper built without its constructor makes its slots on first use and keeps them.
	 *
	 * @return void
	 */
	public function testAMapperKeepsOneSlotsObject(): void {
		$mapper = (new ReflectionClass(objectOrClass: MagicMapper::class))->newInstanceWithoutConstructor();
		$read   = new ReflectionMethod(objectOrMethod: MagicMapper::class, method: 'slots');
		$bulk   = $this->createMock(originalClassName: MagicBulkHandler::class);

		$read->invoke($mapper)->bulkHandler = $bulk;

		$this->assertSame(expected: $read->invoke($mapper), actual: $read->invoke($mapper));
		$this->assertSame(expected: $bulk, actual: $read->invoke($mapper)->bulkHandler);
	}//end testAMapperKeepsOneSlotsObject()

	/**
	 * The test helper sets a handler on the slots and any other field on the mapper.
	 *
	 * @return void
	 */
	public function testTheHelperFindsTheHolderOfAField(): void {
		$mapper = (new ReflectionClass(objectOrClass: MagicMapper::class))->newInstanceWithoutConstructor();
		$bulk   = $this->createMock(originalClassName: MagicBulkHandler::class);

		MagicMapperFields::set('bulkHandler', $mapper, $bulk);
		MagicMapperFields::set('writeState', $mapper, null);

		$slots = (new ReflectionMethod(objectOrMethod: MagicMapper::class, method: 'slots'))->invoke($mapper);
		$this->assertSame(expected: $bulk, actual: $slots->bulkHandler);
		$this->assertSame(expected: $bulk, actual: MagicMapperFields::get('bulkHandler', $mapper));
		$this->assertNull(actual: MagicMapperFields::get('writeState', $mapper));
	}//end testTheHelperFindsTheHolderOfAField()
}//end class
