<?php

/**
 * Free-text `_search` on a list property that declares a match type.
 *
 * A case's former references (`[{application, reference}]`, matchType exact)
 * must answer to one whole reference on both the operator-free and the parsed
 * path, and the parsed path must not compare a JSON column with '' on
 * PostgreSQL (that was a 500).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\StructuredValuePattern;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;
use OCA\OpenRegister\Db\MagicMapper\WhereClauseRequest;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Search\PropertySearchProfile;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler
 * @covers \OCA\OpenRegister\Db\MagicMapper\StructuredValuePattern
 */
class MagicSearchHandlerListPropertySearchTest extends TestCase {

	private const PROPERTIES = [
		'title' => ['type' => 'string'],
		'formerReferences' => [
			'type' => 'array',
			'matchType' => 'exact',
			'items' => ['type' => 'object'],
		],
		'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
	];

	/**
	 * Captured QueryBuilder predicates.
	 *
	 * @var array<int, string>
	 */
	private array $captured = [];

	/**
	 * An operator-free term reads the list as text and looks for the whole
	 * reference as one quoted JSON value.
	 *
	 * @return void
	 */
	public function testAnOperatorFreeTermFindsOneWholeValueInAList(): void {
		$pg = implode("\n", $this->queryBuilderSql(isPostgres: true, search: 'WOO-2026-001'));
		$this->assertStringContainsString('like(LOWER(t."former_references"::text),', $pg);
		$this->assertStringContainsString(json_encode('%"woo-2026-001"%'), $pg);

		$mysql = implode("\n", $this->queryBuilderSql(isPostgres: false, search: 'WOO-2026-001'));
		$this->assertStringContainsString('like(LOWER(CAST(t.`former_references` AS CHAR)),', $mysql);

		// A list without a declared match type stays out, as before.
		$this->assertStringNotContainsString('tags', $pg);
	}//end testAnOperatorFreeTermFindsOneWholeValueInAList()

	/**
	 * A parsed term casts the JSON column to text on PostgreSQL instead of
	 * comparing it with '' (invalid json: the 500).
	 *
	 * @return void
	 */
	public function testAParsedTermCastsTheListToTextOnPostgres(): void {
		$pg = implode("\n", $this->queryBuilderSql(isPostgres: true, search: 'WOO-2026-X*'));
		$this->assertStringContainsString('LOWER(COALESCE(t."former_references"::text, \'\')) LIKE', $pg);
		$this->assertStringNotContainsString('COALESCE(t."former_references", \'\')', $pg);
		$this->assertStringContainsString(json_encode('%"woo-2026-x"%'), $pg);

		$union = implode("\n", $this->unionSql(isPostgres: true, search: 'WOO-2026-X*'));
		$this->assertStringContainsString('COALESCE("former_references"::text, \'\') ILIKE \'%"woo-2026-x"%\'', $union);
	}//end testAParsedTermCastsTheListToTextOnPostgres()

	/**
	 * The shaped patterns: exact is one whole quoted value, prefix its start,
	 * a quote in the term is matched as JSON writes it, a text property and a
	 * full-text match type keep their own pattern.
	 *
	 * @return void
	 */
	public function testTheStructuredPatterns(): void {
		$list = ['type' => 'array', 'matchType' => 'exact'];
		$this->assertSame('%"woo-1"%', StructuredValuePattern::pattern(matchType: 'exact', literal: 'WOO-1', property: $list));
		$this->assertSame('%"woo-1%', StructuredValuePattern::pattern(matchType: 'prefix', literal: 'WOO-1', property: $list));
		$this->assertSame('%"a\\\\"b"%', StructuredValuePattern::pattern(matchType: 'exact', literal: 'a"b', property: $list));
		$this->assertSame('%"x\\_1"%', StructuredValuePattern::pattern(matchType: 'exact', literal: 'x_1', property: ['type' => 'object']));
		$this->assertNull(StructuredValuePattern::pattern(matchType: 'exact', literal: 'x', property: ['type' => 'string']));
		$this->assertNull(StructuredValuePattern::pattern(matchType: 'fulltext', literal: 'x', property: $list));

		$this->assertTrue(StructuredValuePattern::needsTextCast(property: ['type' => 'boolean']));
		$this->assertFalse(StructuredValuePattern::needsTextCast(property: ['type' => 'string']));
		$this->assertFalse(StructuredValuePattern::needsTextCast(property: []));
	}//end testTheStructuredPatterns()

	/**
	 * The UNION-path conditions for one search.
	 *
	 * @param bool   $isPostgres Whether the platform is PostgreSQL.
	 * @param string $search     The search term.
	 *
	 * @return array<int, string> The conditions.
	 */
	private function unionSql(bool $isPostgres, string $search): array {
		$request = new WhereClauseRequest(
			query: ['_search' => $search],
			table: new MagicReadTable(schema: $this->schema()),
			existingColumns: null
		);

		return $this->handler(isPostgres: $isPostgres, fuzzy: false)->buildWhereClause(request: $request);
	}//end unionSql()

