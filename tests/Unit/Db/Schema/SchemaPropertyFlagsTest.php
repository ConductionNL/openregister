<?php

/**
 * The flagged properties of a schema: only a literal true counts, names come
 * back in schema order, and the entity's readers answer through the helper.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\SchemaPropertyFlags;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaPropertyFlags::class)]
#[UsesClass(Schema::class)]
class SchemaPropertyFlagsTest extends TestCase {

	private const PROPERTIES = [
		'name' => ['type' => 'string', 'x-openregister-personal' => true],
		'token' => ['type' => 'string', 'writeOnly' => true, 'x-openregister-encrypted' => true],
		'bsn' => ['type' => 'string', 'x-openregister-personal' => true, 'x-openregister-encrypted' => true],
		'note' => ['type' => 'string', 'writeOnly' => 'true'],
		'count' => ['type' => 'integer', 'writeOnly' => 1],
		'broken' => 'not an array',
	];

	public function testOnlyALiteralTrueFlagsAPropertyAndNamesKeepSchemaOrder(): void {
		$flags = new SchemaPropertyFlags();

		$this->assertSame(['token'], $flags->named(properties: self::PROPERTIES, flag: SchemaPropertyFlags::WRITE_ONLY));
		$this->assertSame(['token', 'bsn'], $flags->named(properties: self::PROPERTIES, flag: SchemaPropertyFlags::ENCRYPTED));
		$this->assertSame(['name', 'bsn'], $flags->named(properties: self::PROPERTIES, flag: SchemaPropertyFlags::PERSONAL));
	}//end testOnlyALiteralTrueFlagsAPropertyAndNamesKeepSchemaOrder()

	public function testAnyAnswersWhetherSomePropertyIsFlagged(): void {
		$flags = new SchemaPropertyFlags();

		$this->assertTrue($flags->any(properties: self::PROPERTIES, flag: SchemaPropertyFlags::WRITE_ONLY));
		$this->assertFalse($flags->any(properties: ['note' => ['writeOnly' => 'true']], flag: SchemaPropertyFlags::WRITE_ONLY));
		$this->assertFalse($flags->any(properties: null, flag: SchemaPropertyFlags::ENCRYPTED));
		$this->assertSame([], $flags->named(properties: [], flag: SchemaPropertyFlags::PERSONAL));
	}//end testAnyAnswersWhetherSomePropertyIsFlagged()

	public function testTheSchemaReadersAnswerThroughTheHelper(): void {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);

		$this->assertTrue($schema->hasWriteOnlyProperties());
		$this->assertSame(['token'], $schema->getWriteOnlyProperties());
		$this->assertTrue($schema->hasEncryptedProperties());
		$this->assertSame(['token', 'bsn'], $schema->getEncryptedProperties());
		$this->assertSame(['name', 'bsn'], $schema->getPersonalProperties());

		$empty = new Schema();
		$this->assertFalse($empty->hasWriteOnlyProperties());
		$this->assertFalse($empty->hasEncryptedProperties());
		$this->assertSame([], $empty->getPersonalProperties());
	}//end testTheSchemaReadersAnswerThroughTheHelper()
}//end class
