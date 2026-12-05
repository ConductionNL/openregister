<?php

/**
 * A batch uuid lookup is answered by the object index once the index is complete.
 *
 * Until now only the single-identifier lookup (findAcross) read the index; the
 * batch lookup behind extend preloads, relations, the audit lister and the
 * permission checks still built one UNION ALL arm per magic table.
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
 * @spec openspec/changes/object-write-at-instance-floor/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Pins the index path of findMultipleAcrossAllMagicTables().
 */
class MagicMapperFindMultipleThroughObjectIndexTest extends TestCase {

	private const UUID_A = '3c0f5a00-0000-4000-a000-00000000a001';

	private const UUID_B = '3c0f5a00-0000-4000-a000-00000000a002';

	/**
	 * The SQL of every prepared query, in order.
	 *
	 * @var array<int, string>
	 */
	private array $sql = [];

	/**
	 * The magic tables read by the fetch phase, unprefixed.
	 *
	 * @var array<int, string>
	 */
	private array $fetched = [];

	/**
	 * A mapper whose table listing returns three magic tables in two registers.
	 *
	 * @param ObjectIndexMapper|null $index The object index, or null for none.
	 *
	 * @return MagicMapper The mapper.
	 */
	private function makeMapper(?ObjectIndexMapper $index): MagicMapper {
		$tables = [
			['table_name' => 'oc_openregister_table_23_165'],
			['table_name' => 'oc_openregister_table_23_172'],
			['table_name' => 'oc_openregister_table_25_663'],
		];

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($tables) {
				$this->sql[] = $sql;
				$result = $this->createMock(originalClassName: IResult::class);
				$rows = [];
				if (str_contains(haystack: $sql, needle: 'information_schema.tables') === true) {
					$rows = $tables;
				}

				$result->method('fetchAll')->willReturn($rows);
				$stmt = $this->createMock(originalClassName: IPreparedStatement::class);
				$stmt->method('execute')->willReturn($result);
				return $stmt;
			}
		);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->fetchQueryBuilder());

		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getSystemValue')->willReturn('oc_');

		$reflection = new ReflectionClass(objectOrClass: MagicMapper::class);
		$mapper = $reflection->newInstanceWithoutConstructor();
		$values = [
			'db'             => $db,
			'logger'         => $this->createMock(originalClassName: LoggerInterface::class),
			'config'         => $config,
			'registerMapper' => $this->createMock(originalClassName: RegisterMapper::class),
			'schemaMapper'   => $this->createMock(originalClassName: SchemaMapper::class),
			'objectIndex'    => $index,
		];
		foreach ($values as $name => $value) {
			$prop = $reflection->getProperty(name: $name);
			$prop->setValue(objectOrValue: $mapper, value: $value);
		}

		return $mapper;
	}//end makeMapper()

	/**
	 * A query builder for the fetch phase that records the table it reads and returns no rows.
	 *
	 * @return IQueryBuilder&MockObject
	 */
	private function fetchQueryBuilder(): IQueryBuilder {
		$qb = $this->createMock(originalClassName: IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(originalClassName: IExpressionBuilder::class));
		$qb->method('from')->willReturnCallback(
			function (string $table) use ($qb): IQueryBuilder {
				$this->fetched[] = $table;
				return $qb;
			}
		);
		foreach (['select', 'where', 'andWhere'] as $method) {
			$qb->method($method)->willReturn($qb);
		}

		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetchAll')->willReturn([]);
		$qb->method('executeQuery')->willReturn($result);
		return $qb;
	}//end fetchQueryBuilder()

	/**
	 * An index double.
	 *
	 * @param bool                                   $readable Whether the index is complete.
	 * @param array<string, list<string>>|RuntimeException $located  What locateUuids() answers or throws.
	 *
	 * @return ObjectIndexMapper&MockObject
	 */
	private function index(bool $readable, array|RuntimeException $located=[]): ObjectIndexMapper {
		$index = $this->createMock(originalClassName: ObjectIndexMapper::class);
		$index->method('isReadable')->willReturn($readable);
		if ($located instanceof RuntimeException) {
			$index->method('locateUuids')->willThrowException($located);
		} else {
			$index->method('locateUuids')->willReturn($located);
		}

		return $index;
	}//end index()

	/**
	 * The UNION ALL locate queries that were prepared.
	 *
	 * @return array<int, string>
	 */
	private function unions(): array {
		return array_values(array_filter($this->sql, fn (string $sql): bool => str_contains(haystack: $sql, needle: '_source_table')));
	}//end unions()

	/**
	 * A complete index answers the batch: no union, and only the tables it names are read.
	 *
	 * @return void
	 */
	public function testACompleteIndexReadsOnlyTheTablesItNames(): void {
		$index = $this->index(readable: true, located: ['openregister_table_23_172' => [self::UUID_A]]);
		$this->makeMapper(index: $index)->findMultipleAcrossAllMagicTables(uuids: [self::UUID_A, self::UUID_B]);

		$this->assertSame(expected: [], actual: $this->unions(), message: 'a complete index must not union every magic table');
		$this->assertSame(expected: ['openregister_table_23_172'], actual: $this->fetched);
	}//end testACompleteIndexReadsOnlyTheTablesItNames()

	/**
	 * The scopes and the deleted flag reach the index probe unchanged.
	 *
	 * @return void
	 */
	public function testTheScopesReachTheIndex(): void {
		$index = $this->index(readable: true);
		$index->expects($this->once())->method('locateUuids')->with(
			[self::UUID_A],
			true,
			23,
			[165]
		)->willReturn([]);

		$this->makeMapper(index: $index)->findMultipleAcross(
			lookup: new \OCA\OpenRegister\Db\MagicMapper\UuidBatchLookup(uuids: [self::UUID_A], includeDeleted: true),
			registerIdScope: 23,
			schemaIdScope: [165]
		);

		$this->assertSame(expected: [], actual: $this->fetched);
	}//end testTheScopesReachTheIndex()

	/**
	 * A table the index names that the scan would not read (out of scope, or gone) is not read.
	 *
	 * @return void
	 */
	public function testATableOutsideTheScanIsNotRead(): void {
		$index = $this->index(
			readable: true,
			located: [
				'openregister_table_23_165' => [self::UUID_A],
				'openregister_table_99_99'  => [self::UUID_B],
			]
		);
		$this->makeMapper(index: $index)->findMultipleAcrossAllMagicTables(uuids: [self::UUID_A, self::UUID_B]);

		$this->assertSame(expected: ['openregister_table_23_165'], actual: $this->fetched);
	}//end testATableOutsideTheScanIsNotRead()

	/**
	 * While the index is still being filled, the batch scans every table as before.
	 *
	 * @return void
	 */
	public function testAnIncompleteIndexFallsBackToTheUnion(): void {
		$index = $this->index(readable: false);
		$index->expects($this->never())->method('locateUuids');

		$this->makeMapper(index: $index)->findMultipleAcrossAllMagicTables(uuids: [self::UUID_A]);

		$union = $this->unions()[0] ?? '';
		$this->assertStringContainsString(needle: 'oc_openregister_table_23_165', haystack: $union);
		$this->assertStringContainsString(needle: 'oc_openregister_table_25_663', haystack: $union);
	}//end testAnIncompleteIndexFallsBackToTheUnion()

	/**
	 * A failed index probe never fails the lookup: it scans instead.
	 *
	 * @return void
	 */
	public function testAFailedProbeFallsBackToTheUnion(): void {
		$index = $this->index(readable: true, located: new RuntimeException('index table missing'));

		$this->makeMapper(index: $index)->findMultipleAcrossAllMagicTables(uuids: [self::UUID_A]);

		$this->assertCount(expectedCount: 1, haystack: $this->unions());
	}//end testAFailedProbeFallsBackToTheUnion()

	/**
	 * Without an index (a unit context), the batch scans as before.
	 *
	 * @return void
	 */
	public function testNoIndexScans(): void {
		$this->makeMapper(index: null)->findMultipleAcrossAllMagicTables(uuids: [self::UUID_A]);

		$this->assertCount(expectedCount: 1, haystack: $this->unions());
	}//end testNoIndexScans()
}//end class
