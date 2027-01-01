<?php

/**
 * NestedHealTarget: the key a healed table is marked by, and the step one level down.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\NestedHealTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\NestedHealTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
class NestedHealTargetTest extends TestCase {

	/**
	 * A register with the given id.
	 *
	 * @param int $id The id.
	 *
	 * @return Register
	 */
	private static function register(int $id): Register {
		$register = new Register();
		$register->setId($id);
		return $register;
	}//end register()

	/**
	 * A schema with the given id.
	 *
	 * @param int $id The id.
	 *
	 * @return Schema
	 */
	private static function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}//end schema()

	/**
	 * The saved schema starts at depth 0 and is keyed by register and schema id.
	 *
	 * @return void
	 */
	public function testTheSavedSchemaIsDepthZeroKeyedByRegisterAndSchema(): void {
		$target = new NestedHealTarget(table: new RegisterSchema(register: self::register(4), schema: self::schema(7)));

		$this->assertSame(0, $target->depth);
		$this->assertSame('4_7', $target->key());
	}//end testTheSavedSchemaIsDepthZeroKeyedByRegisterAndSchema()

	/**
	 * A nested step names its own register and schema, one level deeper.
	 *
	 * @return void
	 */
	public function testANestedStepIsOneLevelDeeper(): void {
		$register = self::register(5);
		$schema = self::schema(9);
		$parent = new NestedHealTarget(table: new RegisterSchema(register: self::register(4), schema: self::schema(7)), depth: 2);
		$nested = $parent->nested(register: $register, schema: $schema);

		$this->assertSame($register, $nested->register);
		$this->assertSame($schema, $nested->schema);
		$this->assertSame(3, $nested->depth);
		$this->assertSame('5_9', $nested->key());
	}//end testANestedStepIsOneLevelDeeper()
}//end class