	/**
	 * The QueryBuilder-path predicates for one search.
	 *
	 * @param bool   $isPostgres Whether the platform is PostgreSQL.
	 * @param string $search     The search term.
	 *
	 * @return array<int, string> The captured predicates.
	 */
	private function queryBuilderSql(bool $isPostgres, string $search): array {
		$this->captured = [];
		$method = new ReflectionMethod(MagicSearchHandler::class, 'applyFullTextSearch');
		$run    = new TableFilterRun(
			qb: $this->queryBuilder(),
			query: ['_search' => $search],
			table: new MagicReadTable(schema: $this->schema())
		);
		$method->invoke($this->handler(isPostgres: $isPostgres, fuzzy: false), $run, false);

		return $this->captured;
	}//end queryBuilderSql()

	/**
	 * The schema under search.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);

		return $schema;
	}//end schema()

	/**
	 * A handler on the given platform whose pg_trgm probe answers $fuzzy.
	 *
	 * @param bool $isPostgres Whether the platform is PostgreSQL.
	 * @param bool $fuzzy      What the pg_trgm probe answers.
	 *
	 * @return MagicSearchHandler The handler.
	 */
	private function handler(bool $isPostgres, bool $fuzzy): MagicSearchHandler {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('quote')->willReturnCallback(static fn ($value): string => "'" . (string) $value . "'");

		$queryBuilder = $this->createMock(IQueryBuilder::class);
		$queryBuilder->method('getConnection')->willReturn($connection);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($queryBuilder);
		$platform = new MySQLPlatform();
		if ($isPostgres === true) {
			$platform = new PostgreSQLPlatform();
		}

		$db->method('getDatabasePlatform')->willReturn($platform);

		$rbac = $this->createMock(MagicRbacHandler::class);
		$rbac->method('buildRbacConditionsSql')->willReturn(['bypass' => true, 'conditions' => []]);

		$organisation = $this->createMock(MagicOrganizationHandler::class);
		$organisation->method('resolveOrganizationScope')->willReturn(['mode' => MagicOrganizationHandler::SCOPE_ALL]);

		$handler = new MagicSearchHandler(
			$db,
			$this->createMock(LoggerInterface::class),
			$rbac,
			$organisation,
			new SchemaTypeConverter(),
			$this->createMock(DateTimeNormalizer::class),
			relatedRows: $this->createMock(RelatedRowQueryApplier::class),
			searchProfile: new PropertySearchProfile()
		);
		$probe = new \OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe(
			$this->createMock(IDBConnection::class),
			$this->createMock(LoggerInterface::class)
		);
		(new ReflectionProperty($probe, 'available'))->setValue($probe, $fuzzy);
		(new ReflectionProperty(MagicSearchHandler::class, 'trgmProbe'))->setValue($handler, $probe);

		// The historical comparison: accent folding unavailable on both platforms.
		$unaccent = new \OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe(
			$this->createMock(IDBConnection::class),
			$this->createMock(LoggerInterface::class)
		);
		(new ReflectionProperty($unaccent, 'reason'))->setValue($unaccent, \OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::REASON_UNSUPPORTED);
		(new ReflectionProperty(MagicSearchHandler::class, 'unaccentProbe'))->setValue($handler, $unaccent);

		return $handler;
	}//end handler()

	/**
	 * A builder that renders every predicate it is given.
	 *
	 * @return IQueryBuilder The builder.
	 */
	private function queryBuilder(): IQueryBuilder {
		$params = 0;
		$expr = $this->createMock(IExpressionBuilder::class);
		$composite = $this->createMock(ICompositeExpression::class);
		$composite->method('add')->willReturnCallback(
			function (mixed $part) use ($composite): ICompositeExpression {
				$this->captured[] = 'or: ' . (string) $part;
				return $composite;
			}
		);
		$expr->method('orX')->willReturn($composite);
		$expr->method('like')->willReturnCallback(static fn ($column, $value): string => "like({$column},{$value})");

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createFunction')->willReturnCallback(static fn (string $sql): string => $sql);
		$qb->method('createNamedParameter')->willReturnCallback(
			static function ($value) use (&$params): string {
				$params++;
				return ":p{$params}=" . json_encode($value);
			}
		);
		$qb->method('andWhere')->willReturnCallback(
			function (...$predicates) use ($qb) {
				foreach ($predicates as $predicate) {
					if (is_string($predicate) === false) {
						$this->captured[] = 'and: composite';
						continue;
					}

					$this->captured[] = 'and: ' . $predicate;
				}

				return $qb;
			}
		);

		return $qb;
	}//end queryBuilder()
}//end class
