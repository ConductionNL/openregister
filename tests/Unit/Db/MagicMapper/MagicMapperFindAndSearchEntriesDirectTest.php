<?php

/**
 * MagicMapper's findObject entry point, its raw row lookup, and searchBy's single-table failures.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\DriverManager;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * FindObject, findObjectInRegisterSchemaTable and searchBy.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
class MagicMapperFindAndSearchEntriesDirectTest extends TestCase {

	/**
	 * A mapper with the given public methods doubled.
	 *
	 * @param string[]             $methods Methods to double.
	 * @param LoggerInterface|null $logger  Logger to inject.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(array $methods=[], ?LoggerInterface $logger=null): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods($methods)
			->getMock();
		$this->inject($mapper, 'logger', ($logger ?? new NullLogger()));

		return $mapper;
	}//end mapper()

	/**
	 * Set a private property of the mapper.
	 *
	 * @param MagicMapper $mapper The mapper.
	 * @param string      $name   Property name.
	 * @param mixed       $value  Value.
	 *
	 * @return void
	 */
	private function inject(MagicMapper $mapper, string $name, mixed $value): void {
		MagicMapperFields::set($name, $mapper, $value);
	}//end inject()

	/**
	 * The register 1 / schema 7 pair.
	 *
	 * @return RegisterSchema
	 */
	private static function table(): RegisterSchema {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(7);

		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	public function testAnObjectFoundInAGivenTableIsMarkedAsComingFromTheDatabase(): void {
		$table  = self::table();
		$object = new ObjectEntity();
		$object->setSource('cache');

		$mapper = $this->mapper(['findInTable', 'findAcross']);
		$mapper->expects($this->never())->method('findAcross');
		$mapper->expects($this->once())->method('findInTable')
			->with(new RegisterSchema(register: $table->register, schema: $table->schema), new MagicIdentifierFind(identifier: 'u-1', includeDeleted: true), false, true)
			->willReturn($object);

		$found = $mapper->findObject(new MagicIdentifierFind(identifier: 'u-1', includeDeleted: true), $table, _rbac: false);

		$this->assertSame($object, $found);
		$this->assertSame('orm', $found->getSource());
	}//end testAnObjectFoundInAGivenTableIsMarkedAsComingFromTheDatabase()

	public function testWithoutATableTheObjectIsLookedForAcrossTables(): void {
		$find   = new MagicIdentifierFind(identifier: 42, registerIdScope: 3);
		$object = new ObjectEntity();

		$mapper = $this->mapper(['findInTable', 'findAcross']);
		$mapper->expects($this->never())->method('findInTable');
		$mapper->expects($this->once())->method('findAcross')
			->with($find, true, false)
			->willReturn(['object' => $object, 'register' => new Register(), 'schema' => new Schema()]);

		$found = $mapper->findObject($find, _multitenancy: false);

		$this->assertSame($object, $found);
		$this->assertSame('orm', $found->getSource());
	}//end testWithoutATableTheObjectIsLookedForAcrossTables()

	/**
	 * Call the protected raw row lookup on a mapper over a SQLite table holding two rows.
	 *
	 * @param string               $uuid      The uuid to look up.
	 * @param string               $tableName The table to look in.
	 * @param LoggerInterface|null $logger    Logger to inject.
	 *
	 * @return array|null The row.
	 */
	private function rowFor(string $uuid, string $tableName, ?LoggerInterface $logger=null): ?array {
		$database = (new ReflectionClass(MigratedSqliteDatabase::class))->newInstanceWithoutConstructor();
		$test     = $this;
		\Closure::bind(
			function () use ($test): void {
				$this->test       = $test;
				$this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
			},
			$database,
			MigratedSqliteDatabase::class
		)();
		$doctrine = $database->connection();
		$doctrine->executeStatement('CREATE TABLE openregister_table_1_7 (_uuid TEXT, title TEXT, _deleted TEXT)');
		$doctrine->insert('openregister_table_1_7', ['_uuid' => 'u-1', 'title' => 'First', '_deleted' => null]);
		$doctrine->insert('openregister_table_1_7', ['_uuid' => 'u-2', 'title' => 'Gone', '_deleted' => '{"deleted":true}']);

		$bridged = $database->idbConnection();
		$db      = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(static fn () => $bridged->getQueryBuilder());

		$mapper = $this->mapper([], $logger);
		$this->inject($mapper, 'db', $db);

		return (new ReflectionMethod(MagicMapper::class, 'findObjectInRegisterSchemaTable'))->invoke($mapper, $uuid, $tableName);
	}//end rowFor()

	public function testTheRawLookupAnswersTheRowOfTheUuidDeletedOrNot(): void {
		$this->assertSame(['_uuid' => 'u-1', 'title' => 'First', '_deleted' => null], $this->rowFor('u-1', 'openregister_table_1_7'));
		$this->assertSame('Gone', $this->rowFor('u-2', 'openregister_table_1_7')['title']);
		$this->assertNull($this->rowFor('u-3', 'openregister_table_1_7'));
	}//end testTheRawLookupAnswersTheRowOfTheUuidDeletedOrNot()

	public function testARawLookupInATableThatCannotBeReadFindsNothingAndWarns(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[MagicMapper] Failed to find object in register+schema table',
			$this->callback(
				static fn (array $context): bool => $context['uuid'] === 'u-1'
					&& $context['tableName'] === 'openregister_table_9_9'
					&& $context['error'] !== ''
			)
		);

		$this->assertNull($this->rowFor('u-1', 'openregister_table_9_9', $logger));
	}//end testARawLookupInATableThatCannotBeReadFindsNothingAndWarns()

	/**
	 * A mapper whose register double finds register 1 and whose schema double finds schema 7 only.
	 *
	 * @param string[]             $methods Methods to double.
	 * @param LoggerInterface|null $logger  Logger to inject.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function searchingMapper(array $methods, ?LoggerInterface $logger=null): MagicMapper {
		$mapper = $this->mapper($methods, $logger);
		$table  = self::table();

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(
			static function (string|int $id) use ($table): Register {
				if ((int)$id !== 1) {
					throw new DoesNotExistException('register '.$id.' not found');
				}

				return $table->register;
			}
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id) use ($table): Schema {
				if ((int)$id !== 7) {
					throw new DoesNotExistException('schema '.$id.' not found');
				}

				return $table->schema;
			}
		);
		$this->inject($mapper, 'registerMapper', $registers);
		$this->inject($mapper, 'schemaMapper', $schemas);

		return $mapper;
	}//end searchingMapper()

	public function testASearchWhoseRegisterCannotBeFoundFindsNothingAndSaysWhy(): void {
		$warnings = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, ($context['error'] ?? null)];
			}
		);

		$mapper = $this->searchingMapper(['searchObjectsInRegisterSchemaTable'], $logger);
		$mapper->expects($this->never())->method('searchObjectsInRegisterSchemaTable');

		$this->assertSame([], $mapper->searchBy(new MagicSearchRequest(query: ['_register' => 404, '_schema' => 7])));
		$this->assertSame(['[MagicMapper] Failed to resolve register/schema for search', 'register 404 not found'], $warnings[0]);
	}//end testASearchWhoseRegisterCannotBeFoundFindsNothingAndSaysWhy()

	public function testASearchWithoutRegisterAndSchemaFindsNothingAndWarns(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[MagicMapper] searchObjects() called without register/schema context');

		$mapper = $this->searchingMapper(['searchObjectsInRegisterSchemaTable'], $logger);
		$mapper->expects($this->never())->method('searchObjectsInRegisterSchemaTable');

		$this->assertSame([], $mapper->searchBy(new MagicSearchRequest(query: ['_register' => 1, 'title' => 'x'])));
	}//end testASearchWithoutRegisterAndSchemaFindsNothingAndWarns()

	public function testARefusedFilterReachesTheCallerInsteadOfAnEmptyResult(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$mapper = $this->searchingMapper(['searchObjectsInRegisterSchemaTable'], $logger);
		$mapper->expects($this->once())->method('searchObjectsInRegisterSchemaTable')
			->with(
				$this->isInstanceOf(RegisterSchema::class),
				$this->callback(static fn (array $query): bool => $query['_rbac'] === false && $query['_multitenancy'] === true)
			)
			->willThrowException(new EncryptedFieldFilterException(property: 'bsn'));

		$this->expectException(EncryptedFieldFilterException::class);
		$mapper->searchBy(new MagicSearchRequest(query: ['@self' => ['register' => '1', 'schema' => 7], 'bsn' => '123']), _rbac: false);
	}//end testARefusedFilterReachesTheCallerInsteadOfAnEmptyResult()
}//end class
