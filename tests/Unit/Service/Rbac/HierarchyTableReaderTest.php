<?php

/**
 * HierarchyTableReader: the children of a hierarchy level are read in bounded chunks, and a column is found
 * on a table whatever the instance's table prefix.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Service\Rbac\HierarchyLevel;
use OCA\OpenRegister\Service\Rbac\HierarchyTableReader;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/rbac-scopes/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ChildrenRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\HierarchyLevel::class)]
#[UsesClass(\OCA\OpenRegister\Db\CatalogueScope::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\HierarchyTableReader::class)]
class HierarchyTableReaderTest extends TestCase {

	/**
	 * Each query the reader built: its parent uuids, max results and whether it excluded self-parented rows.
	 *
	 * @var list<array{parents: list<string>, max: ?int, selfExcluded: bool}>
	 */
	private array $queries = [];

	/**
	 * The database connection.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->db     = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * Answer every children query from these rows, filtered to the queried parents.
	 *
	 * @param list<array<string, string>> $rows The child rows of the table.
	 *
	 * @return void
	 */
	private function tableHolds(array $rows): void {
		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder($rows));
	}

	/**
	 * A query builder that records what it was asked and answers from the rows.
	 *
	 * @param list<array<string, string>> $rows The child rows of the table.
	 *
	 * @return IQueryBuilder The query builder.
	 */
	private function queryBuilder(array $rows): IQueryBuilder {
		$index = count($this->queries);
		$this->queries[$index] = ['parents' => [], 'max' => null, 'selfExcluded' => false];

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('in')->willReturn('in');
		$expr->method('neq')->willReturnCallback(
			function () use ($index): string {
				$this->queries[$index]['selfExcluded'] = true;
				return 'neq';
			}
		);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value) use ($index): string {
				$this->queries[$index]['parents'] = $value;
				return ':parents';
			}
		);
		$qb->method('setMaxResults')->willReturnCallback(
			function (?int $max) use ($index, $qb): IQueryBuilder {
				$this->queries[$index]['max'] = $max;
				return $qb;
			}
		);
		$qb->method('executeQuery')->willReturnCallback(
			function () use ($index, $rows): IResult {
				$parents = $this->queries[$index]['parents'];
				$max     = $this->queries[$index]['max'];
				$matched = array_values(array_filter($rows, static fn (array $row): bool => in_array($row['parent'] ?? null, $parents, true)));
				if ($max !== null) {
					$matched = array_slice($matched, 0, $max);
				}

				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn($matched);
				return $result;
			}
		);

		return $qb;
	}

	private function reader(): HierarchyTableReader {
		return new HierarchyTableReader(db: $this->db, logger: $this->logger);
	}

	public function testChildrenAreMappedToTheirParent(): void {
		$this->tableHolds(
			[
				['_uuid' => 'c1', 'parent' => 'p1'],
				['_uuid' => 'c2', 'parent' => 'p1'],
				['_uuid' => 'c3', 'parent' => 'p2'],
				['_uuid' => 'x', 'parent' => 'elsewhere'],
			]
		);

		$children = $this->reader()->childrenOf(level: new HierarchyLevel(table: 'or_t', parentColumn: 'parent'), parentUuids: ['p1', 'p2']);

		$this->assertSame(['c1' => 'p1', 'c2' => 'p1', 'c3' => 'p2'], $children);
		$this->assertCount(1, $this->queries);
		$this->assertNull($this->queries[0]['max']);
		$this->assertFalse($this->queries[0]['selfExcluded']);
	}

	public function testARowThatIsItsOwnParentOrHasNoUuidIsNoChild(): void {
		$this->tableHolds(
			[
				['_uuid' => 'p1', 'parent' => 'p1'],
				['_uuid' => '', 'parent' => 'p1'],
				['_uuid' => 'c1', 'parent' => 'p1'],
			]
		);

		$children = $this->reader()->childrenOf(level: new HierarchyLevel(table: 'or_t', parentColumn: 'parent'), parentUuids: ['p1']);

		$this->assertSame(['c1' => 'p1'], $children);
	}

	public function testNoParentsOrNoBudgetReadsNothing(): void {
		$this->db->expects($this->never())->method('getQueryBuilder');

		$reader = $this->reader();
		$this->assertSame([], $reader->childrenOf(level: new HierarchyLevel(table: 'or_t', parentColumn: 'parent'), parentUuids: []));
		$this->assertSame([], $reader->childrenOf(level: new HierarchyLevel(table: 'or_t', parentColumn: 'parent', limit: 0), parentUuids: ['p1']));
	}

	public function testManyParentsAreReadInChunksOfFiveHundred(): void {
		$parents = array_map(static fn (int $i): string => 'p' . $i, range(1, 1100));
		$this->tableHolds([['_uuid' => 'c1', 'parent' => 'p1'], ['_uuid' => 'c1100', 'parent' => 'p1100']]);

		$children = $this->reader()->childrenOf(level: new HierarchyLevel(table: 'or_t', parentColumn: 'parent'), parentUuids: $parents);

		$this->assertSame(['c1' => 'p1', 'c1100' => 'p1100'], $children);
		$this->assertSame([500, 500, 100], array_map(static fn (array $query): int => count($query['parents']), $this->queries));
	}

	public function testALimitBoundsEachQueryAndStopsOnceMet(): void {
		$parents = array_map(static fn (int $i): string => 'p' . $i, range(1, 1100));
		$this->tableHolds(
			[
				['_uuid' => 'c1', 'parent' => 'p1'],
				['_uuid' => 'c2', 'parent' => 'p2'],
				['_uuid' => 'c600', 'parent' => 'p600'],
				['_uuid' => 'c601', 'parent' => 'p601'],
				['_uuid' => 'c1001', 'parent' => 'p1001'],
			]
		);

		$children = $this->reader()->childrenOf(level: new HierarchyLevel(table: 'or_t', parentColumn: 'parent', limit: 3), parentUuids: $parents);

		$this->assertSame(['c1' => 'p1', 'c2' => 'p2', 'c600' => 'p600'], $children);
		$this->assertCount(2, $this->queries, 'the third chunk is not read once the limit is met');
		$this->assertSame(3, $this->queries[0]['max']);
		$this->assertSame(1, $this->queries[1]['max']);
		$this->assertTrue($this->queries[0]['selfExcluded']);
	}

	/**
	 * The instance's tables and their columns, as information_schema answers them.
	 *
	 * @param list<array<string, string>> $rows  The information_schema rows.
	 * @param int                         $reads How many catalogue reads are expected.
	 *
	 * @return void
	 */
	private function catalogueHolds(array $rows, int $reads=1): void {
		$this->db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturn($result);
		$this->db->expects($this->exactly($reads))->method('prepare')
			->with($this->stringContains('table_schema = current_schema()'))
			->willReturn($statement);
	}

	public function testAColumnIsFoundOnAPrefixedTableWhateverItsCase(): void {
		$this->catalogueHolds(
			[
				['table_name' => 'oc_openregister_table_1_2', 'column_name' => 'Parent'],
				['TABLE_NAME' => 'oc_openregister_table_1_2', 'COLUMN_NAME' => '_uuid'],
				['table_name' => 'oc_openregister_table_1_3', 'column_name' => 'other'],
			],
			2
		);
		$reader = $this->reader();

		$this->assertTrue($reader->tableHasColumn(table: 'openregister_table_1_2', column: 'parent'));
		$this->assertTrue($reader->tableHasColumn(table: 'openregister_table_1_2', column: '_UUID'));
		$this->assertFalse($reader->tableHasColumn(table: 'openregister_table_1_2', column: 'other'));
		$this->assertFalse($reader->tableHasColumn(table: 'openregister_table_9_9', column: 'parent'));
	}

	public function testTheCatalogueIsReadOncePerTableUntilColumnsAreForgotten(): void {
		$this->catalogueHolds([['table_name' => 'openregister_table_1_2', 'column_name' => 'parent']], 2);
		$reader = $this->reader();

		$this->assertTrue($reader->tableHasColumn(table: 'openregister_table_1_2', column: 'parent'));
		$this->assertTrue($reader->tableHasColumn(table: 'openregister_table_1_2', column: 'parent'));
		$reader->forgetColumns();
		$this->assertTrue($reader->tableHasColumn(table: 'openregister_table_1_2', column: 'parent'), 'a forgotten table is read again');
	}

	public function testACatalogueThatCannotBeReadIsLoggedOnceAndHasNoColumns(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$this->db->expects($this->once())->method('prepare')->willThrowException(new RuntimeException('no access'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[HierarchyDescender] Could not read the columns of {table}; nothing is inherited this request',
			$this->callback(
				static fn (array $context): bool => $context['exception'] === 'no access' && $context['table'] === 'openregister_table_1_2'
			)
		);
		$reader = $this->reader();

		$this->assertFalse($reader->tableHasColumn(table: 'openregister_table_1_2', column: 'parent'));
		$this->assertFalse($reader->tableHasColumn(table: 'openregister_table_1_3', column: 'parent'));
	}
}
