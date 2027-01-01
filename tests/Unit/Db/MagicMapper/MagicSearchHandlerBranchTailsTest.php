<?php

/**
 * The small branch tails of MagicSearchHandler: the fallbacks and refusals each
 * private builder takes when its input is empty, degenerate or unsupported.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQL80Platform;
use OCA\OpenRegister\Db\MagicMapper\ChildCountQuery;
use OCA\OpenRegister\Db\MagicMapper\ConditionGroup;
use OCA\OpenRegister\Db\MagicMapper\ConditionLeaf;
use OCA\OpenRegister\Db\MagicMapper\ObjectFilterRun;
use OCA\OpenRegister\Db\MagicMapper\PatternedTermRun;
use OCA\OpenRegister\Db\MagicMapper\SearchedProperty;
use OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun;
use OCA\OpenRegister\Db\MagicMapper\LifecycleColumns;
use OCA\OpenRegister\Db\MagicMapper\DraftListRequest;
use OCA\OpenRegister\Db\MagicMapper\FieldOrder;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\QuotedSqlColumn;
use OCA\OpenRegister\Db\MagicMapper\ObjectFieldColumn;
use OCA\OpenRegister\Db\MagicMapper\RawObjectFieldFilter;
use OCA\OpenRegister\Db\MagicMapper\SearchFolding;
use OCA\OpenRegister\Db\MagicMapper\SearchLeafRun;
use OCA\OpenRegister\Db\MagicMapper\SearchLeafScope;
use OCA\OpenRegister\Db\MagicMapper\SearchTermRun;
use OCA\OpenRegister\Db\MagicMapper\SortRequest;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;
use OCA\OpenRegister\Db\MagicMapper\TableQuery;
use OCA\OpenRegister\Db\MagicMapper\TableSearch;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionGroup::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionLeaf::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NullFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ObjectFilterRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DraftListRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\LifecycleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\QuotedSqlColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RelationFieldMatch::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RegistryLens::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchFolding::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchLeaf::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchLeafRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchLeafScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchTermRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SortRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableFilterRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\DateTimeNormalizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftListLens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTermNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTermParser::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\BoundQueryColumn::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\ChildCountQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\FieldOrder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\PatternedTermRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchedProperty::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RawObjectFieldFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableSearch::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\JsonArrayContainment::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchTables::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrderParameter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register\RegisterLanguages::class)]
final class MagicSearchHandlerBranchTailsTest extends TestCase {

	private RelatedRowQueryApplier&MockObject $relatedRows;

	private MagicSearchHandler $handler;

	protected function setUp(): void {
		$logger            = $this->createMock(LoggerInterface::class);
		$this->relatedRows = $this->createMock(RelatedRowQueryApplier::class);
		$db                = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(MySQL80Platform::class));
		$this->handler     = new MagicSearchHandler(
			core: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
				db: $db,
				logger: $logger,
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: new DateTimeNormalizer($logger)
			),
			access: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $this->relatedRows
			)
		);
	}//end setUp()

	private function call(string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(MagicSearchHandler::class, $method))->invoke($this->handler, ...$args);
	}//end call()

	private function quotingConnection(): object {
		return new class {
			public function quote(string $value): string {
				return "'" . $value . "'";
			}//end quote()
		};
	}//end quotingConnection()

	private function schema(array $properties = []): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		return $schema;
	}//end schema()

	public function testAListElementPatternFollowsTheMatchType(): void {
		$this->assertSame('%"ab"%', $this->call('listElementPattern', PropertySearchProfileInterface::MATCH_EXACT, 'ab'));
		$this->assertSame('%"ab%', $this->call('listElementPattern', PropertySearchProfileInterface::MATCH_PREFIX, 'ab'));
		$this->assertNull($this->call('listElementPattern', PropertySearchProfileInterface::MATCH_FULLTEXT, 'ab'));
	}//end testAListElementPatternFollowsTheMatchType()

	public function testNoConditionsJoinToAConditionThatAlwaysHolds(): void {
		$this->assertSame('1=1', $this->call('joinedSql', [], ' AND '));
		$this->assertSame('(a OR b)', $this->call('joinedSql', ['a', 'b'], ' OR '));
	}//end testNoConditionsJoinToAConditionThatAlwaysHolds()

	public function testAnAlreadyParsedConditionGroupIsReturnedAsIs(): void {
		$group = new ConditionGroup(type: ConditionGroup::TYPE_OR, children: [], path: '_where');

		$this->assertSame($group, $this->call('conditionGroupOf', $group));
		$this->assertNull($this->call('conditionGroupOf', ''));
	}//end testAnAlreadyParsedConditionGroupIsReturnedAsIs()

	public function testAMetadataBagCombinesInNotInAndIsNull(): void {
		$column = new QuotedSqlColumn(name: 't._owner', connection: $this->quotingConnection());

		$conditions = $this->call('metadataBagConditionsSql', $column, ['in' => 'alice', 'notIn' => ['bob', 'carol'], 'isnull' => 'true']);

		$this->assertSame(
			["t._owner IN ('alice')", "t._owner NOT IN ('bob', 'carol')", 't._owner IS NULL'],
			$conditions
		);
	}//end testAMetadataBagCombinesInNotInAndIsNull()

	public function testAnIsNullFalseBagAsksForAValue(): void {
		$column = new QuotedSqlColumn(name: 't._owner', connection: $this->quotingConnection());

		$this->assertSame(['t._owner IS NOT NULL'], $this->call('metadataBagConditionsSql', $column, ['isnull' => 'false']));
	}//end testAnIsNullFalseBagAsksForAValue()

	public function testEmptyInMatchesNothingAndEmptyNotInExcludesNothing(): void {
		$column = new QuotedSqlColumn(name: 't._owner', connection: $this->quotingConnection());

		$this->assertSame(['1 = 0'], $this->call('metadataBagConditionsSql', $column, ['in' => [], 'notIn' => []]));
	}//end testEmptyInMatchesNothingAndEmptyNotInExcludesNothing()

	public function testTheRegisterIdIsReadFromAnIntOrADigitString(): void {
		$this->assertSame(7, $this->call('registerIdFromQuery', ['register' => 7]));
		$this->assertSame(8, $this->call('registerIdFromQuery', ['register' => '8']));
		$this->assertNull($this->call('registerIdFromQuery', ['register' => 'eight']));
	}//end testTheRegisterIdIsReadFromAnIntOrADigitString()

	public function testOneArrayFilterValueIsOneContainmentCheck(): void {
		$this->assertSame("COALESCE(t.tags, '[]')::jsonb @> '[\"red\"]'::jsonb", $this->call('buildArrayPropertyConditionSql', $this->tagsField(isPostgres: true), 'red'));
		$this->assertSame("JSON_CONTAINS(COALESCE(t.tags, '[]'), '[\"red\"]')", $this->call('buildArrayPropertyConditionSql', $this->tagsField(isPostgres: false), ['red']));
	}//end testOneArrayFilterValueIsOneContainmentCheck()

	public function testAnEmptyOrNullArrayFilterChecksForAnEmptyString(): void {
		$column = $this->tagsField(isPostgres: false);

		$this->assertSame("JSON_CONTAINS(COALESCE(t.tags, '[]'), '[\"\"]')", $this->call('buildArrayPropertyConditionSql', $column, []));
		$this->assertSame("JSON_CONTAINS(COALESCE(t.tags, '[]'), '[\"\"]')", $this->call('buildArrayPropertyConditionSql', $column, null));
		$this->assertSame("JSON_CONTAINS(COALESCE(t.tags, '[]'), '[\"\"]')", $this->call('buildArrayPropertyConditionSql', $column, [null]));
	}//end testAnEmptyOrNullArrayFilterChecksForAnEmptyString()

	public function testSeveralArrayFilterValuesMatchAnyOfThem(): void {
		$column = $this->tagsField(isPostgres: true);

		$this->assertSame(
			"(COALESCE(t.tags, '[]')::jsonb @> '[\"red\"]'::jsonb OR COALESCE(t.tags, '[]')::jsonb @> '[null]'::jsonb)",
			$this->call('buildArrayPropertyConditionSql', $column, ['red', null])
		);
	}//end testSeveralArrayFilterValuesMatchAnyOfThem()

	/**
	 * The `tags` JSON array column as a raw-path field filter.
	 *
	 * @param bool $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return RawObjectFieldFilter
	 */
	private function tagsField(bool $isPostgres): RawObjectFieldFilter {
		return new RawObjectFieldFilter(column: new ObjectFieldColumn(name: 't.tags', propertyType: 'array'), connection: $this->quotingConnection(), isPostgres: $isPostgres);
	}//end tagsField()

	public function testASortRequestCarriesTheSearchTermRecentViewsAndDateTimeColumns(): void {
		$search = new TableSearch(table: new RegisterSchema(register: new Register(), schema: $this->schema()), tableName: 'magic', dateTimeColumns: ['created']);
		$views  = ['u-1' => '2026-12-01 10:00:00'];

		$sort = $this->call('sortRequestOf', new TableQuery(query: ['_search' => ' kaas ', '_recentViews' => $views], tableSearch: $search));

		$this->assertSame('kaas', $sort->searchTerm);
		$this->assertSame($views, $sort->recentViews);
		$this->assertSame(['created'], $sort->dateTimeColumns);
		$this->assertNull($sort->referenceOrder);
	}//end testASortRequestCarriesTheSearchTermRecentViewsAndDateTimeColumns()

	public function testASortRequestWithoutASearchHasNoTermAndNoFolding(): void {
		$search = new TableSearch(table: new RegisterSchema(register: new Register(), schema: $this->schema()), tableName: 'magic');

		$sort = $this->call('sortRequestOf', new TableQuery(query: ['_search' => '  '], tableSearch: $search));

		$this->assertNull($sort->searchTerm);
		$this->assertNull($sort->folding);
		$this->assertNull($sort->recentViews);
	}//end testASortRequestWithoutASearchHasNoTermAndNoFolding()

	public function testATableWithoutARegisterTakesTheQueryRegister(): void {
		$schema = $this->schema();

		$filled = $this->call('withQueryRegister', new MagicReadTable(schema: $schema, tableName: 'openregister_table_1_2'), ['register' => '7']);

		$this->assertSame(7, $filled->registerId);
		$this->assertSame($schema, $filled->schema);
		$this->assertSame('openregister_table_1_2', $filled->tableName);
	}//end testATableWithoutARegisterTakesTheQueryRegister()

	public function testATableRegisterWinsOverTheQueryRegister(): void {
		$table = new MagicReadTable(schema: $this->schema(), registerId: 2, tableName: 'openregister_table_2_3');

		$this->assertSame(2, $this->call('withQueryRegister', $table, ['register' => '7'])->registerId);
		$this->assertNull($this->call('withQueryRegister', new MagicReadTable(schema: $this->schema()), [])->registerId);
	}//end testATableRegisterWinsOverTheQueryRegister()

	public function testNoRecentViewsLeavesTheObjectsUntouched(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$before = $object->getObject();

		$this->call('applyViewedAt', [$object], []);
		$this->call('applyViewedAt', [$object], null);

		$this->assertSame($before, $object->getObject());
	}//end testNoRecentViewsLeavesTheObjectsUntouched()

	public function testPropertiesThatAreNotAListYieldEmptyColumnMaps(): void {
		$this->assertSame(['types' => [], 'formats' => [], 'columns' => []], $this->call('schemaColumnMaps', 'not-a-list'));
	}//end testPropertiesThatAreNotAListYieldEmptyColumnMaps()

	public function testNoParentsHaveNoChildCounts(): void {
		$this->assertSame([], $this->call('childCountsOf', [], new ChildCountQuery(filtered: $this->createMock(IQueryBuilder::class), parentColumn: 'parent')));
	}//end testNoParentsHaveNoChildCounts()

	public function testOnlyDraftsOnATableWithoutAStatusMatchesNothing(): void {
		$columns = new LifecycleColumns(prefix: 't.', missing: ['_status']);

		$this->assertSame('1=0', $this->call('draftConditionSql', $columns, new DraftListRequest(query: ['_drafts' => 'true'], schema: null, owner: 'alice')));
		$this->assertNull($this->call('draftConditionSql', $columns, new DraftListRequest(query: ['_drafts' => 'any'], schema: null, owner: 'alice')));
	}//end testOnlyDraftsOnATableWithoutAStatusMatchesNothing()

	public function testADottedOrderOnAnUnknownPropertyIsNotAReferenceOrder(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('addOrderBy');

		$sort = new SortRequest(order: [], schema: $this->schema(['title' => ['type' => 'string']]));

		$this->assertFalse($this->call('applyReferenceOrder', $sort, new FieldOrder(qb: $qb, field: 'other.name', direction: 'ASC')));
	}//end testADottedOrderOnAnUnknownPropertyIsNotAReferenceOrder()

	public function testAReferenceOrderWithoutARegisterIsRefused(): void {
		$sort = new SortRequest(order: [], schema: $this->schema(['owner' => ['type' => 'string']]));

		$this->expectException(RelatedRowFilterNotSupportedException::class);
		$this->expectExceptionMessage('_order[owner.name] cannot be ordered on here');

		$this->call('applyReferenceOrder', $sort, new FieldOrder(qb: $this->createMock(IQueryBuilder::class), field: 'owner.name', direction: 'DESC'));
	}//end testAReferenceOrderWithoutARegisterIsRefused()

	public function testAListSearchPredicateUsesTheFoldingWhenThereIsOne(): void {
		$run = $this->termRun(isPostgres: true, folding: new SearchFolding(platform: SearchFolding::PLATFORM_POSTGRES, folded: true));

		$this->assertSame(
			'openregister_fold("tags"::text) LIKE openregister_fold(:p)',
			str_replace('t.', '', $this->call('listSearchPredicate', new PatternedTermRun(run: $run, pattern: ':p'), new SearchedProperty(field: 'tags', config: ['type' => 'array'])))
		);
	}//end testAListSearchPredicateUsesTheFoldingWhenThereIsOne()

	public function testAListSearchPredicateCastsToCharOnMySql(): void {
		$run = $this->termRun(isPostgres: false, folding: null);

		$this->assertSame('LOWER(CAST(t.`tags` AS CHAR)) LIKE :p', $this->call('listSearchPredicate', new PatternedTermRun(run: $run, pattern: ':p'), new SearchedProperty(field: 'tags', config: ['type' => 'array'])));
	}//end testAListSearchPredicateCastsToCharOnMySql()

	public function testAFuzzyLeafUsesTheFoldingSimilarity(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnOnConsecutiveCalls(':pattern', ':literal');

		$scope          = new SearchLeafScope(schema: $this->schema(), isPostgres: true);
		$scope->folding = new SearchFolding(platform: SearchFolding::PLATFORM_POSTGRES, folded: true);
		$run            = new SearchLeafRun(qb: $qb, leaf: $scope->term(pattern: '%x%', literal: 'x'));

		$this->assertSame(
			"similarity(openregister_fold(COALESCE(t.\"title\"::text, '')), openregister_fold(:literal)) > 0.1",
			$this->call('leafFuzzyConditionQbSql', $run, '"title"')
		);
	}//end testAFuzzyLeafUsesTheFoldingSimilarity()

	public function testANestedFilterOnAnUnreadablePropertyMatchesNothing(): void {
		$this->relatedRows->method('mayReadProperty')->willReturn(false);

		$this->assertSame(['1=0'], $this->call('nestedPathConditionsSql', $this->conditionRun(), ['root' => 'address', 'path' => ['city'], 'value' => 'x']));
	}//end testANestedFilterOnAnUnreadablePropertyMatchesNothing()

	public function testANestedFilterWhosePathHasNoExpressionMatchesNothing(): void {
		$this->relatedRows->method('mayReadProperty')->willReturn(true);

		$this->assertSame(['1=0'], $this->call('nestedPathConditionsSql', $this->conditionRun(), ['root' => 'address', 'path' => [], 'value' => 'x']));
	}//end testANestedFilterWhosePathHasNoExpressionMatchesNothing()

	public function testALeafOnAnUndeclaredPropertyMatchesNothing(): void {
		$fields = $this->objectFilterRun(qb: $this->createMock(IQueryBuilder::class));

		$this->assertSame('1 = 0', $this->call('conditionLeafExpression', $fields, new ConditionLeaf(field: 'nope', operator: 'eq', value: 'x', path: '_where.0')));
	}//end testALeafOnAnUndeclaredPropertyMatchesNothing()

	public function testALeafOnAReadableNestedPathComparesItsText(): void {
		$this->relatedRows->method('mayReadProperty')->willReturn(true);
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturn(':city');

		$condition = $this->call('conditionLeafExpression', $this->objectFilterRun(qb: $qb), new ConditionLeaf(field: 'address.city', operator: 'eq', value: 'Utrecht', path: '_where.0'));

		$this->assertSame("(t.address #>> '{city}') = :city", (string)$condition);
	}//end testALeafOnAReadableNestedPathComparesItsText()

	public function testALeafWithSeveralConditionsAndsThem(): void {
		$this->relatedRows->method('mayReadProperty')->willReturn(true);
		$composite = $this->createMock(ICompositeExpression::class);
		$expr      = $this->createMock(IExpressionBuilder::class);
		$expr->expects($this->once())->method('andX')
			->with("(t.address #>> '{city}') >= :v", "(t.address #>> '{city}') <= :v")
			->willReturn($composite);
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':v');

		$condition = $this->call('conditionLeafExpression', $this->objectFilterRun(qb: $qb), new ConditionLeaf(field: 'address.city', operator: 'eq', value: ['gte' => 'a', 'lte' => 'm'], path: '_where.0'));

		$this->assertSame($composite, $condition);
	}//end testALeafWithSeveralConditionsAndsThem()

	public function testALeafThatAddsNoConditionAlwaysHolds(): void {
		$this->relatedRows->method('mayReadProperty')->willReturn(true);
		$qb = $this->createMock(IQueryBuilder::class);

		$condition = $this->call('conditionLeafExpression', $this->objectFilterRun(qb: $qb), new ConditionLeaf(field: 'address.city', operator: 'gte', value: null, path: '_where.0'));

		$this->assertSame('1 = 1', $condition);
	}//end testALeafThatAddsNoConditionAlwaysHolds()

	public function testContentFiltersApplyTheMetadataBagAndTheIds(): void {
		[$qb, $where] = $this->capturingQueryBuilder();

		$this->call('applyContentFilters', new TableFilterRun(qb: $qb, query: ['@self' => ['owner' => 'alice'], '_ids' => ['a', 'b']], table: new MagicReadTable(schema: $this->schema())));

		$this->assertContains('eq(t._owner,alice)', $where);
		$this->assertContains('or[in(t._uuid,a|b),in(t._slug,a|b)]', $where);
	}//end testContentFiltersApplyTheMetadataBagAndTheIds()

	public function testARelationFieldFilterMatchesItsValueUnderTheField(): void {
		[$qb, $where] = $this->capturingQueryBuilder();

		$this->call('applyLensAndSearchFilters', new TableFilterRun(qb: $qb, query: ['_relations.owner' => 'u-1'], table: new MagicReadTable(schema: $this->schema())));

		$this->assertCount(1, $where);
		$this->assertStringContainsString('u-1', $where[0]);
		$this->assertStringContainsString('owner', $where[0]);
	}//end testARelationFieldFilterMatchesItsValueUnderTheField()

	public function testASearchTermNarrowsByTheMetadataColumns(): void {
		[$qb, $where] = $this->capturingQueryBuilder();

		$this->call('applyLensAndSearchFilters', new TableFilterRun(qb: $qb, query: ['_search' => '  Kees  '], table: new MagicReadTable(schema: $this->schema())));

		$this->assertCount(1, $where);
		$this->assertStringStartsWith('or[', $where[0]);
		$this->assertStringContainsString('%kees%', $where[0]);
	}//end testASearchTermNarrowsByTheMetadataColumns()

	/**
	 * A query builder whose predicates render as text, with the WHERE fragments it was given.
	 *
	 * @return array{0: IQueryBuilder, 1: \ArrayObject<int, string>}
	 */
	private function capturingQueryBuilder(): array {
		$where = new \ArrayObject();
		$expr  = $this->createMock(IExpressionBuilder::class);
		foreach (['eq', 'neq', 'lt', 'lte', 'gt', 'gte', 'in', 'notIn', 'like', 'iLike'] as $operator) {
			$expr->method($operator)->willReturnCallback(
				static function (mixed $column, mixed $value) use ($operator): string {
					if (is_array($value) === true) {
						$value = implode('|', $value);
					}

					return "{$operator}({$column},{$value})";
				}
			);
		}

		$expr->method('orX')->willReturnCallback(static fn (): ICompositeExpression => new class implements ICompositeExpression {
			private array $parts = [];

			public function addMultiple(array $parts = []): ICompositeExpression {
				foreach ($parts as $part) {
					$this->add($part);
				}

				return $this;
			}//end addMultiple()

			public function add($part): ICompositeExpression {
				$this->parts[] = (string)$part;
				return $this;
			}//end add()

			public function count(): int {
				return count($this->parts);
			}//end count()

			public function getType(): string {
				return 'OR';
			}//end getType()

			public function __toString(): string {
				return 'or[' . implode(',', $this->parts) . ']';
			}//end __toString()
		});

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static fn ($value) => $value);
		$qb->method('createFunction')->willReturnCallback(static fn ($sql) => $sql);
		$qb->method('andWhere')->willReturnCallback(static function (...$predicates) use ($qb, $where) {
			foreach ($predicates as $predicate) {
				$where[] = (string)$predicate;
			}

			return $qb;
		});

		return [$qb, $where];
	}//end capturingQueryBuilder()

	private function objectFilterRun(IQueryBuilder $qb): ObjectFilterRun {
		$properties = ['address' => ['type' => 'object']];

		return new ObjectFilterRun(
			table: new TableFilterRun(qb: $qb, query: [], table: new MagicReadTable(schema: $this->schema($properties))),
			properties: $properties,
			isPostgres: true
		);
	}//end objectFilterRun()

	private function conditionRun(): ConditionSqlRun {
		return new ConditionSqlRun(
			query: [],
			table: new MagicReadTable(schema: $this->schema(['address' => ['type' => 'object']])),
			connection: $this->quotingConnection(),
			isPostgres: true
		);
	}//end conditionRun()

	private function termRun(bool $isPostgres, ?SearchFolding $folding): SearchTermRun {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('createNamedParameter');

		$scope          = new SearchLeafScope(schema: $this->schema(), isPostgres: $isPostgres);
		$scope->folding = $folding;

		return new SearchTermRun(
			filter: new TableFilterRun(qb: $qb, query: ['_search' => 'x'], table: new MagicReadTable(schema: $this->schema())),
			scope: $scope
		);
	}//end termRun()
}//end class
