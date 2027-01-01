<?php

/**
 * Which schema an erasure reads for an object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureSchemaResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The object's schema id is looked up; no id or a failed lookup gives no schema.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\ErasureSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ErasureSchemaResolverTest extends TestCase {

	/**
	 * The schema the mapper finds for the object's id is returned.
	 *
	 * @return void
	 */
	public function testTheSchemaIsFoundById(): void {
		$schema = new Schema();
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->once())->method('find')->with(7)->willReturn($schema);

		$object = new ObjectEntity();
		$object->setSchema('7');

		$this->assertSame($schema, (new ErasureSchemaResolver(schemaMapper: $mapper))->schemaOf(object: $object));
	}//end testTheSchemaIsFoundById()

	/**
	 * An object without a schema id is not looked up.
	 *
	 * @return void
	 */
	public function testNoSchemaIdGivesNoSchema(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->never())->method('find');

		$this->assertNull((new ErasureSchemaResolver(schemaMapper: $mapper))->schemaOf(object: new ObjectEntity()));
	}//end testNoSchemaIdGivesNoSchema()

	/**
	 * A failed lookup gives no schema instead of an error.
	 *
	 * @return void
	 */
	public function testAFailedLookupGivesNoSchema(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->willThrowException(new RuntimeException('gone'));

		$object = new ObjectEntity();
		$object->setSchema('7');

		$this->assertNull((new ErasureSchemaResolver(schemaMapper: $mapper))->schemaOf(object: $object));
	}//end testAFailedLookupGivesNoSchema()
}//end class
