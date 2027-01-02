<?php

/**
 * MagicSearchHandler::searchTable() end to end over a stubbed filtered query:
 * the count form, page-to-offset, fuzzy relevance, a reference order, the
 * row conversion and `@self.viewedAt` on a recent page.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\TableSearch;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\ReferencedField;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableSearch::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SortRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\DateTimeNormalizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EncryptedOrderRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterLanguages::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrderParameter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\QueryLimit::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\FieldOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\ReferencedField::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchTables::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
class MagicSearchHandlerSearchTableTest extends TestCase {

	/**
	 * Calls made on the query builder, as [method, args].
	 *
	 * @var array<int, array{0: string, 1: array<int, mixed>}>
	 */
	private array $calls = [];

	/**
	 * The handler, the filtered query and the trgm/folding probes stubbed.
	 *
	 * @param IQueryBuilder              $qb        The filtered query.
	 * @param RelatedRowQueryApplier|null $relations The related-row applier.
	 *
	 * @return MagicSearchHandler&MockObject
	 */
	private function handler(IQueryBuilder $qb, ?RelatedRowQueryApplier $relations = null): MagicSearchHandler {
		$logger = $this->createMock(LoggerInterface::class);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());

		$handler = $this->getMockBuilder(MagicSearchHandler::class)
			->setConstructorArgs(
				[
					new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
						db: $db,
						logger: $logger,
						schemaTypeConverter: new SchemaTypeConverter(),
						dateTimeNormalizer: new DateTimeNormalizer($logger)
					),
					new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
						rbacHandler: $this->createMock(MagicRbacHandler::class),
						organizationHandler: $this->createMock(MagicOrganizationHandler::class),
						relatedRows: ($relations ?? $this->createMock(RelatedRowQueryApplier::class))
					)
				]
			)
			->onlyMethods(['buildFilteredQuery', 'hasPgTrgmExtension', 'searchFolding'])
			->getMock();
		$handler->method('buildFilteredQuery')->willReturn($qb);
		$handler->method('searchFolding')->willReturn(null);

		return $handler;
	}//end handler()

	/**
	 * A query builder that records its calls and answers the given rows and count.
	 *
	 * @param array<int, array<string, mixed>> $rows  The rows.
	 * @param mixed                            $count The count.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(array $rows = [], mixed $count = 0): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$result->method('fetchOne')->willReturn($count);
		$qb->method('executeQuery')->willReturn($result);
		$qb->method('createFunction')->willReturnCallback(
			function (string $call): IQueryFunction {
				$function = $this->createMock(IQueryFunction::class);
				$function->method('__toString')->willReturn($call);
				return $function;
			}
		);
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value): IParameter {
				$parameter = $this->createMock(IParameter::class);
				$parameter->method('__toString')->willReturn(':p_'.(string) $value);
				return $parameter;
			}
		);
		foreach (['select', 'selectAlias', 'addSelect', 'addOrderBy', 'setMaxResults', 'setFirstResult'] as $method) {
			$qb->method($method)->willReturnCallback(
				function (...$args) use ($method, $qb): IQueryBuilder {
					$this->calls[] = [$method, array_map(static fn ($arg) => is_object($arg) ? (string) $arg : $arg, $args)];
					return $qb;
				}
			);
		}

		return $qb;
	}//end queryBuilder()

	/**
	 * The search over one register and schema.
	 *
	 * @return TableSearch
	 */
	private static function tableSearch(): TableSearch {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(4);
		$schema->setProperties(['title' => ['type' => 'string'], 'zaak' => ['type' => 'string', '$ref' => 'zaak']]);

		return new TableSearch(table: new RegisterSchema(register: $register, schema: $schema), tableName: 'openregister_table_3_4');
	}//end tableSearch()

	/**
	 * The recorded calls of one method.
	 *
	 * @param string $method The method.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function callsOf(string $method): array {
		return array_values(array_map(static fn (array $call): array => $call[1], array_filter($this->calls, static fn (array $call): bool => $call[0] === $method)));
	}//end callsOf()

	/**
	 * `_count=true` runs the filtered query as `COUNT(*) AS count` and answers an int.
	 *
	 * @return void
	 */
	public function testCountRunsTheFilteredQueryAsACount(): void {
		$handler = $this->handler($this->queryBuilder([], '12'));

		$this->assertSame(12, $handler->searchTable(['_count' => true], self::tableSearch()));
		$this->assertSame([['COUNT(*)', 'count']], $this->callsOf('selectAlias'));
		$this->assertSame([], $this->callsOf('select'));
	}//end testCountRunsTheFilteredQueryAsACount()

	/**
	 * A fuzzy page: offset from the page, the relevance column, the reference order, rows converted and viewedAt set.
	 *
	 * @return void
	 */
	public function testFuzzySearchPageWithReferenceOrderAndRecentViews(): void {
		$relations = $this->createMock(RelatedRowQueryApplier::class);
		$relations->expects($this->once())->method('joinReferenceForOrder')
			->with(
				$this->anything(),
				$this->callback(static fn (ReferencedField $reference): bool => $reference->schema instanceof Schema && $reference->property === 'zaak' && $reference->field === 'title'),
				'ro1'
			)
			->willReturn('ro1.title');
		$rows = [['_uuid' => 'u-1', 'title' => 'Eerste'], ['_uuid' => 'u-2', 'title' => 'Tweede']];
		$handler = $this->handler($this->queryBuilder($rows), $relations);
		$handler->expects($this->once())->method('hasPgTrgmExtension')->willReturn(true);

		$objects = $handler->searchTable(
			[
				'_page' => 3,
				'_limit' => 10,
				'_search' => '  foo ',
				'_fuzzy' => 'true',
				'_order' => ['zaak.title' => 'desc'],
				'_recentViews' => ['u-1' => '2026-12-01T10:00:00+00:00', 'u-2' => 5],
			],
			self::tableSearch()
		);

		$this->assertCount(2, $objects);
		$this->assertContainsOnlyInstancesOf(ObjectEntity::class, $objects);
		$this->assertSame('u-1', $objects[0]->getUuid());
		$this->assertSame('3', $objects[0]->getRegister());
		$this->assertSame('4', $objects[0]->getSchema());
		$this->assertSame('2026-12-01T10:00:00+00:00', $objects[0]->getViewedAt());
		$this->assertNull($objects[1]->getViewedAt());
		$this->assertSame([['ROUND(similarity(t._name::text, :p_foo) * 100)::integer AS _relevance']], $this->callsOf('addSelect'));
		$this->assertSame([['ro1.title', 'DESC']], array_slice($this->callsOf('addOrderBy'), 0, 1));
		$this->assertSame([[10]], $this->callsOf('setMaxResults'));
		$this->assertSame([[20]], $this->callsOf('setFirstResult'));
	}//end testFuzzySearchPageWithReferenceOrderAndRecentViews()

	/**
	 * A fuzzy search selects `_relevance` as the rounded similarity percentage, and `_order={"_relevance":"DESC"}` orders by the similarity score.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 *
	 * @return void
	 */
	public function testFuzzySearchSelectsAndSortsByTheRelevanceScore(): void {
		$handler = $this->handler($this->queryBuilder([['_uuid' => 'u-1']]));
		$handler->method('hasPgTrgmExtension')->willReturn(true);

		$handler->searchTable(
			['_search' => 'foo', '_fuzzy' => 'true', '_order' => ['_relevance' => 'DESC']],
			self::tableSearch()
		);

		$this->assertSame([['ROUND(similarity(t._name::text, :p_foo) * 100)::integer AS _relevance']], $this->callsOf('addSelect'));
		$this->assertSame('similarity(t._name::text, :p_foo)', $this->callsOf('addOrderBy')[0][0]);
		$this->assertSame('DESC', $this->callsOf('addOrderBy')[0][1]);
	}//end testFuzzySearchSelectsAndSortsByTheRelevanceScore()

	/**
	 * Without `_fuzzy=true` no relevance column is selected.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 *
	 * @return void
	 */
	public function testASearchWithoutFuzzySelectsNoRelevanceColumn(): void {
		$handler = $this->handler($this->queryBuilder([['_uuid' => 'u-1']]));
		$handler->method('hasPgTrgmExtension')->willReturn(true);

		$handler->searchTable(['_search' => 'foo'], self::tableSearch());

		$this->assertSame([], $this->callsOf('addSelect'));
	}//end testASearchWithoutFuzzySelectsNoRelevanceColumn()
}//end class
