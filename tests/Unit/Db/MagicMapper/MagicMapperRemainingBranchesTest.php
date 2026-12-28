<?php

/**
 * MagicMapper branches no other test reaches: the SQLite catalogue reads, the
 * failures the mapper swallows or logs and rethrows, the union-row score and
 * the thin delegations to the table handler and the metadata-column healer.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicTableCache;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\MultiSchemaSearch;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowWrite::class)]
#[UsesClass(\OCA\OpenRegister\Db\CatalogueScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MultiSchemaSearch::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCreator::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableDdl::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIdentityIndex::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class MagicMapperRemainingBranchesTest extends TestCase {

	/**
	 * Log lines, as [level, message, context].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $logs = [];

	/**
	 * Clear the column caches this test fills.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new ReflectionProperty(MagicMapper::class, 'columnExistsCache'))->setValue(null, []);
		(new ReflectionProperty(MagicMapper::class, 'columnTypeCache'))->setValue(null, []);
		parent::tearDown();
	}//end tearDown()

	/**
	 * A MagicMapper without its constructor, the given methods stubbed.
	 *
	 * @param IDBConnection                $db      The connection.
	 * @param array<int, string>           $methods Methods to stub.
	 * @param array<string, mixed>         $inject  Extra properties to set.
	 *
	 * @return MagicMapper&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function mapper(IDBConnection $db, array $methods = [], array $inject = []): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods($methods)
			->getMock();

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default = '') => ($key === 'dbtableprefix' ? 'oc_' : $default)
		);
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					$this->logs[] = [$level, $message, $context];
				}
			);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no service'));

		$values = $inject + [
			'db' => $db,
			'config' => $config,
			'logger' => $logger,
			'container' => $container,
			'userSession' => $this->createMock(IUserSession::class),
			'groupManager' => $this->createMock(IGroupManager::class),
			'userManager' => $this->createMock(IUserManager::class),
			'appConfig' => $this->createMock(IAppConfig::class),
		];
		foreach ($values as $name => $value) {
			(new ReflectionProperty(MagicMapper::class, $name))->setValue($mapper, $value);
		}

		return $mapper;
	}//end mapper()

	/**
	 * A connection on the given platform whose prepared statements answer the given rows.
	 *
	 * @param object                            $platform The platform.
	 * @param array<int, array<string, mixed>> $rows     The rows every statement answers.
	 * @param array<int, string>                $sqls     The prepared SQL, by reference.
	 *
	 * @return IDBConnection
	 */
	private function db(object $platform, array $rows = [], array &$sqls = []): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($rows, &$sqls): IPreparedStatement {
				$sqls[] = $sql;
				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn($rows);
				$statement = $this->createMock(IPreparedStatement::class);
				$statement->method('execute')->willReturn($result);

				return $statement;
			}
		);

		return $db;
	}//end db()

	/**
	 * A connection whose prepare() throws.
	 *
	 * @param object $platform The platform.
	 *
	 * @return IDBConnection
	 */
	private function failingDb(object $platform): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('prepare')->willThrowException(new Exception('catalogue unreadable'));

		return $db;
	}//end failingDb()

	/**
	 * Call a private method.
	 *
	 * @param MagicMapper  $mapper The mapper.
	 * @param string       $method The method.
	 * @param array<mixed> $args   Named arguments.
	 *
	 * @return mixed
	 */
	private function call(MagicMapper $mapper, string $method, array $args = []): mixed {
		return (new ReflectionMethod(MagicMapper::class, $method))->invokeArgs($mapper, $args);
	}//end call()

	/**
	 * A register and a schema with ids.
	 *
	 * @param int $registerId The register id.
	 * @param int $schemaId   The schema id.
	 *
	 * @return array{0: Register, 1: Schema}
	 */
	private static function pair(int $registerId, int $schemaId): array {
		$register = new Register();
		$register->setId($registerId);
		$schema = new Schema();
		$schema->setId($schemaId);
		$schema->setSlug('schema-'.$schemaId);

		return [$register, $schema];
	}//end pair()

	/**
	 * On SQLite the magic tables are listed from sqlite_master, bare, sorted and once each.
	 *
	 * @return void
	 */
	public function testListMagicTableNamesReadsTheSqliteCatalogue(): void {
		$sqls = [];
		$rows = [
			['table_name' => 'oc_openregister_table_2_9'],
			['table_name' => 'oc_openregister_table_1_3'],
			['table_name' => 'oc_openregister_table_x'],
			['TABLE_NAME' => 'oc_openregister_table_1_3'],
		];
		$mapper = $this->mapper($this->db(new SqlitePlatform(), $rows, $sqls));

		$this->assertSame(['openregister_table_1_3', 'openregister_table_2_9'], $mapper->listMagicTableNames());
		$this->assertStringContainsString('sqlite_master', $sqls[0]);
	}//end testListMagicTableNamesReadsTheSqliteCatalogue()

	/**
	 * The healer is built once, without a cache when the container cannot give one; inspect and heal go through it.
	 *
	 * @return void
	 */
	public function testTheHealerIsBuiltOnceAndInspectAndHealDelegate(): void {
		$mapper = $this->mapper($this->db(new MariaDBPlatform()));

		$healer = $mapper->getMetadataColumnHealer();
		$this->assertInstanceOf(MagicMetadataColumnHealer::class, $healer);
		$this->assertSame($healer, $mapper->getMetadataColumnHealer());
		$this->assertNull((new ReflectionProperty(MagicMetadataColumnHealer::class, 'cache'))->getValue($healer));

		$stub = $this->createMock(MagicMetadataColumnHealer::class);
		$stub->expects($this->once())->method('inspect')->with('openregister_table_1_2')->willReturn(['_status' => ['name' => '_status']]);
		$stub->expects($this->once())->method('heal')->with('openregister_table_1_2')->willReturn(['added' => ['_status'], 'failed' => []]);
		(new ReflectionProperty(MagicMapper::class, 'metadataColumnHealer'))->setValue($mapper, $stub);

		$this->assertSame(['_status' => ['name' => '_status']], $mapper->inspectMetadataColumns('openregister_table_1_2'));
		$this->assertSame(['added' => ['_status'], 'failed' => []], $mapper->healMetadataColumns('openregister_table_1_2'));
	}//end testTheHealerIsBuiltOnceAndInspectAndHealDelegate()

	/**
	 * A container that cannot give the token grant source leaves none.
	 *
	 * @return void
	 */
	public function testTokenGrantSourceIsNullWhenTheContainerCannotGiveIt(): void {
		$mapper = $this->mapper($this->db(new MariaDBPlatform()));

		$this->assertNull($this->call($mapper, 'tokenGrantSource'));
	}//end testTokenGrantSourceIsNullWhenTheContainerCannotGiveIt()

	/**
	 * On SQLite the existence probe asks sqlite_master; a failing probe answers false and logs.
	 *
	 * @return void
	 */
	public function testTableExistenceProbeOnSqliteAndOnFailure(): void {
		$sqls = [];
		$mapper = $this->mapper($this->db(new SqlitePlatform(), [['found' => 1]], $sqls));
		$this->assertTrue($this->call($mapper, 'probeTableExistsInDatabase', ['tableName' => 'openregister_table_1_2']));
		$this->assertStringContainsString('sqlite_master', $sqls[0]);

		$mapper = $this->mapper($this->failingDb(new MariaDBPlatform()));
		$this->assertFalse($this->call($mapper, 'probeTableExistsInDatabase', ['tableName' => 'openregister_table_1_2']));
		$this->assertSame('[MagicMapper] Table does not exist in database', $this->logs[0][1]);
		$this->assertSame('openregister_table_1_2', $this->logs[0][2]['tableName']);
		$this->assertSame('catalogue unreadable', $this->logs[0][2]['error']);
	}//end testTableExistenceProbeOnSqliteAndOnFailure()

	/**
	 * On SQLite the column set comes from pragma_table_info, lower-cased; a failing read is an empty set and a warning.
	 *
	 * @return void
	 */
	public function testColumnSetFromSqliteAndOnFailure(): void {
		$sqls = [];
		$rows = [
			['name' => 'Title', 'type' => 'VARCHAR(255)', 'required' => 0, 'dflt_value' => null],
			['name' => '_uuid', 'type' => 'TEXT', 'required' => 1, 'dflt_value' => null],
		];
		$mapper = $this->mapper($this->db(new SqlitePlatform(), $rows, $sqls));

		$this->assertSame(['title' => true, '_uuid' => true], $this->call($mapper, 'tableColumnSet', ['tableName' => 'openregister_table_1_2']));
		$this->assertStringContainsString('pragma_table_info', $sqls[0]);

		$mapper = $this->mapper($this->failingDb(new MariaDBPlatform()));
		$this->assertSame([], $this->call($mapper, 'tableColumnSet', ['tableName' => 'openregister_table_3_4']));
		$this->assertSame(['warning', '[MagicMapper] Failed to check column existence'], [$this->logs[0][0], $this->logs[0][1]]);
		$this->assertSame('openregister_table_3_4', $this->logs[0][2]['tableName']);
	}//end testColumnSetFromSqliteAndOnFailure()

	/**
	 * Priming table existence skips SQLite and survives a failing catalogue read.
	 *
	 * @return void
	 */
	public function testPrimingTableExistenceSkipsSqliteAndSurvivesFailure(): void {
		[$register, $schemaA] = self::pair(1, 2);
		[, $schemaB] = self::pair(1, 3);
		$pairs = [['register' => $register, 'schema' => $schemaA], ['register' => $register, 'schema' => $schemaB]];
		$names = static fn (Register $r, Schema $s): string => 'openregister_table_'.$r->getId().'_'.$s->getId();

		$sqlite = $this->createMock(IDBConnection::class);
		$sqlite->method('getDatabasePlatform')->willReturn(new SqlitePlatform());
		$sqlite->expects($this->never())->method('prepare');
		$mapper = $this->mapper($sqlite, ['getTableNameForRegisterSchema']);
		$mapper->method('getTableNameForRegisterSchema')->willReturnCallback($names);
		$this->call($mapper, 'primeTableExistenceForPairs', ['registerSchemaPairs' => $pairs]);
		$this->assertSame([], (new ReflectionProperty(MagicMapper::class, 'tableExistsMemo'))->getValue($mapper));

		$mapper = $this->mapper($this->failingDb(new MariaDBPlatform()), ['getTableNameForRegisterSchema']);
		$mapper->method('getTableNameForRegisterSchema')->willReturnCallback($names);
		$this->call($mapper, 'primeTableExistenceForPairs', ['registerSchemaPairs' => $pairs]);
		$this->assertSame('[MagicMapper] Batched table existence read failed, probing tables one by one', $this->logs[0][1]);
		$this->assertSame([], (new ReflectionProperty(MagicMapper::class, 'tableExistsMemo'))->getValue($mapper));
	}//end testPrimingTableExistenceSkipsSqliteAndSurvivesFailure()

	/**
	 * A union row carries its search score over as a relevance percentage.
	 *
	 * @return void
	 */
	public function testUnionRowScoreBecomesRelevance(): void {
		[$register, $schema] = self::pair(1, 2);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);
		$entity = new ObjectEntity();
		$mapper = $this->mapper(
			$this->db(new MariaDBPlatform()),
			['convertRowToObjectEntity'],
			['registerMapper' => $registers, 'schemaMapper' => $schemas]
		);
		$mapper->expects($this->once())->method('convertRowToObjectEntity')
			->with(['_uuid' => 'u-1'], $register, $schema)->willReturn($entity);

		$result = $this->call(
			$mapper,
			'convertUnionRowToObjectEntity',
			['row' => ['_union_register_id' => '1', '_union_schema_id' => '2', '_search_score' => '0.426', '_uuid' => 'u-1']]
		);

		$this->assertSame($entity, $result);
		$this->assertEquals(43, $entity->getRelevance());
	}//end testUnionRowScoreBecomesRelevance()

	/**
	 * A union row whose register cannot be found is dropped with a warning.
	 *
	 * @return void
	 */
	public function testUnionRowWithAMissingRegisterIsDropped(): void {
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willThrowException(new Exception('register gone'));
		$mapper = $this->mapper($this->db(new MariaDBPlatform()), [], ['registerMapper' => $registers]);

		$this->assertNull(
			$this->call($mapper, 'convertUnionRowToObjectEntity', ['row' => ['_union_register_id' => 1, '_union_schema_id' => 2]])
		);
		$this->assertSame(['warning', '[MagicMapper] Failed to convert union row', 'register gone'], [$this->logs[0][0], $this->logs[0][1], $this->logs[0][2]['error']]);
	}//end testUnionRowWithAMissingRegisterIsDropped()

	/**
	 * Facets from one table answer nothing, and log, when the handlers cannot be built.
	 *
	 * @return void
	 */
	public function testSimpleFacetsAnswerNothingWhenTheHandlersCannotBeBuilt(): void {
		[$register, $schema] = self::pair(1, 2);
		$mapper = $this->mapper($this->db(new MariaDBPlatform()), ['existsTableForRegisterSchema', 'getTableNameForRegisterSchema']);
		$mapper->method('existsTableForRegisterSchema')->willReturn(true);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_2');

		$this->assertSame([], $mapper->getSimpleFacetsFromRegisterSchemaTable(new RegisterSchema($register, $schema), ['_facets' => []]));
		$errors = array_values(array_filter($this->logs, static fn (array $log): bool => $log[0] === 'error'));
		$this->assertSame('[MagicMapper] Failed to get facets from register+schema table', $errors[0][1]);
		$this->assertSame('openregister_table_1_2', $errors[0][2]['tableName']);
		$this->assertSame('no service', $errors[0][2]['error']);
	}//end testSimpleFacetsAnswerNothingWhenTheHandlersCannotBeBuilt()

	/**
	 * Union facets collect a table config per existing table, in both input forms, then build the handlers.
	 *
	 * @return void
	 */
	public function testUnionFacetsCollectExistingTablesInBothForms(): void {
		[$register, $schemaA] = self::pair(1, 2);
		[, $schemaB] = self::pair(1, 3);
		$named = [];
		$mapper = $this->mapper($this->db(new MariaDBPlatform()), ['existsTableForRegisterSchema', 'getTableNameForRegisterSchema']);
		$mapper->method('existsTableForRegisterSchema')->willReturnCallback(static fn (Register $r, Schema $s): bool => $s->getId() === 2);
		$mapper->method('getTableNameForRegisterSchema')->willReturnCallback(
			function (Register $r, Schema $s) use (&$named): string {
				$named[] = $s->getId();
				return 'openregister_table_1_'.$s->getId();
			}
		);

		$this->assertSame([], $mapper->getSimpleFacetsUnion([], $register, []));
		foreach ([[[], $register, [$schemaA, $schemaB]], [[], null, [], [['register' => $register, 'schema' => $schemaA], ['register' => $register, 'schema' => $schemaB]]]] as $args) {
			try {
				$mapper->getSimpleFacetsUnion(...$args);
				$this->fail('The handlers cannot be built, so the union facets cannot run.');
			} catch (RuntimeException $e) {
				$this->assertSame('no service', $e->getMessage());
			}
		}

		$this->assertSame([2, 2], $named);
	}//end testUnionFacetsCollectExistingTablesInBothForms()

	/**
	 * A failing save is logged with its table and rethrown.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedAndRethrown(): void {
		[$register, $schema] = self::pair(1, 2);
		$mapper = $this->mapper(
			$this->db(new MariaDBPlatform()),
			['ensureTableForRegisterSchema', 'getTableNameForRegisterSchema', 'saveObjectToRegisterSchemaTable']
		);
		$mapper->method('ensureTableForRegisterSchema')->willReturn(true);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_2');
		$mapper->method('saveObjectToRegisterSchemaTable')->willThrowException(new Exception('row refused'));

		try {
			$mapper->saveObjectsToRegisterSchemaTable(new RegisterSchema($register, $schema), [['name' => 'x']]);
			$this->fail('Expected the save to throw.');
		} catch (Exception $e) {
			$this->assertSame('row refused', $e->getMessage());
		}

		$last = end($this->logs);
		$this->assertSame(['error', '[MagicMapper] Failed to save objects to register+schema table'], [$last[0], $last[1]]);
		$this->assertSame(['openregister_table_1_2', 'row refused'], [$last[2]['tableName'], $last[2]['error']]);
	}//end testAFailingSaveIsLoggedAndRethrown()

	/**
	 * Rebuild forces the table handler; sync hands over to it.
	 *
	 * @return void
	 */
	public function testRebuildAndSyncDelegateToTheTableHandler(): void {
		[$register, $schema] = self::pair(1, 2);
		$handler = $this->createMock(MagicTableHandler::class);
		$handler->expects($this->once())->method('ensureTargetTable')->with(
			$this->callback(static fn ($target): bool => $target->register === $register && $target->schema === $schema),
			true
		)->willReturn(true);
		$handler->expects($this->once())->method('syncTableForRegisterSchema')->with($register, $schema)->willReturn(['added' => 1]);
		$mapper = $this->mapper($this->db(new MariaDBPlatform()), [], ['tableHandler' => $handler]);

		$this->assertTrue($mapper->rebuildTableForRegisterSchema($register, $schema));
		$this->assertSame(['added' => 1], $mapper->syncTableForRegisterSchema($register, $schema));
	}//end testRebuildAndSyncDelegateToTheTableHandler()

	/**
	 * Creating a table runs the DDL, records the version and fills both caches for the pair.
	 *
	 * @return void
	 */
	public function testCreateTableForRegisterSchemaRunsTheDdlAndFillsTheCaches(): void {
		[$register, $schema] = self::pair(5, 6);
		$executed = [];
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
		$db->method('executeStatement')->willReturnCallback(
			static function (string $sql) use (&$executed): int {
				$executed[] = $sql;
				return 0;
			}
		);
		$mapper = $this->mapper(
			$db,
			['getTableNameForRegisterSchema', 'buildTableColumnsFromSchema', 'storeRegisterSchemaVersion', 'invalidateTableMemos']
		);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_5_6');
		$mapper->method('buildTableColumnsFromSchema')->with($schema)->willReturn(
			[['name' => '_id', 'type' => 'bigint', 'nullable' => false, 'autoincrement' => true, 'primary' => true]]
		);
		$mapper->expects($this->once())->method('invalidateTableMemos');
		$mapper->expects($this->once())->method('storeRegisterSchemaVersion')->with($register, $schema);
		$cacheKey = $mapper->getCacheKey(5, 6);

		try {
			$this->assertTrue($mapper->createTableForRegisterSchema($register, $schema));
			$this->assertStringContainsString('CREATE TABLE', $executed[0]);
			$this->assertStringContainsString('oc_openregister_table_5_6', $executed[0]);
			$this->assertSame('openregister_table_5_6', (new ReflectionProperty(MagicTableCache::class, 'tableNames'))->getValue()[$cacheKey]);
			$this->assertIsInt((new ReflectionProperty(MagicTableCache::class, 'existsAt'))->getValue()[$cacheKey]);
			$this->assertSame('[MagicMapper] Creating new register+schema table', $this->logs[0][1]);
			$last = end($this->logs);
			$this->assertSame(['[MagicMapper] Successfully created register+schema table', 1], [$last[1], $last[2]['columnCount']]);
		} finally {
			$mapper->invalidateTableCache($cacheKey);
		}
	}//end testCreateTableForRegisterSchemaRunsTheDdlAndFillsTheCaches()

	/**
	 * findAcrossAllSources hands its arguments to findAcross as one identifier find.
	 *
	 * @return void
	 */
	public function testFindAcrossAllSourcesBuildsTheIdentifierFind(): void {
		$mapper = $this->mapper($this->db(new MariaDBPlatform()), ['findAcross']);
		$answer = ['object' => new ObjectEntity(), 'register' => null, 'schema' => null];
		$mapper->expects($this->once())->method('findAcross')->with(
			$this->callback(
				static fn (MagicIdentifierFind $find): bool => $find->identifier === 'abc'
					&& $find->includeDeleted === true
					&& $find->registerIdScope === 4
			),
			false,
			true
		)->willReturn($answer);

		$this->assertSame($answer, $mapper->findAcrossAllSources('abc', true, false, true, 4));
	}//end testFindAcrossAllSourcesBuildsTheIdentifierFind()

	/**
	 * An unreadable index catalogue drops nothing and warns.
	 *
	 * @return void
	 */
	public function testUnreadableIndexCatalogueDropsNothing(): void {
		[, $schema] = self::pair(1, 2);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
		$db->method('executeQuery')->willThrowException(new Exception('no statistics'));
		$db->expects($this->never())->method('executeStatement');
		$mapper = $this->mapper($db);

		$this->call($mapper, 'dropUnaskedIndexes', ['tableName' => 'openregister_table_1_2', 'schema' => $schema]);

		$this->assertSame(
			['warning', '[MagicMapper] Could not read the table indexes; none dropped', ['tableName' => 'openregister_table_1_2', 'error' => 'no statistics']],
			$this->logs[0]
		);
	}//end testUnreadableIndexCatalogueDropsNothing()

	/**
	 * A deleted row whose register and schema resolve is converted through them.
	 *
	 * @return void
	 */
	public function testDeletedRowWithContextConvertsThroughTheSchema(): void {
		[$register, $schema] = self::pair(1, 2);
		$entity = new ObjectEntity();
		$mapper = $this->mapper($this->db(new MariaDBPlatform()), ['convertRowToObjectEntity']);
		$mapper->expects($this->once())->method('convertRowToObjectEntity')->with(['_uuid' => 'u'], $register, $schema)->willReturn($entity);

		$this->assertSame($entity, $this->call($mapper, 'deletedRowEntity', ['row' => ['_uuid' => 'u'], 'context' => new RegisterSchema($register, $schema)]));
	}//end testDeletedRowWithContextConvertsThroughTheSchema()

	/**
	 * On SQLite every magic table is listed from sqlite_master, without the prefix.
	 *
	 * @return void
	 */
	public function testAllMagicMapperTablesOnSqlite(): void {
		$rows = [['table_name' => 'oc_openregister_table_1_2'], ['table_name' => 'oc_openregister_table_3_4']];
		$mapper = $this->mapper($this->db(new SqlitePlatform(), $rows));

		$this->assertSame(['openregister_table_1_2', 'openregister_table_3_4'], $this->call($mapper, 'getAllMagicMapperTables'));
	}//end testAllMagicMapperTablesOnSqlite()

	/**
	 * Off SQLite the magic tables come from information_schema of the current database, without the prefix.
	 *
	 * @return void
	 */
	public function testAllMagicMapperTablesOnMariaDbStripTheConfiguredPrefix(): void {
		$sqls = [];
		$params = [];
		$mapper = $this->mapper($this->listingDb(new MariaDBPlatform(), ['oc_openregister_table_1_2', 'openregister_table_3_4'], $sqls, $params));

		$this->assertSame(['openregister_table_1_2', 'openregister_table_3_4'], $this->call($mapper, 'getAllMagicMapperTables'));
		$this->assertStringContainsString('table_schema = DATABASE()', $sqls[0]);
		$this->assertSame([['oc_openregister_table_%']], $params);
	}//end testAllMagicMapperTablesOnMariaDbStripTheConfiguredPrefix()

	/**
	 * On PostgreSQL the magic tables come from the current schema.
	 *
	 * @return void
	 */
	public function testAllMagicMapperTablesOnPostgresReadTheCurrentSchema(): void {
		$sqls = [];
		$params = [];
		$mapper = $this->mapper($this->listingDb(new PostgreSQLPlatform(), ['oc_openregister_table_5_6'], $sqls, $params));

		$this->assertSame(['openregister_table_5_6'], $this->call($mapper, 'getAllMagicMapperTables'));
		$this->assertStringContainsString('table_schema = current_schema()', $sqls[0]);
	}//end testAllMagicMapperTablesOnPostgresReadTheCurrentSchema()

	/**
	 * A failing catalogue query lists no tables and logs an error.
	 *
	 * @return void
	 */
	public function testAllMagicMapperTablesAfterAFailedQueryListNothing(): void {
		$mapper = $this->mapper($this->failingDb(new MariaDBPlatform()));

		$this->assertSame([], $this->call($mapper, 'getAllMagicMapperTables'));
		$this->assertSame(['error', '[MagicMapper] Failed to get magic mapper tables'], [$this->logs[0][0], $this->logs[0][1]]);
	}//end testAllMagicMapperTablesAfterAFailedQueryListNothing()

	/**
	 * A connection whose prepared statement yields the given table names one fetch at a time.
	 *
	 * @param object   $platform The platform.
	 * @param string[] $names    The table names the catalogue holds.
	 * @param array    $sqls     Collects the prepared SQL.
	 * @param array    $params   Collects the execute parameters.
	 *
	 * @return IDBConnection
	 */
	private function listingDb(object $platform, array $names, array &$sqls, array &$params): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($names, &$sqls, &$params): IPreparedStatement {
				$sqls[] = $sql;
				$rows = array_map(static fn (string $name): array => ['table_name' => $name], $names);
				$statement = $this->createMock(IPreparedStatement::class);
				$statement->method('execute')->willReturnCallback(
					function (array $values) use (&$params): IResult {
						$params[] = $values;
						return $this->createMock(IResult::class);
					}
				);
				$statement->method('fetch')->willReturnOnConsecutiveCalls(...[...$rows, false]);

				return $statement;
			}
		);

		return $db;
	}//end listingDb()

	/**
	 * A schema whose count fails is left out of the multi-schema total with a warning.
	 *
	 * @return void
	 */
	public function testMultiSchemaCountSkipsAFailingSchema(): void {
		[$register, $schemaA] = self::pair(1, 2);
		[, $schemaB] = self::pair(1, 3);
		$search = new MultiSchemaSearch(searchQuery: [], countQuery: ['q' => 'x'], registerIds: [1], schemaIds: [2, 3]);
		$search->pairs = [['register' => $register, 'schema' => $schemaA], ['register' => $register, 'schema' => $schemaB]];
		$mapper = $this->mapper($this->db(new MariaDBPlatform()), ['countObjectsInRegisterSchemaTable']);
		$mapper->method('countObjectsInRegisterSchemaTable')->willReturnCallback(
			static function (array $query, Register $r, Schema $s): int {
				if ($s->getId() === 3) {
					throw new Exception('count failed');
				}

				return ($query['@self']['schema'] === 2 && $query['q'] === 'x') ? 7 : 0;
			}
		);

		$this->assertSame(7, $this->call($mapper, 'countMultiSchemaTables', ['search' => $search]));
		$this->assertSame(['warning', '[MagicMapper] Failed to count a schema of a multi-schema search'], [$this->logs[0][0], $this->logs[0][1]]);
		$this->assertSame([3, 'count failed'], [$this->logs[0][2]['schemaId'], $this->logs[0][2]['error']]);
	}//end testMultiSchemaCountSkipsAFailingSchema()
}//end class
