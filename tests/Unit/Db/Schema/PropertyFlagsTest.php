<?php

/**
 * PropertyFlagsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\PropertyFlags;
use PHPUnit\Framework\TestCase;

/**
 * Tests the flagged-property lookup moved out of Schema, and that Schema still answers through it.
 */
class PropertyFlagsTest extends TestCase {

	/**
	 * Only properties whose flag is exactly true are named, in schema order.
	 *
	 * @return void
	 */
	public function testNamesOnlyPropertiesWithTheFlagExactlyTrue(): void {
		$properties = [
			'bsn'     => ['type' => 'string', 'x-openregister-personal' => true],
			'name'    => ['type' => 'string'],
			'email'   => ['type' => 'string', 'x-openregister-personal' => 'true'],
			'phone'   => ['type' => 'string', 'x-openregister-personal' => 1],
			'broken'  => 'not-an-array',
			'address' => ['type' => 'string', 'x-openregister-personal' => true],
			42        => ['x-openregister-personal' => true],
		];

		$names = (new PropertyFlags())->names(properties: $properties, flag: 'x-openregister-personal');

		$this->assertSame(['bsn', 'address', '42'], $names);
	}//end testNamesOnlyPropertiesWithTheFlagExactlyTrue()

	/**
	 * No properties, or null, name nothing.
	 *
	 * @return void
	 */
	public function testNoPropertiesNameNothing(): void {
		$flags = new PropertyFlags();

		$this->assertSame([], $flags->names(properties: null, flag: 'x-openregister-encrypted'));
		$this->assertSame([], $flags->names(properties: [], flag: 'x-openregister-encrypted'));
	}//end testNoPropertiesNameNothing()

	/**
	 * Schema's encrypted, personal and write-only answers keep their meaning and do not mix the flags.
	 *
	 * @return void
	 */
	public function testSchemaAnswersThroughTheFlags(): void {
		$schema = new Schema();
		$schema->setProperties([
			'iban'  => ['type' => 'string', 'x-openregister-encrypted' => true],
			'bsn'  => ['type' => 'string', 'x-openregister-personal' => true],
			'token' => ['type' => 'string', 'writeOnly' => true],
			'note' => ['type' => 'string'],
		]);

		$this->assertTrue($schema->hasEncryptedProperties());
		$this->assertSame(['iban'], $schema->getEncryptedProperties());
		$this->assertSame(['bsn'], $schema->getPersonalProperties());
		$this->assertTrue($schema->hasWriteOnlyProperties());
		$this->assertSame(['token'], $schema->getWriteOnlyProperties());

		$plain = new Schema();
		$plain->setProperties(['note' => ['type' => 'string', 'x-openregister-encrypted' => false]]);

		$this->assertFalse($plain->hasEncryptedProperties());
		$this->assertSame([], $plain->getEncryptedProperties());
		$this->assertSame([], $plain->getPersonalProperties());
		$this->assertFalse($plain->hasWriteOnlyProperties());
		$this->assertSame([], $plain->getWriteOnlyProperties());
	}//end testSchemaAnswersThroughTheFlags()
}//end class
