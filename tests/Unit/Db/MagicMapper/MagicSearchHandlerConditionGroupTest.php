<?php

/**
 * The `_where` condition tree on both filter paths of MagicSearchHandler:
 * each leaf builds through the flat filter's own condition code, groups wrap
 * them in AND or OR, the whole tree is one expression, and a leaf the schema
 * cannot answer is refused with its node path.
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
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ConditionGroupException;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionGroup::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionGroupParser::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionLeaf::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\FieldComparison::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ObjectFieldFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ObjectFilterRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RawObjectFieldFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableFilterRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TypedColumnRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ConditionGroupException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Support\FilterParams::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NullFilter::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\ComparableFilterValue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionNodePosition::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchTables::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
class MagicSearchHandlerConditionGroupTest extends TestCase {

	private const PROPERTIES = [
		'place'    => ['type' => 'string'],
		'industry' => ['type' => 'string'],
		'secret'   => ['type' => 'object'],
		'sealed'   => ['type' => 'string', 'x-openregister-encrypted' => true],
	];

	private const TREE = [
		'type'     => 'AND',
		'children' => [
			['field' => 'place', 'operator' => 'eq', 'value' => 'Zuiddrecht'],
			[
				'type'     => 'OR',
				'children' => [
					['field' => 'industry', 'operator' => 'eq', 'value' => 'horeca'],
					['field' => 'industry', 'operator' => 'eq', 'value' => 'detailhandel'],
				],
			],
		],
	];

	/** @var string[] */
	private array $captured = [];

	private function handler(): MagicSearchHandler {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$relatedRows = $this->createMock(RelatedRowQueryApplier::class);
		$relatedRows->method('mayReadProperty')->willReturnCallback(static fn (Schema $schema, string $property): bool => $property !== 'secret');

		return new MagicSearchHandler(
			core: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
				db: $db,
				logger: $this->createMock(LoggerInterface::class),
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: $this->createMock(DateTimeNormalizer::class)
			),
			access: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $relatedRows
			)
		);
	}

	private function table(): MagicReadTable {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);
		return new MagicReadTable(schema: $schema);
	}

	private function queryBuilder(): IQueryBuilder {
		$expr = $this->createMock(IExpressionBuilder::class);
		foreach (['eq', 'in'] as $operator) {
			$expr->method($operator)->willReturnCallback(static fn ($column, $value): string => "{$operator}({$column},{$value})");
		}

		$expr->method('andX')->willReturnCallback(static fn (...$parts): ICompositeExpression => self::composite(type: 'AND', parts: $parts));
		$expr->method('orX')->willReturnCallback(static fn (...$parts): ICompositeExpression => self::composite(type: 'OR', parts: $parts));

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('getColumnName')->willReturnArgument(0);
		$qb->method('expr')->willReturn($expr);
		$qb->method('getColumnName')->willReturnCallback(static fn (string $column, string $alias = ''): string => $column);
		$qb->method('createNamedParameter')->willReturnCallback(static fn ($value): string => ':' . json_encode($value));
		$qb->method('andWhere')->willReturnCallback(
			function (...$predicates) use ($qb) {
				foreach ($predicates as $predicate) {
					$this->captured[] = (string)$predicate;
				}

				return $qb;
			}
		);

		return $qb;
	}

	/**
	 * A composite expression that renders as TYPE(part;part).
	 *
	 * @param string       $type  AND or OR.
	 * @param array<mixed> $parts The parts.
	 *
	 * @return ICompositeExpression
	 */
	private static function composite(string $type, array $parts): ICompositeExpression {
		return new class ($type . '(' . implode(';', array_map('strval', $parts)) . ')') implements ICompositeExpression {
			public function __construct(private readonly string $rendered) {
			}

			public function addMultiple(array $parts = []): ICompositeExpression {
				return $this;
			}

			public function add($part): ICompositeExpression {
				return $this;
			}

			public function count(): int {
				return 1;
			}

			public function getType(): string {
				return '';
			}

			public function __toString(): string {
				return $this->rendered;
			}
		};
	}

	/**
	 * What the QueryBuilder path adds for a query.
	 *
	 * @param array<string, mixed> $query The request query.
	 *
	 * @return string[]
	 */
	private function builder(array $query): array {
		$this->captured = [];
		(new ReflectionMethod(MagicSearchHandler::class, 'applyContentFilters'))->invoke(
			$this->handler(),
			new TableFilterRun(qb: $this->queryBuilder(), query: $query, table: $this->table())
		);

		return $this->captured;
	}

	/**
	 * What the raw-SQL path builds for a query.
	 *
	 * @param array<string, mixed> $query The request query.
	 *
	 * @return string[]
	 */
	private function raw(array $query): array {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback(static fn ($value): string => "'" . (string)$value . "'");

		return (new ReflectionMethod(MagicSearchHandler::class, 'buildObjectFilterConditionsSql'))->invoke(
			$this->handler(),
			new ConditionSqlRun(query: $query, table: $this->table(), connection: $connection, isPostgres: true)
		);
	}

	public function testTheTreeIsOneExpressionOfTheFlatFiltersOwnConditions(): void {
		$place  = $this->builder(['place' => 'Zuiddrecht'])[0];
		$horeca = $this->builder(['industry' => 'horeca'])[0];
		$retail = $this->builder(['industry' => 'detailhandel'])[0];

		$this->assertSame(["AND({$place};OR({$horeca};{$retail}))"], $this->builder(['_where' => json_encode(self::TREE)]));
		$this->assertSame(["AND({$place};OR({$horeca};{$retail}))"], $this->builder(['_where' => self::TREE]), 'a POST body carries it decoded');
	}

	public function testTheTreeIsAddedAfterTheFlatFilters(): void {
		$captured = $this->builder(['place' => 'Utrecht', '_where' => ['type' => 'OR', 'children' => [['field' => 'industry', 'operator' => 'eq', 'value' => 'horeca']]]]);

		$this->assertCount(2, $captured);
		$this->assertSame($this->builder(['place' => 'Utrecht'])[0], $captured[0]);
		$this->assertStringStartsWith('OR(', $captured[1]);
	}

	public function testALeafOnAPropertyTheCallerMayNotReadMatchesNothing(): void {
		$this->assertSame(['OR(1 = 0)'], $this->builder(['_where' => ['type' => 'OR', 'children' => [['field' => 'secret.name', 'operator' => 'eq', 'value' => 'x']]]]));
	}

	public function testWithoutATreeNothingChanges(): void {
		$this->assertSame($this->builder(['place' => 'Utrecht']), $this->builder(['place' => 'Utrecht', '_where' => '']));
		$this->assertSame($this->raw(['place' => 'Utrecht']), $this->raw(['place' => 'Utrecht', '_where' => null]));
	}

	public function testTheRawPathJoinsTheSameLeavesInParentheses(): void {
		$place  = $this->raw(['place' => 'Zuiddrecht'])[0];
		$horeca = $this->raw(['industry' => 'horeca'])[0];
		$retail = $this->raw(['industry' => 'detailhandel'])[0];

		$this->assertSame(["(({$place}) AND (({$horeca}) OR ({$retail})))"], $this->raw(['_where' => json_encode(self::TREE)]));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedLeaves(): array {
		return [
			'undeclared' => [['field' => 'nope', 'operator' => 'eq', 'value' => 'x'], 'The schema does not declare the property nope'],
			'encrypted'  => [['field' => 'sealed', 'operator' => 'eq', 'value' => 'x'], 'The property sealed is encrypted and cannot be filtered'],
			'metadata'   => [['field' => '@self.owner', 'operator' => 'eq', 'value' => 'x'], 'A _where leaf on a metadata column is not supported yet: @self.owner'],
		];
	}

	/**
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-an-unknown-property
	 *
	 * @param array<string, mixed> $leaf    The refused leaf.
	 * @param string               $message The refusal.
	 */
	#[DataProvider('refusedLeaves')]
	public function testALeafTheSchemaCannotAnswerIsRefusedWithItsPathOnBothPaths(array $leaf, string $message): void {
		$tree = ['type' => 'AND', 'children' => [['field' => 'place', 'operator' => 'eq', 'value' => 'x'], ['type' => 'OR', 'children' => [$leaf]]]];
		foreach (['builder', 'raw'] as $path) {
			$this->captured = [];
			try {
				$this->{$path}(['_where' => $tree]);
				$this->fail($path . ': the leaf must be refused');
			} catch (ConditionGroupException $e) {
				$this->assertSame(['error' => $message, 'path' => '$.children[1].children[0]'], $e->toResponseBody(), $path);
				$this->assertNotContains('AND', array_map(static fn (string $c): string => substr($c, 0, 3), $this->captured), $path);
			}
		}
	}
	/**
	 * The spec's tree run against a real table: AND(place eq Zuiddrecht, OR(industry in [horeca], industry in [detailhandel])).
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-one-property-or-one-of-two-others
	 *
	 * @return void
	 */
	public function testOnARealTableTheTreeReturnsTheSevenZuiddrechtClients(): void {
		if (in_array('sqlite', \PDO::getAvailableDrivers(), true) === false) {
			$this->markTestSkipped('pdo_sqlite is not available');
		}

		$pdo = new \PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE clients (place TEXT, industry TEXT)');
		$rows = [['Zuiddrecht', 'horeca', 4], ['Zuiddrecht', 'detailhandel', 3], ['Zuiddrecht', 'bouw', 5], ['Noordrecht', 'horeca', 6]];
		foreach ($rows as [$place, $industry, $count]) {
			for ($i = 0; $i < $count; $i++) {
				$pdo->exec("INSERT INTO clients VALUES ('{$place}', '{$industry}')");
			}
		}

		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback(static fn ($value): string => $pdo->quote((string)$value));
		$tree = [
			'type'     => 'AND',
			'children' => [
				['field' => 'place', 'operator' => 'eq', 'value' => 'Zuiddrecht'],
				[
					'type'     => 'OR',
					'children' => [
						['field' => 'industry', 'operator' => 'in', 'value' => ['horeca']],
						['field' => 'industry', 'operator' => 'in', 'value' => ['detailhandel']],
					],
				],
			],
		];
		$conditions = (new ReflectionMethod(MagicSearchHandler::class, 'buildObjectFilterConditionsSql'))->invoke(
			$this->handler(),
			new ConditionSqlRun(query: ['_where' => $tree], table: $this->table(), connection: $connection, isPostgres: false)
		);
		$this->assertCount(1, $conditions);

		$found = $pdo->query('SELECT industry, COUNT(*) FROM clients WHERE '.$conditions[0].' GROUP BY industry ORDER BY industry')->fetchAll(\PDO::FETCH_KEY_PAIR);

		$this->assertSame(['detailhandel' => 3, 'horeca' => 4], array_map('intval', $found));
		$this->assertSame(7, array_sum($found));
	}
}
