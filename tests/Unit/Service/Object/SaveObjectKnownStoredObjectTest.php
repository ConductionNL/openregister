<?php

/**
 * OpenRegister - reuse of the row the caller already found.
 *
 * Pins when SaveObject hands out a copy of the caller's row instead of looking
 * the object up again: only for the live row of the call's uuid, register and
 * schema.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec exclude Performance only: the same row the lookup would return, without a second query.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveCall;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Tests SaveObject::knownStoredObject through its two scope helpers.
 */
#[CoversClass(SaveObject::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectSaveCall::class)]
class SaveObjectKnownStoredObjectTest extends TestCase {

	/**
	 * Build a stored row in register 3, schema 4, with the uuid and deleted stamp given.
	 *
	 * @param string      $uuid    The row's uuid.
	 * @param string|null $deleted The row's deleted stamp, or null when live.
	 *
	 * @return ObjectEntity The row.
	 */
	private function row(string $uuid='ABC-1', ?string $deleted=null): ObjectEntity {
		$row = new ObjectEntity();
		$row->setUuid($uuid);
		$row->setRegister('3');
		$row->setSchema('4');
		if ($deleted !== null) {
			$row->setDeleted(['deleted' => $deleted]);
		}

		return $row;
	}//end row()

	/**
	 * Build a save call for the uuid, with the register and schema ids given (null for none).
	 *
	 * @param ObjectEntity|null $stored   The caller's row.
	 * @param string|null       $uuid     The call's uuid.
	 * @param int|null          $register The call's register id, or null for no register.
	 * @param int|null          $schema   The call's schema id, or null for no schema.
	 *
	 * @return ObjectSaveCall The call.
	 */
	private function call(?ObjectEntity $stored, ?string $uuid='abc-1', ?int $register=3, ?int $schema=4): ObjectSaveCall {
		$call         = new ObjectSaveCall();
		$call->stored = $stored;
		$call->uuid   = $uuid;
		if ($register !== null) {
			$call->register = new Register();
			$call->register->setId($register);
		}

		if ($schema !== null) {
			$call->schema = new Schema();
			$call->schema->setId($schema);
		}

		return $call;
	}//end call()

	/**
	 * Run the private knownStoredObject on a call.
	 *
	 * @param ObjectSaveCall $call The call.
	 *
	 * @return ObjectEntity|null What it answers.
	 */
	private function known(ObjectSaveCall $call): ?ObjectEntity {
		$method = new ReflectionMethod(SaveObject::class, 'knownStoredObject');
		$method->setAccessible(true);

		return $method->invoke(null, $call);
	}//end known()

	/**
	 * The live row of the call's uuid, register and schema comes back as a copy.
	 *
	 * @return void
	 */
	public function testALiveMatchingRowIsReturnedAsACopy(): void {
		$stored = $this->row();
		$known  = $this->known(call: $this->call(stored: $stored));

		$this->assertInstanceOf(ObjectEntity::class, $known);
		$this->assertNotSame($stored, $known);
		$this->assertSame('ABC-1', $known->getUuid());
	}//end testALiveMatchingRowIsReturnedAsACopy()

	/**
	 * A call without a register or a schema accepts a row from any.
	 *
	 * @return void
	 */
	public function testACallWithoutRegisterOrSchemaAcceptsTheRow(): void {
		$this->assertNotNull($this->known(call: $this->call(stored: $this->row(), register: null, schema: null)));
	}//end testACallWithoutRegisterOrSchemaAcceptsTheRow()

	/**
	 * No row, or no uuid on the call, means the save looks the object up itself.
	 *
	 * @return void
	 */
	public function testNoRowOrNoUuidMeansALookup(): void {
		$this->assertNull($this->known(call: $this->call(stored: null)));
		$this->assertNull($this->known(call: $this->call(stored: $this->row(), uuid: null)));
	}//end testNoRowOrNoUuidMeansALookup()

	/**
	 * A row with another uuid, register or schema, or a deleted one, is not reused.
	 *
	 * @return void
	 */
	public function testARowOutsideTheCallIsNotReused(): void {
		$this->assertNull($this->known(call: $this->call(stored: $this->row(uuid: 'OTHER'))));
		$this->assertNull($this->known(call: $this->call(stored: $this->row(), register: 9)));
		$this->assertNull($this->known(call: $this->call(stored: $this->row(), schema: 9)));
		$this->assertNull($this->known(call: $this->call(stored: $this->row(deleted: '2026-12-01'))));
	}//end testARowOutsideTheCallIsNotReused()
}//end class
