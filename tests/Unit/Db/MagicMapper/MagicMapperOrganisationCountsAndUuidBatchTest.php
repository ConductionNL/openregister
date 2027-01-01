<?php

/**
 * MagicMapper's organisation counts and bulk uuid probe, on real SQL.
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

use Doctrine\DBAL\Connection;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\TableSearch;
use OCA\OpenRegister\Db\MagicMapper\UuidBatchLookup;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

/**
 * CountObjectsByOrganisation, countOrganisationless and findByUuidsIn.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
class MagicMapperOrganisationCountsAndUuidBatchTest extends TestCase {

	/**
	 * The SQLite database the bridged query builders run on.
	 *
	 * @var Connection
	 */
	private Connection $doctrine;

	/**
	 * Query builders handed out.
	 *
	 * @var int
	 */
	private int $queryBuilders = 0;

	/**
	 * The catalogue rows the table listing answers, and the SQL and parameters it was asked with.
	 *
	 * @var array
	 */
	private array $catalogue = [];

	/**
	 * The listing statements prepared: [sql, params].
	 *
	 * @var array
	 */
	private array $listings = [];

	/**
	 * A mapper over an in-memory database holding the given magic tables.
	 *
	 * @param string[]             $tables  Bare magic table names to create.
	 * @param string[]             $methods Public methods to double.
	 * @param LoggerInterface|null $logger  Logger to inject.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(array $tables, array $methods=[], ?LoggerInterface $logger=null): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods($methods)
			->getMock();

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->with('dbtableprefix', 'oc_')->willReturn('oc_');

		$this->inject($mapper, 'db', $this->database(tables: $tables));
		$this->inject($mapper, 'config', $config);
		$this->inject($mapper, 'logger', ($logger ?? new NullLogger()));

		return $mapper;
	}//end mapper()

	/**
	 * An IDBConnection running query builders on SQLite and listing the catalogue rows of this test.
	 *
	 * @param string[] $tables Bare magic table names to create.
	 *
	 * @return IDBConnection
	 */
	private function database(array $tables): IDBConnection {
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

		$this->doctrine = $database->connection();
		foreach ($tables as $table) {
			$this->doctrine->executeStatement('CREATE TABLE '.$table.' (_uuid TEXT, _organisation TEXT, _deleted TEXT)');
		}

		$bridged = $database->idbConnection();
		$db      = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(
			function () use ($bridged) {
				$this->queryBuilders++;
				return $bridged->getQueryBuilder();
			}
		);
		$db->method('getDatabasePlatform')->willReturn(new SqlitePlatform());
		$db->method('prepare')->willReturnCallback(
			function (string $sql): IPreparedStatement {
				$statement = $this->createMock(IPreparedStatement::class);
				$statement->method('execute')->willReturnCallback(
					function ($params) use ($sql): IResult {
						$this->listings[] = [$sql, $params];
						$result = $this->createMock(IResult::class);
						$result->method('fetchAll')->willReturn($this->catalogue);
						return $result;
					}
				);
				return $statement;
			}
		);

		return $db;
	}//end database()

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
	 * Insert rows into a magic table.
	 *
	 * @param string $table The bare table name.
	 * @param array  $rows  [uuid, organisation, deleted] triples.
	 *
	 * @return void
	 */
	private function rows(string $table, array $rows): void {
		foreach ($rows as [$uuid, $organisation, $deleted]) {
			$this->doctrine->insert($table, ['_uuid' => $uuid, '_organisation' => $organisation, '_deleted' => $deleted]);
		}
	}//end rows()

	/**
	 * Three magic tables holding rows of organisations org-a and org-b.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function organisationTables(?LoggerInterface $logger=null): MagicMapper {
		$mapper = $this->mapper(['openregister_table_1_7', 'openregister_table_1_8', 'openregister_table_2_7'], [], $logger);
		$this->rows(
			'openregister_table_1_7',
			[['a-1', 'org-a', null], ['a-2', 'org-a', '{"deleted":"2026-01-01"}'], ['b-1', 'org-b', null], ['n-1', null, null]]
		);
		$this->rows('openregister_table_1_8', [['a-3', 'org-a', null]]);
		$this->rows('openregister_table_2_7', [['a-4', 'org-a', null], ['a-5', 'org-a', null]]);

		$this->catalogue = [
			['table_name' => 'oc_openregister_table_1_7'],
			['TABLE_NAME' => 'oc_openregister_table_1_8'],
			['table_name' => 'oc_openregister_table_2_7'],
			// Not a register+schema table, and a row without a name: both left out.
			['table_name' => 'oc_openregister_table_audit'],
			['other' => 'oc_openregister_table_5_5'],
		];

		return $mapper;
	}//end organisationTables()

	public function testAnOrganisationsLiveObjectsAreCountedInEveryMagicTable(): void {
		$mapper = $this->organisationTables();

		$this->assertSame(4, $mapper->countObjectsByOrganisation('org-a'));
		$this->assertSame(1, $mapper->countObjectsByOrganisation('org-b'));
		$this->assertSame(0, $mapper->countObjectsByOrganisation('org-c'));

		// The catalogue is asked for the prefixed magic tables of the current database:
		// on SQLite, which has no information_schema, from sqlite_master.
		[$sql, $params] = $this->listings[0];
		$this->assertStringContainsString("FROM sqlite_master WHERE type = 'table' AND name LIKE ?", $sql);
		$this->assertStringNotContainsString('information_schema', $sql);
		$this->assertSame(['oc_openregister_table_%'], $params);
	}//end testAnOrganisationsLiveObjectsAreCountedInEveryMagicTable()

	public function testTheCountCanBeNarrowedToSchemas(): void {
		$mapper = $this->organisationTables();

		$this->assertSame(3, $mapper->countObjectsByOrganisation('org-a', [7]));
		$this->assertSame(1, $mapper->countObjectsByOrganisation('org-a', [8]));
		$this->assertSame(0, $mapper->countObjectsByOrganisation('org-a', ['7']));
		$this->assertSame(3, $this->queryBuilders);
	}//end testTheCountCanBeNarrowedToSchemas()

	public function testATableThatCannotBeReadFailsTheCountNamingIt(): void {
		$warnings = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, $context['table'], $context['organisation']];
			}
		);

		$mapper            = $this->organisationTables($logger);
		$this->catalogue[] = ['table_name' => 'oc_openregister_table_9_9'];

		try {
			$mapper->countObjectsByOrganisation('org-a');
			$this->fail('A table that cannot be read must not count as empty.');
		} catch (RuntimeException $e) {
			$this->assertSame(
				'The objects of organisation org-a could not be counted in: oc_openregister_table_9_9',
				$e->getMessage()
			);
		}

		$this->assertSame(
			[['[MagicMapper] countObjectsByOrganisation: could not read a table', 'oc_openregister_table_9_9', 'org-a']],
			$warnings
		);
		// Every readable table was still read.
		$this->assertSame(4, $this->queryBuilders);
	}//end testATableThatCannotBeReadFailsTheCountNamingIt()

	public function testOrganisationlessRowsAreCountedInTheSchemasTablesThatExist(): void {
		$seven = new Schema();
		$seven->setId(7);
		$seven->setSlug('seven');

		$registers = [];
		foreach ([1, 2, 3] as $id) {
			$registers[$id] = new Register();
			$registers[$id]->setId($id);
		}

		// Register 3 has magic mapping for schema 7 but no table yet.
		$registers[3]->setConfiguration(['schemas' => [7 => ['magicMapping' => true]]]);

		$mapper = $this->mapper([], ['getAllRegisterSchemaPairs', 'existsTableForRegisterSchema', 'ensureTableForRegisterSchema', 'getTableNameForRegisterSchema']);
		$mapper->method('getAllRegisterSchemaPairs')->willReturn(
			[
				['registerId' => 1, 'schemaId' => 7],
				['registerId' => 1, 'schemaId' => 8],
				['registerId' => 2, 'schemaId' => '7'],
				['registerId' => '3', 'schemaId' => 7],
				['registerId' => 404, 'schemaId' => 7],
			]
		);
		$mapper->method('existsTableForRegisterSchema')->willReturnCallback(
			static fn (Register $register): bool => $register->getId() === 1
		);
		$mapper->expects($this->once())->method('ensureTableForRegisterSchema')->with($registers[3], $seven)->willReturn(true);
		$mapper->method('getTableNameForRegisterSchema')->willReturnCallback(
			static fn (Register $register, Schema $schema): string => 'openregister_table_'.$register->getId().'_'.$schema->getId()
		);

		$registerMapper = $this->createMock(RegisterMapperInterface::class);
		$registerMapper->method('find')->willReturnCallback(
			static function (string|int $id) use ($registers): Register {
				if (isset($registers[(int)$id]) === false) {
					throw new DoesNotExistException('register '.$id.' not found');
				}

				return $registers[(int)$id];
			}
		);
		$schemaMapper = $this->createMock(SchemaMapperInterface::class);
		$schemaMapper->method('find')->willReturn($seven);

		$counted  = [];
		$searches = $this->createMock(MagicSearchHandler::class);
		$searches->method('countOrganisationless')->willReturnCallback(
			static function (array $query, TableSearch $tableSearch) use (&$counted, $seven): int {
				$counted[] = [$query, $tableSearch->tableName, $tableSearch->table->register->getId(), ($tableSearch->table->schema === $seven)];
				return ($tableSearch->table->register->getId() * 10);
			}
		);

		$this->inject($mapper, 'registerMapper', $registerMapper);
		$this->inject($mapper, 'schemaMapper', $schemaMapper);
		$this->inject($mapper, 'searchHandler', $searches);

		$filters = ['code' => 'X-1'];
		$this->assertSame(40, $mapper->countOrganisationless($filters, $seven));
		$this->assertSame(
			[
				[$filters, 'openregister_table_1_7', 1, true],
				[$filters, 'openregister_table_3_7', 3, true],
			],
			$counted
		);
	}//end testOrganisationlessRowsAreCountedInTheSchemasTablesThatExist()

	/**
	 * A mapper whose register 1 / schema 7 table holds four rows, one deleted, one not convertible.
	 *
	 * @param LoggerInterface|null $logger    Logger to inject.
	 * @param string               $tableName The table the mapper names for the pair.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function uuidTable(?LoggerInterface $logger=null, string $tableName='openregister_table_1_7'): MagicMapper {
		$mapper = $this->mapper(
			['openregister_table_1_7'],
			['tableExistsForRegisterSchema', 'getTableNameForRegisterSchema', 'convertRowToObjectEntity'],
			$logger
		);
		$this->rows(
			'openregister_table_1_7',
			[['u-1', 'org-a', null], ['u-2', 'org-a', '{"deleted":"2026-01-01"}'], ['broken', 'org-a', null], ['u-3', 'org-a', null]]
		);

		$mapper->method('tableExistsForRegisterSchema')->willReturn(true);
		$mapper->method('getTableNameForRegisterSchema')->willReturn($tableName);
		$mapper->method('convertRowToObjectEntity')->willReturnCallback(
			static function (array $row): ?ObjectEntity {
				if ($row['_uuid'] === 'broken') {
					return null;
				}

				$entity = new ObjectEntity();
				$entity->setUuid($row['_uuid']);
				return $entity;
			}
		);

		return $mapper;
	}//end uuidTable()

	/**
	 * The register 1 / schema 7 pair.
	 *
	 * @return RegisterSchema
	 */
	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(7);

		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	public function testTheProbeFindsTheLiveObjectsAskedForKeyedByUuid(): void {
		$mapper = $this->uuidTable();

		$found = $mapper->findByUuidsIn($this->table(), new UuidBatchLookup(uuids: ['u-1', 'u-2', 'broken', 'u-1', 'missing']));

		$this->assertSame(['u-1'], array_keys($found));
		$this->assertSame('orm', $found['u-1']->getSource());
	}//end testTheProbeFindsTheLiveObjectsAskedForKeyedByUuid()

	public function testDeletedObjectsAreFoundWhenAskedFor(): void {
		$mapper = $this->uuidTable();

		$found = $mapper->findByUuidsIn($this->table(), new UuidBatchLookup(uuids: ['u-2', 'u-1', 'u-3'], includeDeleted: true));
		ksort($found);

		$this->assertSame(['u-1', 'u-2', 'u-3'], array_keys($found));
	}//end testDeletedObjectsAreFoundWhenAskedFor()

	public function testTheProbeAsksAtMostAThousandUuidsAQuery(): void {
		$mapper = $this->uuidTable();

		$uuids = [];
		for ($i = 0; $i < 1000; $i++) {
			$uuids[] = 'absent-'.$i;
		}

		// The thousand-and-first distinct uuid is asked in a second query, and still found there.
		$uuids[] = 'absent-0';
		$uuids[] = 'u-3';

		$found = $mapper->findByUuidsIn($this->table(), new UuidBatchLookup(uuids: $uuids));

		$this->assertSame(['u-3'], array_keys($found));
		$this->assertSame(2, $this->queryBuilders);
	}//end testTheProbeAsksAtMostAThousandUuidsAQuery()

	public function testAProbeThatCannotReadTheTableIsLoggedAndThrownNotAnsweredEmpty(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[MagicMapper] Bulk uuid existence probe failed',
			$this->callback(
				static fn (array $context): bool => $context['tableName'] === 'openregister_table_9_9'
					&& $context['uuids'] === 2
					&& $context['error'] !== ''
			)
		);

		$mapper = $this->uuidTable($logger, 'openregister_table_9_9');

		$this->expectException(\Exception::class);
		$mapper->findByUuidsIn($this->table(), new UuidBatchLookup(uuids: ['u-1', 'u-3', 'u-1']));
	}//end testAProbeThatCannotReadTheTableIsLoggedAndThrownNotAnsweredEmpty()
}//end class
