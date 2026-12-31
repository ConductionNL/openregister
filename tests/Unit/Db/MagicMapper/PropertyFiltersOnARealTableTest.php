<?php

/**
 * Property and metadata filters run against a real table: the rows each one returns.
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchCore;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\SearchQueryHandlerServices;
use OCA\OpenRegister\Service\Object\SearchQueryLensServices;
use OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup;
use OCA\OpenRegister\Service\Object\SearchQueryTermServices;
use OCA\OpenRegister\Service\Object\SearchTrailServices;
use OCA\OpenRegister\Service\Object\ViewScopeApplier;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Service\SettingsService;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The zoeken-filteren field-filter scenarios, each run as the raw-SQL condition
 * the cross-table path emits against an in-memory sqlite table of `meldingen`,
 * asserting the rows that come back rather than the SQL text.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\SearchQueryHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQueryHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQueryLensServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQueryTermServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchTrailServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\ComparableFilterValue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\JsonArrayContainment::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchTables::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathFilter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\NullFilter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\QuotedSqlColumn::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\RawObjectFieldFilter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\TypedColumnRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\DottedParamTree::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SearchLenses::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SearchQueryParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SearchReferenceText::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SearchSchemaProbe::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SearchScopeFilters::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SearchedSchema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaRefInRegister::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
final class PropertyFiltersOnARealTableTest extends TestCase {

	/**
	 * The schema's declared properties.
	 */
	private const PROPERTIES = [
		'status'         => ['type' => 'string'],
		'bedrag'         => ['type' => 'number'],
		'afgehandeldOp'  => ['type' => 'string', 'format' => 'date'],
		'tags'           => ['type' => 'array'],
	];

	/**
	 * The in-memory table.
	 *
	 * @var PDO
	 */
	private PDO $pdo;


	/**
	 * Fill the table: five meldingen across two registers, two schemas and two owners.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (in_array('sqlite', PDO::getAvailableDrivers(), true) === false) {
			$this->markTestSkipped('pdo_sqlite is not available');
		}

		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->sqliteCreateFunction(
			'JSON_CONTAINS',
			static function (?string $target, string $candidate): int {
				$held = (array)json_decode((string)$target, true);
				foreach ((array)json_decode($candidate, true) as $wanted) {
					if (in_array($wanted, $held, true) === false) {
						return 0;
					}
				}

				return 1;
			},
			2
		);
		$this->pdo->exec('CREATE TABLE meldingen (name TEXT, status TEXT, bedrag NUMERIC, afgehandeld_op TEXT, tags TEXT, _register INTEGER, _schema INTEGER, _owner TEXT)');
		$rows = [
			['a', 'nieuw', 2500, null, '["overlast","geluid"]', 1, 2, 'admin'],
			['b', 'in_behandeling', 5000, null, '["parkeren"]', 1, 2, 'alice'],
			['c', 'in_behandeling', 7500, '2026-03-01', null, 1, 3, 'admin'],
			['d', 'afgehandeld', 10000, '2026-02-01', '["geluid"]', 2, 2, 'alice'],
			['e', 'afgehandeld', 12000, '2026-01-01', '[]', 3, 2, 'admin'],
		];
		$insert = $this->pdo->prepare('INSERT INTO meldingen VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
		foreach ($rows as $row) {
			$insert->execute($row);
		}
	}//end setUp()

	/**
	 * The search handler, on a MySQL-flavoured platform so its SQL runs on sqlite.
	 *
	 * @return MagicSearchHandler
	 */
	private function handler(): MagicSearchHandler {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$related = $this->createMock(RelatedRowQueryApplier::class);
		$related->method('mayReadProperty')->willReturn(true);

		return new MagicSearchHandler(
			core: new MagicSearchCore(
				db: $db,
				logger: $this->createMock(LoggerInterface::class),
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: $this->createMock(DateTimeNormalizer::class)
			),
			access: new MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $related
			)
		);
	}//end handler()

	/**
	 * The request layer that turns query parameters into the search query.
	 *
	 * @return SearchQueryHandler
	 */
	private function requestLayer(): SearchQueryHandler {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new SearchQueryHandler(
			new SearchQueryHandlerServices(
				schemas: new SearchQuerySchemaLookup(schemaMapper: $schemas),
				lenses: new SearchQueryLensServices(viewScope: $this->createMock(ViewScopeApplier::class), userSession: $session),
				terms: new SearchQueryTermServices(),
				trail: new SearchTrailServices(
					settingsService: $this->createMock(SettingsService::class),
					searchTrailService: $this->createMock(SearchTrailService::class),
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		);
	}//end requestLayer()

	/**
	 * The names of the rows a search query returns, property and `@self` filters ANDed.
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return string[]
	 */
	private function rows(array $query): array {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);
		$pdo        = $this->pdo;
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback(static fn ($value): string => $pdo->quote((string)$value));
		$run     = new ConditionSqlRun(query: $query, table: new MagicReadTable(schema: $schema), connection: $connection, isPostgres: false);
		$handler = $this->handler();

		$conditions = array_merge(
			(new ReflectionMethod(MagicSearchHandler::class, 'buildObjectFilterConditionsSql'))->invoke($handler, $run),
			(new ReflectionMethod(MagicSearchHandler::class, 'buildMetadataFilterConditionsSql'))->invoke($handler, $run)
		);
		$where = ($conditions === []) ? '1=1' : implode(' AND ', $conditions);

		return $this->pdo->query('SELECT name FROM meldingen WHERE '.$where.' ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
	}//end rows()

	/**
	 * `?status=in_behandeling` returns exactly the rows holding that status.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-exact-match-filter-on-a-string-property
	 *
	 * @return void
	 */
	public function testAnExactValueReturnsOnlyItsRows(): void {
		$this->assertSame(['b', 'c'], $this->rows(['status' => 'in_behandeling']));
	}//end testAnExactValueReturnsOnlyItsRows()

	/**
	 * `?status[]=nieuw&status[]=in_behandeling` returns the rows holding either.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-in-list-filter-for-multiple-values
	 *
	 * @return void
	 */
	public function testAListReturnsTheRowsHoldingAnyOfIt(): void {
		$this->assertSame(['a', 'b', 'c'], $this->rows(['status' => ['nieuw', 'in_behandeling']]));
	}//end testAListReturnsTheRowsHoldingAnyOfIt()

	/**
	 * `?bedrag_gte=5000&bedrag_lte=10000` rebuilds into one operator bag and returns the bounded rows.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-greater-than-and-less-than-range-filters
	 *
	 * @return void
	 */
	public function testSuffixedBoundsRebuildAndBoundTheRows(): void {
		$query = $this->requestLayer()->buildSearchQuery(['bedrag_gte' => '5000', 'bedrag_lte' => '10000'], 1, 2);

		$this->assertSame(['gte' => '5000', 'lte' => '10000'], $query['bedrag']);
		$this->assertSame(['b', 'c', 'd'], $this->rows(['bedrag' => $query['bedrag']]));
	}//end testSuffixedBoundsRebuildAndBoundTheRows()

	/**
	 * `?afgehandeldOp_isnull=true` returns the open rows and `=false` exactly the rest.
	 *
	 * The property `afgehandeldOp` is stored in the column `afgehandeld_op`. A request
	 * parameter spelled with the column name nests at its underscore (PHP mangles dots
	 * to underscores), so the request names the property.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-null-check-filter
	 *
	 * @return void
	 */
	public function testIsnullAndItsComplement(): void {
		$open = $this->requestLayer()->buildSearchQuery(['afgehandeldOp_isnull' => 'true'], 1, 2);
		$done = $this->requestLayer()->buildSearchQuery(['afgehandeldOp_isnull' => 'false'], 1, 2);

		$this->assertSame(['a', 'b'], $this->rows(['afgehandeldOp' => $open['afgehandeldOp']]));
		$this->assertSame(['c', 'd', 'e'], $this->rows(['afgehandeldOp' => $done['afgehandeldOp']]));
	}//end testIsnullAndItsComplement()

	/**
	 * A filter on a property the schema does not declare returns nothing, even beside a filter that matches.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-filter-on-non-existent-property-returns-empty-results
	 *
	 * @return void
	 */
	public function testAnUndeclaredPropertyReturnsNothing(): void {
		$this->assertSame([], $this->rows(['nonexistent' => 'somevalue', 'status' => 'nieuw']));
	}//end testAnUndeclaredPropertyReturnsNothing()

	/**
	 * `?tags=overlast` returns only the row whose list holds it.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-filter-on-array-property-with-single-value
	 *
	 * @return void
	 */
	public function testOneValueOnAListPropertyReturnsTheRowsHoldingIt(): void {
		$this->assertSame(['a'], $this->rows(['tags' => 'overlast']));
	}//end testOneValueOnAListPropertyReturnsTheRowsHoldingIt()

	/**
	 * `?tags[]=overlast&tags[]=parkeren` returns the rows holding either value.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-filter-on-array-property-with-multiple-values-or-logic
	 *
	 * @return void
	 */
	public function testSeveralValuesOnAListPropertyAreOred(): void {
		$this->assertSame(['a', 'b'], $this->rows(['tags' => ['overlast', 'parkeren']]));
	}//end testSeveralValuesOnAListPropertyAreOred()

	/**
	 * `?register=1&schema=2` lands in `@self` and returns that register's rows of that schema.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-filter-by-register-and-schema
	 *
	 * @return void
	 */
	public function testRegisterAndSchemaNarrowTogether(): void {
		$query = $this->requestLayer()->buildSearchQuery(['register' => '1', 'schema' => '2'], null, null);

		$this->assertSame('1', $query['@self']['register']);
		$this->assertSame('2', $query['@self']['schema']);
		$this->assertSame(['a', 'b'], $this->rows(['@self' => $query['@self']]));
	}//end testRegisterAndSchemaNarrowTogether()

	/**
	 * `?owner=admin` filters on the owner metadata column.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-filter-by-owner
	 *
	 * @return void
	 */
	public function testTheOwnerIsAMetadataFilter(): void {
		$this->assertSame(['a', 'c', 'e'], $this->rows(['@self' => ['owner' => 'admin']]));
	}//end testTheOwnerIsAMetadataFilter()

	/**
	 * A list of registers returns the rows in any of them.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-filter-by-multiple-registers-array
	 *
	 * @return void
	 */
	public function testSeveralRegistersAreAnInList(): void {
		$this->assertSame(['a', 'b', 'c', 'd', 'e'], $this->rows(['@self' => ['register' => [1, 2, 3]]]));
		$this->assertSame(['d', 'e'], $this->rows(['@self' => ['register' => [2, 3]]]));
	}//end testSeveralRegistersAreAnInList()
}//end class
