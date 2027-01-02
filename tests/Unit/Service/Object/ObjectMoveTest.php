<?php

/**
 * ObjectMove carries one move between register/schema addresses: the state
 * before it (as stored, else as given, always a copy) and the answer it gives.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service\Object
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\MoveAddress;
use OCA\OpenRegister\Service\Object\ObjectMove;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for one object move.
 */
#[CoversClass(ObjectMove::class)]
#[UsesClass(MoveAddress::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ObjectMoveTest extends TestCase {

	/**
	 * The address of register and schema ids.
	 *
	 * @param int $register The register id.
	 * @param int $schema   The schema id.
	 *
	 * @return MoveAddress
	 */
	private function address(int $register, int $schema): MoveAddress {
		$reg = new Register();
		$reg->setId($register);
		$sch = new Schema();
		$sch->setId($schema);

		return new MoveAddress(register: $reg, schema: $sch);
	}//end address()

	/**
	 * A move of an object with the given uuid from 1/2 to 3/4.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return ObjectMove
	 */
	private function move(ObjectEntity $object): ObjectMove {
		return new ObjectMove(
			object: $object,
			source: $this->address(register: 1, schema: 2),
			target: $this->address(register: 3, schema: 4),
			actor: 'alice'
		);
	}//end move()

	/**
	 * The answer names the outcome, the object's uuid, both addresses and the errors.
	 *
	 * @return void
	 */
	public function testAnswerNamesOutcomeUuidAddressesAndErrors(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		self::assertSame(
			expected: [
				'moved' => false,
				'uuid' => 'obj-1',
				'from' => ['register' => 1, 'schema' => 2],
				'to' => ['register' => 3, 'schema' => 4],
				'errors' => ['schema' => 'target schema refuses it'],
			],
			actual: $this->move(object: $object)->answer(moved: false, errors: ['schema' => 'target schema refuses it'])
		);
	}//end testAnswerNamesOutcomeUuidAddressesAndErrors()

	/**
	 * Without a stored state, before() is a copy of the given object.
	 *
	 * @return void
	 */
	public function testBeforeIsACopyOfTheGivenObject(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		$before = $this->move(object: $object)->before();

		self::assertNotSame(expected: $object, actual: $before);
		self::assertSame(expected: 'obj-1', actual: $before->getUuid());
	}//end testBeforeIsACopyOfTheGivenObject()

	/**
	 * Once stored, before() is a copy of the stored state, not of the given object.
	 *
	 * @return void
	 */
	public function testBeforeIsACopyOfTheStoredStateOnceKnown(): void {
		$given = new ObjectEntity();
		$given->setUuid('obj-1');
		$stored = new ObjectEntity();
		$stored->setUuid('obj-1');
		$stored->setVersion('1.0.3');

		$move = $this->move(object: $given);
		self::assertSame(expected: $move, actual: $move->storedAs(stored: $stored));

		$before = $move->before();
		self::assertNotSame(expected: $stored, actual: $before);
		self::assertSame(expected: '1.0.3', actual: $before->getVersion());
	}//end testBeforeIsACopyOfTheStoredStateOnceKnown()
}//end class
