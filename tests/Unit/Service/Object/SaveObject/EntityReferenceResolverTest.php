<?php

/**
 * EntityReferenceResolver: schema and register references by id, uuid, slug, path and URL.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\SaveObject\EntityReferenceResolver;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Object\SaveObject\EntityReferenceResolver
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\EntityLookup
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\SchemaCatalog
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class EntityReferenceResolverTest extends TestCase {

	/**
	 * Schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * Register mapper.
	 *
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface&MockObject $registers;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the mappers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The resolver under test.
	 *
	 * @return EntityReferenceResolver
	 */
	private function resolver(): EntityReferenceResolver {
		return new EntityReferenceResolver(
			catalog: new SchemaCatalog(registers: $this->registers, schemas: $this->schemas, tables: $this->createMock(MagicMapperInterface::class)),
			logger: $this->logger
		);
	}//end resolver()

	/**
	 * A schema with the given id and slug.
	 *
	 * @param int    $id   The id.
	 * @param string $slug The slug.
	 *
	 * @return Schema
	 */
	private function schema(int $id, string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		return $schema;
	}//end schema()

	/**
	 * An empty reference resolves to nothing without a lookup.
	 *
	 * @return void
	 */
	public function testAnEmptyReferenceIsNull(): void {
		$this->schemas->expects($this->never())->method('find');
		$this->schemas->expects($this->never())->method('findAll');
		$this->registers->expects($this->never())->method('findAll');

		$this->assertNull($this->resolver()->schema(reference: '', scope: []));
		$this->assertNull($this->resolver()->register(reference: ''));
	}//end testAnEmptyReferenceIsNull()

	/**
	 * A numeric schema id is found directly, with the caller's scope passed on.
	 *
	 * @return void
	 */
	public function testANumericSchemaIdIsFoundWithTheScope(): void {
		$this->schemas->expects($this->once())->method('find')
			->with('34', [], false, false)
			->willReturn($this->schema(id: 34, slug: 'contact'));
		$this->schemas->expects($this->never())->method('findAll');

		$this->assertSame('34', $this->resolver()->schema(reference: '34', scope: ['_rbac' => false, '_multitenancy' => false]));
	}//end testANumericSchemaIdIsFoundWithTheScope()

	/**
	 * A uuid that does not exist falls through to the slug match, which finds nothing.
	 *
	 * @return void
	 */
	public function testAMissingUuidFallsThroughToTheSlugs(): void {
		$uuid = '21aab6e0-2177-4920-beb0-391492fed04b';
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->schemas->expects($this->once())->method('findAll')->willReturn([$this->schema(id: 5, slug: 'other')]);

		$this->assertNull($this->resolver()->schema(reference: $uuid, scope: []));
	}//end testAMissingUuidFallsThroughToTheSlugs()

	/**
	 * A path or URL reference matches the last segment against the slugs, case-insensitively, without its query.
	 *
	 * @return void
	 */
	public function testAPathOrUrlMatchesTheLastSegmentBySlug(): void {
		$this->schemas->expects($this->never())->method('find');
		$this->schemas->method('findAll')->willReturn([$this->schema(id: 5, slug: 'other'), $this->schema(id: 12, slug: 'Contactgegevens')]);

		$this->assertSame('12', $this->resolver()->schema(reference: '#/components/schemas/contactgegevens', scope: []));
		$this->assertSame('12', $this->resolver()->schema(reference: 'https://example.com/api/schemas/contactgegevens?x=1', scope: []));
	}//end testAPathOrUrlMatchesTheLastSegmentBySlug()

	/**
	 * A register reference resolves by id and by slug.
	 *
	 * @return void
	 */
	public function testARegisterResolvesByIdAndBySlug(): void {
		$register = new Register();
		$register->setId(3);
		$register->setSlug('zaken');
		$this->registers->method('find')->willReturn($register);
		$this->registers->method('findAll')->willReturn([$register]);

		$this->assertSame('3', $this->resolver()->register(reference: '3'));
		$this->assertSame('3', $this->resolver()->register(reference: 'ZAKEN'));
	}//end testARegisterResolvesByIdAndBySlug()

	/**
	 * A failing slug lookup is logged and resolves to nothing.
	 *
	 * @return void
	 */
	public function testAFailingSlugLookupIsLoggedAndNull(): void {
		$this->registers->method('findAll')->willThrowException(new RuntimeException('database down'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('Error finding register by slug: database down'), $this->isType('array'));

		$this->assertNull($this->resolver()->register(reference: 'zaken'));
	}//end testAFailingSlugLookupIsLoggedAndNull()
}//end class
