<?php

/**
 * Tests that a save says which undeclared properties it dropped, single and bulk.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/portable-flows/specs/object-save-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicDroppedProperties;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkDroppedProperties;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Dropped properties: the warning, `@self.droppedProperties`, the bulk result list, and bulk row shapes.
 *
 * @spec openspec/changes/portable-flows/specs/object-save-semantics/spec.md
 */
final class DroppedPropertiesReportedTest extends TestCase {

	private const UUID = 'f24350ea-03ea-494d-ad93-cafebfb25c7d';

	/**
	 * A schema declaring title and note.
	 *
	 * @return Schema
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string'], 'note' => ['type' => 'string']]);

		return $schema;
	}//end schema()

	/**
	 * The single save marks the entity, and @self carries the dropped names.
	 *
	 * @return void
	 */
	public function testSingleSaveListsDroppedPropertiesInSelf(): void {
		$entity = new ObjectEntity();
		$entity->setUuid(self::UUID);
		$entity->setObject(['title' => 'T1', 'bogus' => 1, 'extra' => 'x', '_owner' => 'admin']);

		(new MagicDroppedProperties(logger: new NullLogger()))->forgetOn(entity: $entity, schema: self::schema());

		$this->assertSame(['bogus', 'extra'], $entity->getDroppedProperties());
		$this->assertSame(['bogus', 'extra'], $entity->getObjectArray()['droppedProperties']);
	}//end testSingleSaveListsDroppedPropertiesInSelf()

	/**
	 * A property the schema does not declare is named in the response and is not kept on the object.
	 *
	 * @spec openspec/specs/object-save-semantics/spec.md#scenario-single-save
	 *
	 * @return void
	 */
	public function testAnUndeclaredPropertyIsReportedAndNotStored(): void {
		$entity = new ObjectEntity();
		$entity->setUuid(self::UUID);
		$entity->setObject(['title' => 'T1', 'bogus' => 1]);

		(new MagicDroppedProperties(logger: new NullLogger()))->forgetOn(entity: $entity, schema: self::schema());

		$this->assertSame(['bogus'], $entity->getDroppedProperties());
		$this->assertArrayNotHasKey('bogus', $entity->getObject());
		$this->assertSame('T1', $entity->getObject()['title']);
	}//end testAnUndeclaredPropertyIsReportedAndNotStored()

	/**
	 * Nothing dropped leaves @self without the key.
	 *
	 * @return void
	 */
	public function testNothingDroppedLeavesSelfWithoutTheKey(): void {
		$entity = new ObjectEntity();
		$entity->setUuid(self::UUID);
		$entity->setObject(['title' => 'T1']);

		(new MagicDroppedProperties(logger: new NullLogger()))->forgetOn(entity: $entity, schema: self::schema());

		$this->assertNull($entity->getDroppedProperties());
		$this->assertArrayNotHasKey('droppedProperties', $entity->getObjectArray());
	}//end testNothingDroppedLeavesSelfWithoutTheKey()

	/**
	 * The bulk collector lists dropped names per uuid and warns once per property.
	 *
	 * @return void
	 */
	public function testBulkCollectorListsPerUuidAndWarnsOnce(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('bogus'));

		$collector = new BulkDroppedProperties(logger: $logger);
		$collector->record(uuid: 'a', data: ['title' => 'x', 'bogus' => 1], schema: self::schema());
		$collector->record(uuid: 'b', data: ['title' => 'y', 'bogus' => 2], schema: self::schema());
		$collector->record(uuid: 'c', data: ['title' => 'z'], schema: self::schema());
		$collector->record(uuid: 'd', data: ['bogus' => 3], schema: null);

		$this->assertSame(['a' => ['bogus'], 'b' => ['bogus']], $collector->all());
	}//end testBulkCollectorListsPerUuidAndWarnsOnce()

	/**
	 * Identifier and metadata keys are not user data; a bulk row on a schema that declares nothing lists nothing.
	 *
	 * @return void
	 */
	public function testUndeclaredInSkipsMetadataAndAnEmptySchemaListsNothing(): void {
		$this->assertSame(['a'], MagicDroppedProperties::undeclaredIn(data: ['a' => 1, 'id' => 'x', '@type' => 't', '_owner' => 'o'], declared: ['b' => []]));

		$collector = new BulkDroppedProperties(logger: new NullLogger());
		$collector->record(uuid: 'a', data: ['bogus' => 1], schema: new Schema());
		$this->assertSame([], $collector->all());
	}//end testUndeclaredInSkipsMetadataAndAnEmptySchemaListsNothing()

	/**
	 * Bulk rows are written per shape, so a row never takes NULL for a column only another row carries.
	 *
	 * @return void
	 */
	public function testRowsAreGroupedByShapeInInputOrder(): void {
		$rows = [
			['_uuid' => '1', 'title' => 'a', 'note' => 'n'],
			['_uuid' => '2', 'title' => 'b'],
			['note' => 'm', '_uuid' => '3', 'title' => 'c'],
			['_uuid' => '4', 'title' => null],
		];

		$groups = array_values(MagicBulkHandler::rowsByShape(rows: $rows));

		$this->assertSame([[$rows[0], $rows[2]], [$rows[1], $rows[3]]], $groups);
	}//end testRowsAreGroupedByShapeInInputOrder()
}//end class
