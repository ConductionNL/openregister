<?php

/**
 * A search over several magic tables learns which of them exist with one catalogue read.
 *
 * Only the tables the read returns are recorded as existing; a table it does not
 * return, a pair without a register or schema, and a table already known are left
 * alone. Fewer than two unknown tables, SQLite and a failed read all leave the
 * one-table path.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-10-a-search-reads-only-its-page-in-full/tasks.md#task-1.5
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * Locks primeTableExistenceForPairs().
 */
class MagicMapperPrimeTableExistenceTest extends TestCase {

	/**
	 * The parameters of every statement the connection double executed.
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $executed = [];

	/**
	 * Build a mapper whose catalogue read answers with the given rows.
	 *
	 * @param array<int, array<string, string>> $rows     The rows the read returns.
	 * @param array<string, bool>               $known    The table-exists memo.
	 * @param string                            $platform The platform class.
	 * @param bool                              $failRead Whether every read fails.
	 *
	 * @return MagicMapper The mapper.
	 */
	private function makeMapper(array $rows, array $known, string $platform=MySQLPlatform::class, bool $failRead=false): MagicMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock($platform));
		$db->method('prepare')->willReturnCallback(
			function () use ($rows, $failRead) {
				if ($failRead === true) {
					throw new RuntimeException('no catalogue');
				}

				$queue = $rows;
				$stmt  = $this->createMock(IPreparedStatement::class);
				$stmt->method('execute')->willReturnCallback(
					function (array $params) use ($rows) {
						$this->executed[] = $params;
						$result = $this->createMock(originalClassName: IResult::class);
						$result->method('fetchAll')->willReturn($rows);
						return $result;
					}
				);
				$stmt->method('fetch')->willReturnCallback(
					function () use (&$queue) {
						if ($queue === []) {
							return false;
						}

						return array_shift($queue);
					}
				);

				return $stmt;
			}
		);

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('oc_');

		$tableHandler = $this->createMock(MagicTableHandler::class);
		$tableHandler->method('getTableNameForRegisterSchema')->willReturnCallback(
			fn (Register $register, Schema $schema): string => 'openregister_table_'.$register->getId().'_'.$schema->getId()
		);

		$reflection = new ReflectionClass(MagicMapper::class);
		$mapper     = $reflection->newInstanceWithoutConstructor();
		$values     = [
			'db'              => $db,
			'logger'          => $this->createMock(LoggerInterface::class),
			'config'          => $config,
			'tableHandler'    => $tableHandler,
		];
		foreach ($values as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		(new ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->tableExists = $known;

		return $mapper;
	}//end makeMapper()

	/**
	 * A register+schema pair.
	 *
	 * @param int $registerId The register id.
	 * @param int $schemaId   The schema id.
	 *
	 * @return array{register: Register, schema: Schema}
	 */
	private function pair(int $registerId, int $schemaId): array {
		$register = new Register();
		$register->setId($registerId);
		$schema = new Schema();
		$schema->setId($schemaId);

		return ['register' => $register, 'schema' => $schema];
	}//end pair()

	/**
	 * Run the priming and return the memo afterwards.
	 *
	 * @param MagicMapper $mapper The mapper.
	 * @param array       $pairs  The register/schema pairs.
	 *
	 * @return array<string, bool> The table-exists memo.
	 */
	private function prime(MagicMapper $mapper, array $pairs): array {
		$method = new ReflectionMethod(MagicMapper::class, 'primeTableExistenceForPairs');
		$method->setAccessible(true);
		$method->invoke($mapper, $pairs);

		return (new ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->tableExists;
	}//end prime()

	/**
	 * Only the unknown tables are asked for, and only the ones the read returns are recorded, in either column case.
	 *
	 * @return void
	 */
	public function testOnlyTheTablesTheReadReturnsAreRecordedAsExisting(): void {
		$mapper = $this->makeMapper(
			rows: [['tbl' => 'OC_OPENREGISTER_TABLE_1_2'], ['TBL' => 'oc_openregister_table_1_3'], ['tbl' => 'oc_unrelated']],
			known: ['openregister_table_9_9' => false]
		);

		$memo = $this->prime(
			mapper: $mapper,
			pairs: [
				$this->pair(registerId: 1, schemaId: 2),
				$this->pair(registerId: 1, schemaId: 3),
				$this->pair(registerId: 1, schemaId: 4),
				$this->pair(registerId: 9, schemaId: 9),
				['register' => null, 'schema' => new Schema()],
				[],
			]
		);

		$this->assertSame(
			[['oc_openregister_table_1_2', 'oc_openregister_table_1_3', 'oc_openregister_table_1_4']],
			$this->executed
		);
		$this->assertSame(
			['openregister_table_9_9' => false, 'openregister_table_1_2' => true, 'openregister_table_1_3' => true],
			$memo
		);
	}//end testOnlyTheTablesTheReadReturnsAreRecordedAsExisting()

	/**
	 * One unknown table keeps the one-table path: nothing is read.
	 *
	 * @return void
	 */
	public function testASingleUnknownTableIsNotRead(): void {
		$mapper = $this->makeMapper(rows: [['tbl' => 'oc_openregister_table_1_2']], known: ['openregister_table_1_3' => true]);

		$memo = $this->prime(mapper: $mapper, pairs: [$this->pair(registerId: 1, schemaId: 2), $this->pair(registerId: 1, schemaId: 3)]);

		$this->assertSame([], $this->executed);
		$this->assertSame(['openregister_table_1_3' => true], $memo);
	}//end testASingleUnknownTableIsNotRead()

	/**
	 * On SQLite the tables are read from sqlite_master in one statement, and only the wanted ones are recorded.
	 *
	 * @return void
	 */
	public function testSqliteReadsItsTablesFromItsOwnCatalogue(): void {
		$mapper = $this->makeMapper(
			rows: [
				['table_name' => 'oc_openregister_table_1_2'],
				['TABLE_NAME' => 'OC_OPENREGISTER_TABLE_1_3'],
				['table_name' => 'oc_openregister_table_7_7'],
			],
			known: [],
			platform: SqlitePlatform::class
		);

		$memo = $this->prime(
			mapper: $mapper,
			pairs: [$this->pair(registerId: 1, schemaId: 2), $this->pair(registerId: 1, schemaId: 3), $this->pair(registerId: 1, schemaId: 4)]
		);

		$this->assertSame(expected: [['oc_openregister_table_%']], actual: $this->executed);
		$this->assertSame(expected: ['openregister_table_1_2' => true, 'openregister_table_1_3' => true], actual: $memo);
	}//end testSqliteReadsItsTablesFromItsOwnCatalogue()

	/**
	 * On SQLite a single unknown table is still not read: the one-table path answers it.
	 *
	 * @return void
	 */
	public function testSqliteReadsNothingForASingleUnknownTable(): void {
		$mapper = $this->makeMapper(
			rows: [['table_name' => 'oc_openregister_table_1_2']],
			known: ['openregister_table_1_3' => true],
			platform: SqlitePlatform::class
		);

		$memo = $this->prime(mapper: $mapper, pairs: [$this->pair(registerId: 1, schemaId: 2), $this->pair(registerId: 1, schemaId: 3)]);

		$this->assertSame(expected: [], actual: $this->executed);
		$this->assertSame(expected: ['openregister_table_1_3' => true], actual: $memo);
	}//end testSqliteReadsNothingForASingleUnknownTable()

	/**
	 * A failed read records nothing and does not throw.
	 *
	 * @return void
	 */
	public function testAFailedReadRecordsNothing(): void {
		$mapper = $this->makeMapper(rows: [['tbl' => 'oc_openregister_table_1_2']], known: [], failRead: true);

		$memo = $this->prime(mapper: $mapper, pairs: [$this->pair(registerId: 1, schemaId: 2), $this->pair(registerId: 1, schemaId: 3)]);

		$this->assertSame([], $memo);
	}//end testAFailedReadRecordsNothing()
}//end class
