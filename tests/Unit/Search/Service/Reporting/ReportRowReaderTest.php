<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowFields;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The rows a report figure is computed from: which register and schema, every page of
 * matching objects as arrays, refused when the reader may not read the schema or a field.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
class ReportRowReaderTest extends TestCase {

	private function register(array $schemaIds): Register {
		$register = new Register();
		$register->setId(3);
		$register->setSchemas($schemaIds);
		return $register;
	}//end register()

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		return $schema;
	}//end schema()

	private function reader(
		?RegisterMapperInterface $registers = null,
		?SchemaMapperInterface $schemas = null,
		?ObjectService $objects = null,
		?PermissionHandler $permissions = null,
		?PropertyRbacHandlerInterface $propertyRbac = null
	): ReportRowReader {
		if ($propertyRbac === null) {
			$propertyRbac = $this->createMock(PropertyRbacHandlerInterface::class);
			$propertyRbac->method('couldReadProperty')->willReturn(true);
		}

		return new ReportRowReader(
			$registers ?? $this->createMock(RegisterMapperInterface::class),
			$schemas ?? $this->createMock(SchemaMapperInterface::class),
			$objects ?? $this->createMock(ObjectService::class),
			new \OCA\OpenRegister\Search\Service\Reporting\ReportReadGuard(
				new \OCA\OpenRegister\Service\Rbac\SchemaPermissionCheck($permissions ?? $this->createMock(PermissionHandler::class)),
				new \OCA\OpenRegister\Service\Rbac\PropertyReadRules($propertyRbac)
			)
		);
	}//end reader()

	public function testAPairWithoutASchemaTakesTheRegistersOnlySchema(): void {
		$register = $this->register([7]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->with('zaken')->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with('7')->willReturn($this->schema());

		[$foundRegister, $schema] = $this->reader($registers, $schemas)->pair('zaken', '');
		$this->assertSame($register, $foundRegister);
		$this->assertSame(7, $schema->getId());
	}//end testAPairWithoutASchemaTakesTheRegistersOnlySchema()

	public function testAPairWithoutASchemaOnARegisterOfSeveralIsRefused(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($this->register([7, 8]));
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Name the `schema`; this register has 2 schemas');
		$this->reader($registers)->pair('zaken', '');
	}//end testAPairWithoutASchemaOnARegisterOfSeveralIsRefused()

	public function testAPairWithoutASchemaOnARegisterWithoutSchemasIsRefused(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($this->register([]));
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Name the `schema`; this register has 0 schemas');
		$this->reader($registers)->pair('zaken', '');
	}//end testAPairWithoutASchemaOnARegisterWithoutSchemasIsRefused()

	public function testANamedSchemaIsFoundBySlugInTheRegister(): void {
		$schema = $this->schema();
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($this->register([7, 8]));
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('findBySlugInIds')->with('case', [7, 8])->willReturn($schema);

		$this->assertSame($schema, $this->reader($registers, $schemas)->pair('zaken', 'case')[1]);
	}//end testANamedSchemaIsFoundBySlugInTheRegister()

	/**
	 * A pair keeps the asked register even when it does not list the schema; only a relation path moves.
	 *
	 * @return void
	 */
	public function testAPairKeepsTheAskedRegisterForASchemaItDoesNotList(): void {
		$register = $this->register([8]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);
		$registers->expects($this->never())->method('getAllRegisterIdsWithSchema');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($this->schema());

		$this->assertSame($register, $this->reader($registers, $schemas)->pair('zaken', '7')[0]);
	}//end testAPairKeepsTheAskedRegisterForASchemaItDoesNotList()

	/**
	 * A schema of another register is read in the first register holding it that the caller may see.
	 *
	 * @return void
	 */
	public function testASchemaOfAnotherRegisterIsHeldByTheFirstVisibleRegisterListingIt(): void {
		$holder = new Register();
		$holder->setId(9);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('getAllRegisterIdsWithSchema')->with(7)->willReturn([5, 9]);
		$registers->method('find')->willReturnCallback(
			static function (int|string $ref) use ($holder): Register {
				if ((int)$ref === 5) {
					throw new DoesNotExistException('not visible');
				}

				return $holder;
			}
		);

		$this->assertSame($holder, $this->reader($registers)->holderElsewhere($this->register([8]), $this->schema()));
	}//end testASchemaOfAnotherRegisterIsHeldByTheFirstVisibleRegisterListingIt()

	/**
	 * A schema the register lists itself has no other holder, and no other register is looked up.
	 *
	 * @return void
	 */
	public function testASchemaTheRegisterListsHasNoHolderElsewhere(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->never())->method('getAllRegisterIdsWithSchema');

		$this->assertNull($this->reader($registers)->holderElsewhere($this->register([7]), $this->schema()));
	}//end testASchemaTheRegisterListsHasNoHolderElsewhere()

	/**
	 * A schema no visible register lists has no holder, so the source register is kept.
	 *
	 * @return void
	 */
	public function testASchemaNoVisibleRegisterListsHasNoHolderElsewhere(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturnOnConsecutiveCalls([], [5]);
		$registers->method('find')->willThrowException(new DoesNotExistException('not visible'));
		$reader = $this->reader($registers);

		$this->assertNull($reader->holderElsewhere($this->register([8]), $this->schema()));
		$this->assertNull($reader->holderElsewhere($this->register([8]), $this->schema()));
	}//end testASchemaNoVisibleRegisterListsHasNoHolderElsewhere()

	public function testRowsReadEveryPageAsArraysInUuidOrder(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('u-entity');
		$full = array_merge([$entity], array_fill(0, ReportRowReader::PAGE - 1, ['n' => 1]));
		$pages = [
			['total' => ReportRowReader::PAGE + 2, 'results' => $full],
			['total' => ReportRowReader::PAGE + 2, 'results' => [['n' => 2], 'not a row']],
		];
		$queries = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->exactly(2))->method('setRegister');
		$objects->expects($this->exactly(2))->method('setSchema');
		$objects->method('buildSearchQuery')->willReturnCallback(static function (array $requestParams, $register, $schema) use (&$queries): array {
			$queries[] = [$requestParams, $register, $schema];
			return $requestParams;
		});
		$objects->method('searchObjectsPaginated')->willReturnCallback(static function (array $query, bool $rbac, bool $tenancy) use (&$pages): array {
			if ($rbac !== true || $tenancy !== true) {
				throw new RuntimeException('a report reads as its reader');
			}

			return array_shift($pages);
		});

		$rows = iterator_to_array($this->reader(null, null, $objects)->rows($this->register([7]), $this->schema(), ['status' => ['eq' => 'open'], '_owner' => 'ann'], ['status']), false);

		$this->assertCount(ReportRowReader::PAGE + 1, $rows);
		$this->assertSame($entity->jsonSerialize(), $rows[0], 'an entity row is read as its serialised form');
		$this->assertSame(['n' => 2], end($rows));
		$this->assertSame(
			['status' => 'open', '@self' => ['owner' => 'ann'], '_limit' => ReportRowReader::PAGE, '_offset' => 0, '_order' => ['@self.uuid' => 'ASC']],
			$queries[0][0]
		);
		$this->assertSame(ReportRowReader::PAGE, $queries[1][0]['_offset']);
		$this->assertSame([3, 7], [$queries[0][1], $queries[0][2]]);
	}//end testRowsReadEveryPageAsArraysInUuidOrder()

	public function testAShortPageIsTheLastPage(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('buildSearchQuery')->willReturn([]);
		$objects->expects($this->once())->method('searchObjectsPaginated')->willReturn(['total' => 9999, 'results' => [['n' => 1]]]);

		$this->assertCount(1, iterator_to_array($this->reader(null, null, $objects)->rows($this->register([7]), $this->schema(), [], []), false));
	}//end testAShortPageIsTheLastPage()

	public function testEntitiesYieldTheMatchingObjectsThemselvesAndSkipTheRest(): void {
		$first = new ObjectEntity();
		$first->setUuid('a');
		$second = new ObjectEntity();
		$second->setUuid('b');
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('buildSearchQuery')->willReturn([]);
		$objects->expects($this->once())->method('searchObjectsPaginated')->willReturn(['total' => 3, 'results' => [$first, ['not' => 'an object'], $second]]);

		$read = iterator_to_array(iterator: $this->reader(objects: $objects)->entities(pair: [$this->register(schemaIds: [7]), $this->schema()], filter: []), preserve_keys: false);

		$this->assertSame(expected: [$first, $second], actual: $read);
	}//end testEntitiesYieldTheMatchingObjectsThemselvesAndSkipTheRest()

	public function testEntitiesKeepTheCap(): void {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('buildSearchQuery')->willReturn([]);
		$objects->method('searchObjectsPaginated')->willReturn(['total' => ReportRowReader::ROW_CAP + 1, 'results' => []]);

		$this->expectException(exception: InvalidArgumentException::class);
		iterator_to_array(iterator: $this->reader(objects: $objects)->entities(pair: [$this->register(schemaIds: [7]), $this->schema()], filter: []), preserve_keys: false);
	}//end testEntitiesKeepTheCap()

	public function testMoreMatchesThanTheCapAreRefused(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('buildSearchQuery')->willReturn([]);
		$objects->method('searchObjectsPaginated')->willReturn(['total' => ReportRowReader::ROW_CAP + 1, 'results' => []]);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('This figure reads at most 50000 objects and 50001 match');
		iterator_to_array($this->reader(null, null, $objects)->rows($this->register([7]), $this->schema(), [], []));
	}//end testMoreMatchesThanTheCapAreRefused()

	public function testExactlyTheCapIsRead(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('buildSearchQuery')->willReturn([]);
		$objects->method('searchObjectsPaginated')->willReturn(['total' => ReportRowReader::ROW_CAP, 'results' => [['n' => 1]]]);
		$this->assertCount(1, iterator_to_array($this->reader(null, null, $objects)->rows($this->register([7]), $this->schema(), [], []), false));
	}//end testExactlyTheCapIsRead()

	public function testASchemaTheReaderMayNotReadIsRefusedBeforeAnySearch(): void {
		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('checkPermission')->willThrowException(new RuntimeException('no read on case'));
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('no read on case');
		iterator_to_array($this->reader(null, null, $objects, $permissions)->rows($this->register([7]), $this->schema(), [], []));
	}//end testASchemaTheReaderMayNotReadIsRefusedBeforeAnySearch()

	public function testAFieldTheReaderMayNotReadIsRefusedButMetadataNeedsNoPropertyRight(): void {
		$propertyRbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$propertyRbac->method('couldReadProperty')->willReturnCallback(static fn (Schema $schema, string $field): bool => $field === 'status');
		$objects = $this->createMock(ObjectService::class);
		$objects->method('buildSearchQuery')->willReturn([]);
		$objects->method('searchObjectsPaginated')->willReturn(['total' => 0, 'results' => []]);
		$reader = $this->reader(null, null, $objects, null, $propertyRbac);

		$this->assertSame([], iterator_to_array($reader->rows($this->register([7]), $this->schema(), [], ['status', '_created', '@self.owner'])));
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('This figure reads salary, which you may not read, so it cannot be computed for you.');
		iterator_to_array($reader->rows($this->register([7]), $this->schema(), [], ['status', 'salary']));
	}//end testAFieldTheReaderMayNotReadIsRefusedButMetadataNeedsNoPropertyRight()

	public function testValueOfReadsAPropertyOrAMetadataColumn(): void {
		$row = ['status' => 'open', '_created' => 'own field', '@self' => ['created' => '2026-01-01', 'owner' => 'ann']];
		$this->assertSame('open', ReportRowFields::valueOf($row, 'status'));
		$this->assertSame('2026-01-01', ReportRowFields::valueOf($row, '_created'));
		$this->assertSame('ann', ReportRowFields::valueOf($row, '@self.owner'));
		$this->assertNull(ReportRowFields::valueOf($row, 'missing'));
		$this->assertNull(ReportRowFields::valueOf($row, '_updated'));
		$this->assertNull(ReportRowFields::valueOf(['status' => 'x'], '@self.owner'));
	}//end testValueOfReadsAPropertyOrAMetadataColumn()
}//end class
