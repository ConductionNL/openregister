<?php

/**
 * The lens and relation filters MagicSearchHandler adds to a query: unread,
 * registry subscription, personal follows, id and relation-field matches on
 * both platforms.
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

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\RelationFieldMatch;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RegistryLens::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RelationFieldMatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\DateTimeNormalizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
class MagicSearchHandlerLensFiltersTest extends TestCase {

	/**
	 * The parameters created on the outer builder, in order.
	 *
	 * @var array<int, array{0: mixed, 1: mixed}>
	 */
	private array $parameters = [];

	/**
	 * The conditions added to the outer builder.
	 *
	 * @var array<int, string>
	 */
	private array $where = [];

	/**
	 * The handler on a connection of the given platform whose sub-builder renders the given SQL.
	 *
	 * @param object $platform The platform.
	 * @param string $subSql   The SQL the sub-builder renders.
	 *
	 * @return MagicSearchHandler
	 */
	private function handler(object $platform, string $subSql = 'SUB'): MagicSearchHandler {
		$logger = $this->createMock(LoggerInterface::class);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$sub = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere'] as $method) {
			$sub->method($method)->willReturnSelf();
		}

		$sub->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$sub->method('getSQL')->willReturn($subSql);
		$db->method('getQueryBuilder')->willReturn($sub);

		return new MagicSearchHandler(
			core: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
				db: $db,
				logger: $logger,
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: new DateTimeNormalizer($logger)
			),
			access: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $this->createMock(RelatedRowQueryApplier::class)
			)
		);
	}//end handler()

	/**
	 * The outer builder: parameters are named after their position, conditions are recorded.
	 *
	 * @return IQueryBuilder
	 */
	private function outer(): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value, mixed $type = null): IParameter {
				$this->parameters[] = [$value, $type];
				$parameter = $this->createMock(IParameter::class);
				$parameter->method('__toString')->willReturn(':p'.(count($this->parameters) - 1));
				return $parameter;
			}
		);
		$qb->method('createFunction')->willReturnCallback(
			function (string $call): IQueryFunction {
				$function = $this->createMock(IQueryFunction::class);
				$function->method('__toString')->willReturn($call);
				return $function;
			}
		);
		$qb->method('andWhere')->willReturnCallback(
			function (...$conditions) use ($qb): IQueryBuilder {
				foreach ($conditions as $condition) {
					$this->where[] = ($condition instanceof ICompositeExpression) ? 'OR('.count($this->parameters).')' : (string) $condition;
				}

				return $qb;
			}
		);

		return $qb;
	}//end outer()

	/**
	 * Call a private method of the handler.
	 *
	 * @param MagicSearchHandler $handler The handler.
	 * @param string             $method  The method.
	 * @param array<mixed>       $args    Named arguments.
	 *
	 * @return mixed
	 */
	private function call(MagicSearchHandler $handler, string $method, array $args): mixed {
		return (new ReflectionMethod(MagicSearchHandler::class, $method))->invokeArgs($handler, $args);
	}//end call()

	/**
	 * The unread lens keeps rows the user has no read state for, bound on the outer builder.
	 *
	 * @return void
	 */
	public function testUnreadFilterIsANotExistsOnTheReadStates(): void {
		$handler = $this->handler(new PostgreSQLPlatform(), 'SELECT rs.object_uuid FROM rs');
		$qb = $this->outer();

		$this->call($handler, 'applyUnreadFilter', ['qb' => $qb, 'userId' => 'alice']);
		$this->call($handler, 'applyUnreadFilter', ['qb' => $qb, 'userId' => '']);

		$this->assertSame([['alice', IQueryBuilder::PARAM_STR]], $this->parameters);
		$this->assertSame(['NOT EXISTS (SELECT rs.object_uuid FROM rs)'], $this->where);
	}//end testUnreadFilterIsANotExistsOnTheReadStates()

	/**
	 * The personal lens keeps rows the user follows; no user leaves the query alone.
	 *
	 * @return void
	 */
	public function testPersonalLensIsAnExistsOnTheFollows(): void {
		$handler = $this->handler(new PostgreSQLPlatform(), 'SELECT pl.object_uuid FROM pl');
		$qb = $this->outer();

		$this->call($handler, 'applyPersonalLensFilter', ['qb' => $qb, 'userId' => 'bob']);
		$this->call($handler, 'applyPersonalLensFilter', ['qb' => $qb, 'userId' => null]);

		$this->assertSame([['bob', IQueryBuilder::PARAM_STR]], $this->parameters);
		$this->assertSame(['EXISTS (SELECT pl.object_uuid FROM pl)'], $this->where);
	}//end testPersonalLensIsAnExistsOnTheFollows()

	/**
	 * The registry lens binds a state list as an array and a moment as a scalar, on the outer builder.
	 *
	 * @return void
	 */
	public function testRegistryLensBindsStatesAndMoment(): void {
		$handler = $this->handler(new PostgreSQLPlatform());
		$qb = $this->outer();

		$this->call($handler, 'applyRegistryLens', ['qb' => $qb, 'query' => ['title' => 'x']]);
		$this->assertSame([], $this->where);

		$this->call($handler, 'applyRegistryLens', ['qb' => $qb, 'query' => ['_registry' => ['state' => 'active', 'updatedBefore' => '2026-01-01T00:00:00Z']]]);

		$this->assertCount(2, $this->parameters);
		$this->assertSame([['active'], IQueryBuilder::PARAM_STR_ARRAY], $this->parameters[0]);
		$this->assertSame(IQueryBuilder::PARAM_STR, $this->parameters[1][1]);
		$this->assertCount(1, $this->where);
		$this->assertStringContainsString('cn_rs.state IN (:p0)', $this->where[0]);
		$this->assertStringContainsString('cn_rs.last_update_at < :p1', $this->where[0]);
		$this->assertStringContainsString('cn_rs.object_uuid = t._uuid', $this->where[0]);
	}//end testRegistryLensBindsStatesAndMoment()

	/**
	 * The id filter matches on uuid or slug.
	 *
	 * @return void
	 */
	public function testIdFilterMatchesUuidOrSlug(): void {
		$handler = $this->handler(new PostgreSQLPlatform());
		$qb = $this->outer();
		$or = $this->createMock(ICompositeExpression::class);
		$added = [];
		$or->method('add')->willReturnCallback(
			static function ($part) use (&$added, $or): ICompositeExpression {
				$added[] = $part;
				return $or;
			}
		);
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('orX')->willReturn($or);
		$expr->method('in')->willReturnCallback(static fn (string $column, $param): string => $column.' IN '.(string) $param);
		$qb->method('expr')->willReturn($expr);

		$this->call($handler, 'applyIdFilters', ['qb' => $qb, 'ids' => ['a', 'b']]);

		$this->assertSame(['t._uuid IN :p0', 't._slug IN :p1'], $added);
		$this->assertSame([[['a', 'b'], IQueryBuilder::PARAM_STR_ARRAY], [['a', 'b'], IQueryBuilder::PARAM_STR_ARRAY]], $this->parameters);
		$this->assertSame(['OR(2)'], $this->where);
	}//end testIdFilterMatchesUuidOrSlug()

	/**
	 * On PostgreSQL a relation-field match reads the object and the legacy array shape of `_relations`.
	 *
	 * @return void
	 */
	public function testRelationFieldFilterOnPostgres(): void {
		$handler = $this->handler(new PostgreSQLPlatform());

		$this->call($handler, 'applyRelationFieldFilter', ['qb' => $this->outer(), 'match' => new RelationFieldMatch(field: 'keywords', value: 'k-1')]);

		$this->assertSame([['k-1', IQueryBuilder::PARAM_STR], ['keywords', IQueryBuilder::PARAM_STR], ['keywords.%', IQueryBuilder::PARAM_STR]], $this->parameters);
		$this->assertStringContainsString('jsonb_each_text(t._relations)', $this->where[0]);
		$this->assertStringContainsString('kv.key = :p1 OR kv.key LIKE :p2', $this->where[0]);
		$this->assertStringContainsString('t._relations @> to_jsonb(:p0::text)', $this->where[0]);
	}//end testRelationFieldFilterOnPostgres()

	/**
	 * On MariaDB a relation-field match uses JSON_EXTRACT, JSON_SEARCH and JSON_CONTAINS.
	 *
	 * @return void
	 */
	public function testRelationFieldFilterOnMariaDb(): void {
		$handler = $this->handler(new MariaDBPlatform());

		$this->call($handler, 'applyRelationFieldFilter', ['qb' => $this->outer(), 'match' => new RelationFieldMatch(field: 'keywords', value: 'k-1')]);

		$this->assertStringContainsString("JSON_EXTRACT(t._relations, CONCAT('$.', :p1))) = :p0", $this->where[0]);
		$this->assertStringContainsString("JSON_SEARCH(t._relations, 'one', :p0, NULL, CONCAT('$.', :p2))", $this->where[0]);
		$this->assertStringContainsString('JSON_CONTAINS(t._relations, JSON_QUOTE(:p0))', $this->where[0]);
	}//end testRelationFieldFilterOnMariaDb()
}//end class
