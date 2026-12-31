<?php

/**
 * MagicTableSync: the sync step and the "columns verified" record.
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

use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicTableCache;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSync;
use OCA\OpenRegister\Db\MagicMapper\MagicTableTarget;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSync::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableSyncColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class MagicTableSyncTest extends TestCase {

	private const CACHE_KEY = 'table-sync-test_1_2';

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
	 * The sync step on the given mapper.
	 *
	 * @param MagicMapperInterface $mapper The mapper.
	 *
	 * @return MagicTableSync
	 */
	private function tableSync(MagicMapperInterface $mapper): MagicTableSync {
		return new MagicTableSync(
			sql: new MagicTableSql(
				db: $this->createStub(IDBConnection::class),
				config: $this->createStub(IConfig::class),
				logger: $this->createStub(LoggerInterface::class)
			),
			magicMapper: $mapper
		);
	}//end tableSync()

	/**
	 * A target for register 1, schema 2.
	 *
	 * @return MagicTableTarget
	 */
	private function target(): MagicTableTarget {
		$target = new MagicTableTarget(register: new Register(), schema: new Schema());
		$target->tableName = 'oc_openregister_table_1_2';
		$target->cacheKey = self::CACHE_KEY;
		return $target;
	}//end target()

	/**
	 * A table that does not exist is created and every column counts as added.
	 *
	 * @return void
	 */
	public function testAMissingTableIsCreated(): void {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->expects($this->once())->method('createTableForRegisterSchema');
		$mapper->expects($this->never())->method('updateTableStructure');
		$mapper->method('buildTableColumnsFromSchema')->willReturn(['title' => ['type' => 'string'], 'size' => ['type' => 'integer']]);

		$stats = $this->tableSync(mapper: $mapper)->sync(target: $this->target(), exists: false);

		$this->assertTrue($stats['created']);
		$this->assertSame(2, $stats['columnsAdded']);
	}//end testAMissingTableIsCreated()

	/**
	 * An existing table is altered, its indexes updated, its version stored and its columns marked verified.
	 *
	 * @return void
	 */
	public function testAnExistingTableIsAlteredAndMarkedSynced(): void {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->expects($this->never())->method('createTableForRegisterSchema');
		$mapper->method('getExistingTableColumns')->willReturn(['title' => ['type' => 'string']]);
		$mapper->method('buildTableColumnsFromSchema')->willReturn(['title' => ['type' => 'string']]);
		$mapper->expects($this->once())->method('updateTableStructure')
			->willReturn(['columnsAdded' => [], 'columnsDeRequired' => [], 'columnsReRequired' => [], 'columnsDropped' => []]);
		$mapper->expects($this->once())->method('updateTableIndexes');
		$mapper->expects($this->once())->method('storeRegisterSchemaVersion');

		$this->tableSync(mapper: $mapper)->sync(target: $this->target(), exists: true);

		$this->assertTrue((new MagicTableCache())->columnsVerified(key: self::CACHE_KEY));
		$this->assertNotNull((new MagicTableCache())->existsAt(key: self::CACHE_KEY));
	}//end testAnExistingTableIsAlteredAndMarkedSynced()

	/**
	 * Columns that match the schema are verified; a missing column is not.
	 *
	 * @return void
	 */
	public function testVerifyColumnsAnswersOnTheDrift(): void {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('findJsonbColumnsNeedingRetype')->willReturn([]);
		$mapper->method('findRelationColumnsNeedingRetype')->willReturn([]);
		$mapper->method('findMissingColumns')->willReturnOnConsecutiveCalls([], ['size' => ['type' => 'integer']]);
		$sync = $this->tableSync(mapper: $mapper);

		$this->assertTrue($sync->verifyColumns(target: $this->target()));
		$this->assertTrue($sync->isColumnsVerified(cacheKey: self::CACHE_KEY));

		MagicMapper::clearAllStaticCaches();
		$this->assertFalse($sync->verifyColumns(target: $this->target()));
		$this->assertFalse($sync->isColumnsVerified(cacheKey: self::CACHE_KEY));
	}//end testVerifyColumnsAnswersOnTheDrift()

	/**
	 * A failed sync is logged and the same exception handed back.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndHandedBack(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');
		$sync = new MagicTableSync(
			sql: new MagicTableSql(db: $this->createStub(IDBConnection::class), config: $this->createStub(IConfig::class), logger: $logger),
			magicMapper: $this->createStub(MagicMapperInterface::class)
		);
		$error = new Exception('locked');

		$this->assertSame($error, $sync->loggedFailure(target: $this->target(), error: $error));
	}//end testAFailureIsLoggedAndHandedBack()
}//end class
