<?php

/**
 * The schema, register and run lookups of the schema-migration routes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationLookup;
use OCA\OpenRegister\Controller\Support\SchemaMigrationMappers;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelogMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaObjectReaderInterface;
use OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SchemaMigrationLookup.
 */
class SchemaMigrationLookupTest extends TestCase {

	/**
	 * A schema that exists is returned; a missing one is a 404.
	 *
	 * @return void
	 */
	public function testAMissingSchemaIsA404(): void {
		$schema = new Schema();
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static fn (int $id) => match ($id) { 1 => $schema, default => throw new DoesNotExistException('gone') }
		);
		$lookup = $this->lookup(schemas: $schemas);

		$this->assertSame($schema, $lookup->schema(id: 1));
		$missing = $lookup->schema(id: 2);
		$this->assertInstanceOf(JSONResponse::class, $missing);
		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(['error' => 'Schema not found'], $missing->getData());
	}//end testAMissingSchemaIsA404()

	/**
	 * A schema no register holds is a 422; otherwise its register id is returned.
	 *
	 * @return void
	 */
	public function testTheRegisterOfASchema(): void {
		$reader = $this->createMock(SchemaObjectReaderInterface::class);
		$reader->method('resolveRegisterId')->willReturnCallback(static fn (int $schemaId) => match ($schemaId) { 1 => 7, default => null });
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$lookup = $this->lookup(schemas: $schemas, reader: $reader);

		$this->assertSame(7, $lookup->registerIdFor(id: 1));
		$none = $lookup->registerIdOf(id: 2);
		$this->assertInstanceOf(JSONResponse::class, $none);
		$this->assertSame(422, $none->getStatus());
	}//end testTheRegisterOfASchema()

	/**
	 * The register of a schema that does not exist is the schema's 404, before the register is looked up.
	 *
	 * @return void
	 */
	public function testTheRegisterOfAMissingSchemaIsA404(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
		$reader = $this->createMock(SchemaObjectReaderInterface::class);
		$reader->expects($this->never())->method('resolveRegisterId');

		$answer = $this->lookup(schemas: $schemas, reader: $reader)->registerIdFor(id: 3);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(404, $answer->getStatus());
	}//end testTheRegisterOfAMissingSchemaIsA404()

	/**
	 * A run of the schema is returned; a missing run or one of another schema is a 404.
	 *
	 * @return void
	 */
	public function testARunMustExistAndBelongToTheSchema(): void {
		$run = new SchemaRun();
		$run->setSchemaId(1);
		$runs = $this->createMock(SchemaRunMapperInterface::class);
		$runs->method('find')->willReturnCallback(
			static fn (int $id) => match ($id) { 10 => $run, default => throw new DoesNotExistException('gone') }
		);
		$lookup = $this->lookup(runs: $runs);

		$this->assertSame($run, $lookup->runOfSchema(id: 1, run: 10));
		$this->assertSame(['error' => 'Run does not belong to this schema'], $lookup->runOfSchema(id: 2, run: 10)->getData());
		$missing = $lookup->runOfSchema(id: 1, run: 11);
		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(['error' => 'Run not found'], $missing->getData());
	}//end testARunMustExistAndBelongToTheSchema()

	/**
	 * A lookup over the given mappers and object reader, mocks for the rest.
	 *
	 * @param SchemaMapperInterface|null       $schemas The schema mapper.
	 * @param SchemaRunMapperInterface|null    $runs    The run mapper.
	 * @param SchemaObjectReaderInterface|null $reader  The object reader.
	 *
	 * @return SchemaMigrationLookup
	 */
	private function lookup(
		?SchemaMapperInterface $schemas=null,
		?SchemaRunMapperInterface $runs=null,
		?SchemaObjectReaderInterface $reader=null
	): SchemaMigrationLookup {
		$mappers = new SchemaMigrationMappers(
			schemaMapper: ($schemas ?? $this->createMock(SchemaMapperInterface::class)),
			changelogMapper: $this->createMock(SchemaChangelogMapperInterface::class),
			runMapper: ($runs ?? $this->createMock(SchemaRunMapperInterface::class)),
			runEntryMapper: $this->createMock(SchemaRunEntryMapperInterface::class)
		);
		$domain = new SchemaMigrationDomain(
			revalidationService: $this->createMock(SchemaRevalidatorInterface::class),
			migrationService: $this->createMock(SchemaMigrationServiceInterface::class),
			objectReader: ($reader ?? $this->createMock(SchemaObjectReaderInterface::class))
		);

		return new SchemaMigrationLookup(mappers: $mappers, domain: $domain);
	}//end lookup()
}//end class
