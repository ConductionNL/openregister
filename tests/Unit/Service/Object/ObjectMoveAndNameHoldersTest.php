<?php

/**
 * The value holders of an object move and of a translated name keep what they
 * were given: MovedObject names the uuid and its new address, ObjectAddress the
 * register and schema, TranslatedNameSource the stored language maps and the
 * resolved texts in their order.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use Error;
use OCA\OpenRegister\Service\Object\MovedObject;
use OCA\OpenRegister\Service\Object\ObjectAddress;
use OCA\OpenRegister\Service\Object\TranslatedNameSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the object move and translated name value holders.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
 */
#[CoversClass(MovedObject::class)]
#[CoversClass(ObjectAddress::class)]
#[CoversClass(TranslatedNameSource::class)]
final class ObjectMoveAndNameHoldersTest extends TestCase {
	/**
	 * An address keeps its register and schema apart.
	 *
	 * @return void
	 */
	public function testAddressKeepsRegisterAndSchema(): void {
		$address = new ObjectAddress(register: 7, schema: 12);

		$this->assertSame(7, $address->register);
		$this->assertSame(12, $address->schema);
	}//end testAddressKeepsRegisterAndSchema()

	/**
	 * A moved object names its uuid and the very address it moved to.
	 *
	 * @return void
	 */
	public function testMovedObjectNamesUuidAndNewAddress(): void {
		$to    = new ObjectAddress(register: 3, schema: 9);
		$moved = new MovedObject(uuid: '0b7c4f1e-5d2a-4c1b-9e8f-1a2b3c4d5e6f', to: $to);

		$this->assertSame('0b7c4f1e-5d2a-4c1b-9e8f-1a2b3c4d5e6f', $moved->uuid);
		$this->assertSame($to, $moved->to);
		$this->assertSame(3, $moved->to->register);
		$this->assertSame(9, $moved->to->schema);
	}//end testMovedObjectNamesUuidAndNewAddress()

	/**
	 * A name source keeps the stored maps and the resolved texts, keys and order intact.
	 *
	 * @return void
	 */
	public function testNameSourceKeepsMapsAndTextsInOrder(): void {
		$maps  = [
			'title' => ['nl' => 'Vergunning', 'en' => 'Permit'],
			'name'  => 'Plain name',
		];
		$texts = [
			'title' => 'Permit',
			'name'  => 'Plain name',
		];

		$source = new TranslatedNameSource(maps: $maps, texts: $texts);

		$this->assertSame($maps, $source->maps);
		$this->assertSame($texts, $source->texts);
		$this->assertSame(['title', 'name'], array_keys($source->maps));
	}//end testNameSourceKeepsMapsAndTextsInOrder()

	/**
	 * The holders are read-only: a write after construction is refused.
	 *
	 * @return void
	 */
	public function testHoldersAreReadOnly(): void {
		$address = new ObjectAddress(register: 1, schema: 2);

		$this->expectException(Error::class);
		$address->register = 5;
	}//end testHoldersAreReadOnly()
}//end class
