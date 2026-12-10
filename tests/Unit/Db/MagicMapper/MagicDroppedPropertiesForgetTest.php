<?php

/**
 * The entity handed back after a write holds only what the row stored (#3673).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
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

use OCA\OpenRegister\Db\MagicMapper\MagicDroppedProperties;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests MagicDroppedProperties::forgetOn().
 *
 * @spec openspec/specs/silent-field-loss/spec.md
 */
final class MagicDroppedPropertiesForgetTest extends TestCase {

	private const UUID = 'f24350ea-03ea-494d-ad93-cafebfb25c7d';

	/**
	 * A schema declaring title and note.
	 *
	 * @return Schema The schema.
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string'], 'note' => ['type' => 'string']]);

		return $schema;
	}//end schema()

	/**
	 * An entity with the given object data.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntity The entity.
	 */
	private static function entity(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid(self::UUID);
		$entity->setObject($data);

		return $entity;
	}//end entity()

	/**
	 * An undeclared key the row could not hold is gone from the entity; the rest stays.
	 *
	 * @return void
	 */
	public function testAnUndeclaredKeyLeavesTheEntity(): void {
		$entity = self::entity(data: ['title' => 'T1', 'note' => 'x', 'bogus' => 'undeclared']);

		(new MagicDroppedProperties(logger: new NullLogger()))->forgetOn(entity: $entity, schema: self::schema());

		$this->assertSame(expected: ['id' => self::UUID, 'title' => 'T1', 'note' => 'x'], actual: $entity->getObject());
	}//end testAnUndeclaredKeyLeavesTheEntity()

	/**
	 * Metadata and identifier keys are no user data and stay; nothing dropped leaves the entity as it was.
	 *
	 * @return void
	 */
	public function testMetadataAndAFullyDeclaredObjectStay(): void {
		$data   = ['title' => 'T1', '_owner' => 'admin', '@self' => ['id' => self::UUID], 'uuid' => self::UUID];
		$entity = self::entity(data: $data);

		(new MagicDroppedProperties(logger: new NullLogger()))->forgetOn(entity: $entity, schema: self::schema());

		$this->assertSame(expected: array_replace(['id' => self::UUID], $data), actual: $entity->getObject());
	}//end testMetadataAndAFullyDeclaredObjectStay()

	/**
	 * A schema that declares no properties at all leaves the entity alone.
	 *
	 * @return void
	 */
	public function testASchemaWithoutPropertiesLeavesTheEntityAlone(): void {
		$entity = self::entity(data: ['title' => 'T1', 'bogus' => 'x']);

		(new MagicDroppedProperties(logger: new NullLogger()))->forgetOn(entity: $entity, schema: new Schema());

		$this->assertSame(expected: ['id' => self::UUID, 'title' => 'T1', 'bogus' => 'x'], actual: $entity->getObject());
	}//end testASchemaWithoutPropertiesLeavesTheEntityAlone()
}//end class
