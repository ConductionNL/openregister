<?php

/**
 * Unit test for the writer of imported schemas (L1.8 import route).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaWriter;
use PHPUnit\Framework\TestCase;

/**
 * The writer creates through createFromArray, adds the schema to the target register once,
 * and reads a slug collision.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
class ImportedSchemaWriterTest extends TestCase {

	/**
	 * A created schema entity.
	 *
	 * @return Schema The schema.
	 */
	private function created(): Schema {
		$schema = new Schema();
		$schema->setId(12);
		$schema->setUuid('u-12');
		$schema->setSlug('don-api');
		return $schema;
	}//end created()

	/**
	 * The schema is created and added to the register's list once.
	 *
	 * @return void
	 */
	public function testWriteCreatesAndAddsToTheRegisterOnce(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->exactly(2))->method('createFromArray')->with(['slug' => 'don-api'])->willReturn($this->created());
		$register = new Register();
		$register->setSchemas([3]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);
		$registers->expects($this->once())->method('update')->with($register);

		$writer = new ImportedSchemaWriter(schemas: $schemas, registers: $registers);
		$first  = $writer->write(schema: ['slug' => 'don-api'], registerId: 5);
		$writer->write(schema: ['slug' => 'don-api'], registerId: 5);

		$this->assertSame(['id' => 12, 'uuid' => 'u-12', 'slug' => 'don-api', 'register' => 5], $first);
		$this->assertSame([3, 12], $register->getSchemas());
	}//end testWriteCreatesAndAddsToTheRegisterOnce()

	/**
	 * Without a target register nothing but the schema is written; a slug is taken when a schema holds it.
	 *
	 * @return void
	 */
	public function testNoRegisterAndSlugTaken(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('createFromArray')->willReturn($this->created());
		$schemas->method('findAll')->willReturnCallback(
			fn (?int $limit = null, ?int $offset = null, ?array $filters = []): array => array_filter([$this->created()], static fn (Schema $schema): bool => $schema->getSlug() === $filters['slug'])
		);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->never())->method('find');

		$writer = new ImportedSchemaWriter(schemas: $schemas, registers: $registers);

		$this->assertNull($writer->write(schema: ['slug' => 'don-api'], registerId: null)['register']);
		$this->assertTrue($writer->slugTaken(slug: 'don-api'));
		$this->assertFalse($writer->slugTaken(slug: 'don-other'));
	}//end testNoRegisterAndSlugTaken()

}//end class
