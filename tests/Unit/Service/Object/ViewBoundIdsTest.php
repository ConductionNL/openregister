<?php

/**
 * ViewBoundIdsTest: a view's register and schema slugs are read as the ids MagicMapper filters by.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\ViewBoundIds;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ViewBoundIds::resolve().
 */
class ViewBoundIdsTest extends TestCase {

	/**
	 * The register lookup.
	 *
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface&MockObject $registers;

	/**
	 * The schema lookup.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * Fresh lookups for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registers = $this->createMock(originalClassName: RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(originalClassName: SchemaMapperInterface::class);
	}//end setUp()

	/**
	 * The resolver under test.
	 *
	 * @return ViewBoundIds
	 */
	private function bound(): ViewBoundIds {
		return new ViewBoundIds(registers: $this->registers, schemas: $this->schemas);
	}//end bound()

	/**
	 * A register with an id and its schema ids.
	 *
	 * @param int        $id        The register id.
	 * @param array<int> $schemaIds The register's schema ids.
	 *
	 * @return Register
	 */
	private function register(int $id, array $schemaIds): Register {
		$register = new Register();
		$register->setId($id);
		$register->setSchemas($schemaIds);

		return $register;
	}//end register()

	/**
	 * A schema with an id.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema
	 */
	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}//end schema()

	/**
	 * Ids pass through without a lookup.
	 *
	 * @return void
	 */
	public function testIdsPassThroughWithoutALookup(): void {
		$this->registers->expects($this->never())->method('find');
		$this->schemas->expects($this->never())->method('findBySlugInIds');
		$this->schemas->expects($this->never())->method('findIdsBySlugs');

		$query = ['registers' => [27, '28'], 'schemas' => [42], 'filters' => ['project' => 'p-1']];

		$this->assertSame(expected: $query, actual: $this->bound()->resolve(viewQuery: $query));
	}//end testIdsPassThroughWithoutALookup()

	/**
	 * A schema slug is looked up among the view's registers' schemas.
	 *
	 * @return void
	 */
	public function testASchemaSlugIsLookedUpAmongTheViewsRegisters(): void {
		// `task` exists in more than one app; the view's register decides which.
		$this->registers->method('find')->with('planninq', false, false)->willReturn($this->register(id: 27, schemaIds: [42, 45]));
		$this->schemas->expects($this->never())->method('findIdsBySlugs');
		$this->schemas->method('findBySlugInIds')->willReturnCallback(
			fn (string $slug, array $ids): ?Schema => match ($slug) {
				'task' => $this->schema(id: 42),
				'column' => $this->schema(id: 45),
				default => null,
			}
		);

		$query = $this->bound()->resolve(viewQuery: ['registers' => ['planninq'], 'schemas' => ['column', 'task']]);

		$this->assertSame(expected: [27], actual: $query['registers']);
		$this->assertSame(expected: [45, 42], actual: $query['schemas']);
	}//end testASchemaSlugIsLookedUpAmongTheViewsRegisters()

	/**
	 * An unknown slug is kept, so the search stays bounded and matches nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownSlugIsKeptSoTheSearchStaysBounded(): void {
		$this->registers->method('find')->willThrowException(new DoesNotExistException(msg: 'gone'));
		$this->schemas->method('findIdsBySlugs')->willReturn([]);

		$query = $this->bound()->resolve(viewQuery: ['registers' => ['gone'], 'schemas' => ['gone']]);

		$this->assertSame(expected: ['gone'], actual: $query['registers']);
		$this->assertSame(expected: ['gone'], actual: $query['schemas']);
	}//end testAnUnknownSlugIsKeptSoTheSearchStaysBounded()

	/**
	 * Without registers a schema slug resolves only when it is unique.
	 *
	 * @return void
	 */
	public function testASchemaSlugWithoutARegisterResolvesOnlyWhenItIsUnique(): void {
		$this->schemas->method('findIdsBySlugs')->willReturnCallback(
			fn (array $slugs): array => match ($slugs[0]) {
				'Lesson' => ['lesson' => ['9']],
				'task' => ['task' => ['42', '77']],
			}
		);

		$query = $this->bound()->resolve(viewQuery: ['schemas' => ['Lesson', 'task']]);

		$this->assertSame(expected: [9, 'task'], actual: $query['schemas']);
	}//end testASchemaSlugWithoutARegisterResolvesOnlyWhenItIsUnique()

	/**
	 * A schema slug outside the view's registers is kept.
	 *
	 * @return void
	 */
	public function testASchemaSlugOutsideTheViewsRegistersIsKept(): void {
		$this->registers->method('find')->willReturn($this->register(id: 27, schemaIds: [42]));
		$this->schemas->method('findBySlugInIds')->willReturn(null);

		$query = $this->bound()->resolve(viewQuery: ['registers' => ['planninq'], 'schemas' => ['case']]);

		$this->assertSame(expected: ['case'], actual: $query['schemas']);
	}//end testASchemaSlugOutsideTheViewsRegistersIsKept()
}//end class
