<?php

declare(strict_types=1);

/**
 * A view's register and schema slugs are read as the ids MagicMapper filters by.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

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
	private RegisterMapperInterface&MockObject $registers;

	private SchemaMapperInterface&MockObject $schemas;

	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
	}//end setUp()

	private function bound(): ViewBoundIds {
		return new ViewBoundIds(registers: $this->registers, schemas: $this->schemas);
	}//end bound()

	private function register(int $id, array $schemaIds): Register {
		$register = new Register();
		$register->setId($id);
		$register->setSchemas($schemaIds);

		return $register;
	}//end register()

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}//end schema()

	public function testIdsPassThroughWithoutALookup(): void {
		$this->registers->expects($this->never())->method('find');
		$this->schemas->expects($this->never())->method('findBySlugInIds');
		$this->schemas->expects($this->never())->method('findIdsBySlugs');

		$query = ['registers' => [27, '28'], 'schemas' => [42], 'filters' => ['project' => 'p-1']];

		$this->assertSame($query, $this->bound()->resolve(viewQuery: $query));
	}//end testIdsPassThroughWithoutALookup()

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

		$this->assertSame([27], $query['registers']);
		$this->assertSame([45, 42], $query['schemas']);
	}//end testASchemaSlugIsLookedUpAmongTheViewsRegisters()

	public function testAnUnknownSlugIsKeptSoTheSearchStaysBounded(): void {
		$this->registers->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->schemas->method('findIdsBySlugs')->willReturn([]);

		$query = $this->bound()->resolve(viewQuery: ['registers' => ['gone'], 'schemas' => ['gone']]);

		$this->assertSame(['gone'], $query['registers']);
		$this->assertSame(['gone'], $query['schemas']);
	}//end testAnUnknownSlugIsKeptSoTheSearchStaysBounded()

	public function testASchemaSlugWithoutARegisterResolvesOnlyWhenItIsUnique(): void {
		$this->schemas->method('findIdsBySlugs')->willReturnCallback(
			fn (array $slugs): array => match ($slugs[0]) {
				'Lesson' => ['lesson' => ['9']],
				'task' => ['task' => ['42', '77']],
			}
		);

		$query = $this->bound()->resolve(viewQuery: ['schemas' => ['Lesson', 'task']]);

		$this->assertSame([9, 'task'], $query['schemas']);
	}//end testASchemaSlugWithoutARegisterResolvesOnlyWhenItIsUnique()

	public function testASchemaSlugOutsideTheViewsRegistersIsKept(): void {
		$this->registers->method('find')->willReturn($this->register(id: 27, schemaIds: [42]));
		$this->schemas->method('findBySlugInIds')->willReturn(null);

		$query = $this->bound()->resolve(viewQuery: ['registers' => ['planninq'], 'schemas' => ['case']]);

		$this->assertSame(['case'], $query['schemas']);
	}//end testASchemaSlugOutsideTheViewsRegistersIsKept()
}//end class
