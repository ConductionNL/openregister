<?php

/**
 * `_search` on PostgreSQL also matches the stemmed form; on MySQL it is unchanged.
 *
 * The two inflection cases run the generated condition against a PostgreSQL
 * database named by OPENREGISTER_TEST_PGSQL_DSN (a PDO DSN), or Nextcloud's own
 * database when it runs on PostgreSQL ({@see LiveDatabaseDsn}), and are skipped
 * without one; the SQL cases run everywhere.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQL120Platform;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\SearchLeafScope;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Search\PropertySearchProfile;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCA\OpenRegister\Tests\Unit\Support\LiveDatabaseDsn;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

/**
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchLeafScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchLeaf::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchFolding::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchTermRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableFilterRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PropertySearchProfile::class)]
#[UsesClass(\OCA\OpenRegister\Service\DateTimeNormalizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTermParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTermLiteral::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTermNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTermSqlCompiler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTokenStream::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TokenizeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchSql::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\PatternedTermRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchedProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
final class MagicSearchDutchTest extends TestCase {

	/** @var PDO|null The live database of the running case, for tearDown. */
	private ?PDO $pdo = null;

	/** @var string The probe table the running case created. */
	private string $probe = '';

	protected function tearDown(): void {
		if ($this->pdo !== null && $this->probe !== '') {
			$this->pdo->exec('DROP TABLE IF EXISTS ' . $this->probe);
		}

		$this->pdo   = null;
		$this->probe = '';
		parent::tearDown();
	}

	/**
	 * Predicates the QueryBuilder path added.
	 *
	 * @var list<string>
	 */
	private array $captured = [];

	private function handler(string $platformClass, ?string $stored): MagicSearchHandler {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock($platformClass));
		$textSearch = null;
		if ($stored !== null) {
			$appConfig = $this->createMock(IAppConfig::class);
			$appConfig->method('getValueString')->willReturn($stored);
			$textSearch = new TextSearchConfiguration(db: $db, appConfig: $appConfig);
		}

		return new MagicSearchHandler(
			core: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
				db: $db,
				logger: new NullLogger(),
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: new DateTimeNormalizer(new NullLogger())
			),
			access: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $this->createMock(RelatedRowQueryApplier::class)
			),
			columns: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns(
				searchProfile: new PropertySearchProfile()
			),
			settings: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings(
				textSearch: $textSearch
			)
		);
	}

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties([
			'toelichting' => ['type' => 'string'],
			'datum'       => ['type' => 'string', 'format' => 'date'],
		]);

		return $schema;
	}

	/**
	 * The UNION-path condition, quoted by $quote.
	 */
	private function unionSql(MagicSearchHandler $handler, string $search, bool $isPostgres, callable $quote): string {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback($quote);
		$scope = new SearchLeafScope(schema: $this->schema(), isPostgres: $isPostgres);
		$scope->connection = $connection;
		$scope->stemming = (new ReflectionMethod(MagicSearchHandler::class, 'stemmingConfiguration'))->invoke($handler, $isPostgres);

		return (string)(new ReflectionMethod(MagicSearchHandler::class, 'buildSearchConditionSql'))->invoke($handler, $search, $scope);
	}

	/**
	 * The QueryBuilder-path predicates for one term.
	 */
	private function queryBuilderSql(MagicSearchHandler $handler, string $search): string {
		$this->captured = [];
		$composite = $this->createMock(ICompositeExpression::class);
		$composite->method('add')->willReturnCallback(function (mixed $part) use ($composite): ICompositeExpression {
			$this->captured[] = (string)$part;
			return $composite;
		});
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('orX')->willReturn($composite);
		$expr->method('like')->willReturnCallback(static fn ($column, $value): string => "like({$column},{$value})");
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createFunction')->willReturnCallback(static fn (string $sql): string => $sql);
		$qb->method('createNamedParameter')->willReturnCallback(static fn ($value): string => ':p' . md5((string)$value));

		(new ReflectionMethod(MagicSearchHandler::class, 'applyFullTextSearch'))->invoke(
			$handler,
			new TableFilterRun(qb: $qb, query: ['_search' => $search], table: new MagicReadTable(schema: $this->schema())),
			false
		);

		return implode(' || ', $this->captured);
	}

	/**
	 * A live PostgreSQL database holding one magic-table-shaped table, or a skip.
	 */
	private function liveDatabase(): PDO {
		if ($this->pdo !== null) {
			return $this->pdo;
		}

		$dsn = LiveDatabaseDsn::pgsql();
		if ($dsn === null) {
			$this->markTestSkipped('OPENREGISTER_TEST_PGSQL_DSN names no PostgreSQL database and Nextcloud does not run on one.');
		}

		[$user, $password] = LiveDatabaseDsn::credentials();
		$pdo               = new PDO($dsn, $user, $password);
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		// A plain table under a name of its own, dropped in tearDown: Nextcloud's
		// own database role, which LiveDatabaseDsn may lend, cannot create
		// temporary tables.
		$this->probe = 'or_dutch_probe_' . bin2hex(random_bytes(4));
		$this->pdo   = $pdo;
		$pdo->exec('CREATE TABLE ' . $this->probe . ' (_name varchar(255), _description text, _summary text, toelichting text, datum varchar(32))');
		$pdo->exec('INSERT INTO ' . $this->probe . " (_name, toelichting) VALUES ('Omgevingsvergunning bouwen Dorpsstraat', NULL), ('Kapmelding', 'Er zijn vergunningen verleend.'), ('Dakkapel', 'Een vergunning is nodig.'), ('Iets anders', 'Niets')");

		return $pdo;
	}

	/**
	 * The names the UNION-path condition selects on the live database.
	 *
	 * @return list<string>
	 */
	private function liveNames(string $search): array {
		$pdo = $this->liveDatabase();
		$sql = $this->unionSql(
			handler: $this->handler(platformClass: PostgreSQL120Platform::class, stored: 'dutch'),
			search: $search,
			isPostgres: true,
			quote: static fn ($value): string => $pdo->quote((string)$value)
		);

		return $pdo->query('SELECT _name FROM ' . $this->probe . ' WHERE ' . $sql . ' ORDER BY _name')->fetchAll(PDO::FETCH_COLUMN);
	}

	public function testAnInflectedFormFindsItsBase(): void {
		$this->assertSame(['Omgevingsvergunning bouwen Dorpsstraat'], $this->liveNames(search: 'omgevingsvergunningen'));
	}

	public function testTheBaseFindsTheInflectedForm(): void {
		// The substring match already took `vergunning` to `vergunningen` and
		// into the compound; the stemmed arm must keep all of them.
		$this->assertSame(['Dakkapel', 'Kapmelding', 'Omgevingsvergunning bouwen Dorpsstraat'], $this->liveNames(search: 'vergunning'));
		// The reverse is what is new: `vergunningen` finds the base form in a
		// property. A compound is not split, so the Omgevingsvergunning is not found.
		$this->assertSame(['Dakkapel', 'Kapmelding'], $this->liveNames(search: 'vergunningen'));
	}

	public function testMysqlSqlIsUnchanged(): void {
		$quote = static fn ($value): string => "'" . $value . "'";
		$withSetting    = $this->handler(platformClass: MySQL80Platform::class, stored: 'dutch');
		$withoutSetting = $this->handler(platformClass: MySQL80Platform::class, stored: null);

		$this->assertSame(
			$this->unionSql(handler: $withoutSetting, search: 'vergunningen', isPostgres: false, quote: $quote),
			$this->unionSql(handler: $withSetting, search: 'vergunningen', isPostgres: false, quote: $quote)
		);
		$this->assertStringNotContainsString('to_tsvector', $this->unionSql(handler: $withSetting, search: 'vergunningen', isPostgres: false, quote: $quote));
		$this->assertSame($this->queryBuilderSql(handler: $withoutSetting, search: 'vergunningen'), $this->queryBuilderSql(handler: $withSetting, search: 'vergunningen'));
	}

	public function testPostgresOrsTheStemmedArmOnTheUnionPath(): void {
		$sql = $this->unionSql(
			handler: $this->handler(platformClass: PostgreSQL120Platform::class, stored: 'dutch'),
			search: 'vergunningen',
			isPostgres: true,
			quote: static fn ($value): string => "'" . $value . "'"
		);

		$this->assertStringContainsString(
			" OR to_tsvector('dutch', COALESCE(CAST(_name AS TEXT), '') || ' ' || COALESCE(CAST(_description AS TEXT), '') || ' ' || COALESCE(CAST(_summary AS TEXT), '')) @@ plainto_tsquery('dutch', 'vergunningen')",
			$sql
		);
		$this->assertStringContainsString("to_tsvector('dutch', COALESCE(CAST(\"toelichting\" AS TEXT), '')) @@ plainto_tsquery('dutch', 'vergunningen')", $sql);
		$this->assertStringNotContainsString('"datum" AS TEXT', $sql);
		$this->assertStringContainsString("ILIKE '%vergunningen%'", $sql);
	}

	public function testPostgresAddsTheStemmedArmOnTheQueryBuilderPath(): void {
		$sql = $this->queryBuilderSql(handler: $this->handler(platformClass: PostgreSQL120Platform::class, stored: 'dutch'), search: 'vergunningen');
		$term = ':p' . md5('vergunningen');

		$this->assertStringContainsString("to_tsvector('dutch', COALESCE(CAST(t._name AS TEXT), '') || ' ' || COALESCE(CAST(t._description AS TEXT), '') || ' ' || COALESCE(CAST(t._summary AS TEXT), '')) @@ plainto_tsquery('dutch', {$term})", $sql);
		$this->assertStringContainsString("to_tsvector('dutch', COALESCE(CAST(t.\"toelichting\" AS TEXT), '')) @@ plainto_tsquery('dutch', {$term})", $sql);
	}

	public function testAParsedTermKeepsItsCompiledMeaning(): void {
		$sql = $this->unionSql(
			handler: $this->handler(platformClass: PostgreSQL120Platform::class, stored: 'dutch'),
			search: 'vergunning AND NOT kap',
			isPostgres: true,
			quote: static fn ($value): string => "'" . $value . "'"
		);

		$this->assertStringNotContainsString('to_tsvector', $sql);
	}

	public function testTheSimpleConfigurationAddsNoArm(): void {
		$sql = $this->queryBuilderSql(handler: $this->handler(platformClass: PostgreSQL120Platform::class, stored: 'simple'), search: 'vergunningen');

		$this->assertStringNotContainsString('to_tsvector', $sql);
	}
}
