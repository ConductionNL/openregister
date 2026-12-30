<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\BulkTableIds;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The id checks of the whole-table deletions: 400 for an id that is not numeric,
 * 404 for one that names nothing, null for one that is fine.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\BulkTableIds::class)]
final class BulkTableIdsTest extends TestCase {

	public function testAnExistingSchemaPassesAndIsLookedUpAsAnInteger(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with(7);
		$ids = new BulkTableIds(schemas: $schemas, registers: $this->createMock(RegisterMapperInterface::class));

		$this->assertNull($ids->schemaRefusal(schema: '7'));
	}

	public function testASchemaIdIsRefusedWith400Or404(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->willThrowException(new DoesNotExistException('gone'));
		$ids = new BulkTableIds(schemas: $schemas, registers: $this->createMock(RegisterMapperInterface::class));

		$this->assertSame(400, $ids->schemaRefusal(schema: 'people')->getStatus());
		$missing = $ids->schemaRefusal(schema: '99');
		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(['error' => 'Schema not found'], $missing->getData());
	}

	public function testAResolvedSchemaIdIsOnlyLookedUp(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schema  = $this->createStub(Schema::class);
		$schemas->method('find')->willReturnCallback(static function (int|string $id) use ($schema): Schema {
			if ($id !== 7) {
				throw new DoesNotExistException('gone');
			}

			return $schema;
		});
		$ids = new BulkTableIds(schemas: $schemas, registers: $this->createMock(RegisterMapperInterface::class));

		$this->assertNull($ids->schemaNotFound(schemaId: 7));
		$this->assertSame(404, $ids->schemaNotFound(schemaId: 8)->getStatus());
	}

	public function testARegisterIdIsRefusedWith400Or404AndAnExistingOnePasses(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$register  = $this->createStub(Register::class);
		$registers->method('find')->willReturnCallback(static function (int|string $id) use ($register): Register {
			if ($id !== 5) {
				throw new DoesNotExistException('gone');
			}

			return $register;
		});
		$ids = new BulkTableIds(schemas: $this->createMock(SchemaMapperInterface::class), registers: $registers);

		$this->assertNull($ids->registerRefusal(register: '5'));
		$this->assertSame(400, $ids->registerRefusal(register: 'main')->getStatus());
		$missing = $ids->registerRefusal(register: '6');
		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(['error' => 'Register not found'], $missing->getData());
	}
}
