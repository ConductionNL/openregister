<?php

/**
 * MagicRegisterSchemaTables: listing the register+schema magic tables.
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

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicRegisterSchemaTables;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicRegisterSchemaTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\CatalogueScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue::class)]
class MagicRegisterSchemaTablesTest extends TestCase {

	/**
	 * Start and end with empty table memos.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		MagicMapper::clearAllStaticCaches();
	}//end setUp()

	/**
	 * Leave no table memo behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		MagicMapper::clearAllStaticCaches();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A lister on a MySQL connection whose catalogue query returns the given rows.
	 *
	 * @param array<int, array<string, string>> $rows   The catalogue rows.
	 * @param array<int, string>                $sqls   Receives the prepared SQL.
	 * @param LoggerInterface|null              $logger The logger.
	 *
	 * @return MagicRegisterSchemaTables
	 */
	private function lister(array $rows, array &$sqls, ?LoggerInterface $logger = null): MagicRegisterSchemaTables {
		$result = $this->createStub(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$stmt = $this->createStub(IPreparedStatement::class);
		$stmt->method('execute')->willReturn($result);
		$stmt->method('fetchAll')->willReturn($rows);
		$db = $this->createStub(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$db->method('prepare')->willReturnCallback(function (string $sql) use (&$sqls, $stmt) {
			$sqls[] = $sql;
			return $stmt;
		});
		$magicMapper = $this->createStub(MagicMapperInterface::class);
		$magicMapper->method('getCacheKey')->willReturnCallback(static fn (int $registerId, int $schemaId): string => $registerId.'_'.$schemaId);

		return new MagicRegisterSchemaTables(
			sql: new MagicTableSql(
				db: $db,
				config: $this->createStub(IConfig::class),
				logger: $logger ?? $this->createStub(LoggerInterface::class)
			),
			magicMapper: $magicMapper
		);
	}//end lister()

	/**
	 * Only names that encode a register and schema id are kept, and each is marked as existing.
	 *
	 * @return void
	 */
	public function testOnlyRegisterSchemaTablesAreListedAndRemembered(): void {
		$sqls = [];
		$tables = $this->lister(
			[
				['tablename' => 'oc_openregister_table_4_9'],
				['TABLENAME' => 'oc_openregister_table_12_3'],
				['tablename' => 'oc_openregister_table_notnumeric'],
				['tablename' => 'oc_openregister_table_4_9_extra'],
				['tablename' => 'oc_other_table_1_2'],
			],
			$sqls
		)->all();

		$this->assertSame(
			[
				['registerId' => 4, 'schemaId' => 9, 'tableName' => 'oc_openregister_table_4_9'],
				['registerId' => 12, 'schemaId' => 3, 'tableName' => 'oc_openregister_table_12_3'],
			],
			$tables
		);
		$this->assertStringContainsString('information_schema.tables', $sqls[0]);
		$this->assertNotNull(MagicMapper::getTableExistsCache(key: '4_9'));
		$this->assertNotNull(MagicMapper::getTableExistsCache(key: '12_3'));
		$this->assertNull(MagicMapper::getTableExistsCache(key: '1_2'));
	}//end testOnlyRegisterSchemaTablesAreListedAndRemembered()

	/**
	 * A catalogue that cannot be read gives an empty list and an error log, not an exception.
	 *
	 * @return void
	 */
	public function testAnUnreadableCatalogueGivesAnEmptyList(): void {
		$db = $this->createStub(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$db->method('prepare')->willThrowException(new Exception('no access'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$lister = new MagicRegisterSchemaTables(
			sql: new MagicTableSql(db: $db, config: $this->createStub(IConfig::class), logger: $logger),
			magicMapper: $this->createStub(MagicMapperInterface::class)
		);

		$this->assertSame([], $lister->all());
	}//end testAnUnreadableCatalogueGivesAnEmptyList()
}//end class
