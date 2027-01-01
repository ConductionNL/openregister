<?php

/**
 * OpenRegister - the deleted lens on the query.
 *
 * Pins the three answers `_deleted` can give, the legacy `_includeDeleted`
 * spelling, and that both query paths carry the answer to SQL.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\WhereClauseRequest;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\DeletedLens;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\DeletedLens::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftListLens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PreservedListLens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PreservedListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DraftListRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\LifecycleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundary::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ReadPosture::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\WhereClauseRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableFilterRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\IdentifierFilterLift::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\ArchivedLens::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchTables::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\EnabledAnnotation::class)]
final class MagicSearchHandlerDeletedLensTest extends TestCase {

	/**
	 * Which mode a query asks for, by its parameters.
	 *
	 * @param array<string, mixed> $query The query.
	 * @param string $expected The mode.
	 *
	 * @return void
	 */
	#[DataProvider('modes')]
	public function testTheQueryNamesItsMode(array $query, string $expected): void {
		$this->assertSame($expected, (new DeletedLens())->mode(query: $query));
	}//end testTheQueryNamesItsMode()

	/**
	 * The parameters a caller sends, and the lens each means.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}> The cases.
	 */
	public static function modes(): array {
		return [
			'nobody asked' => [['_limit' => 20], DeletedLens::EXCLUDE],
			'true as a string' => [['_deleted' => 'true'], DeletedLens::ONLY],
			'true as a boolean' => [['_deleted' => true], DeletedLens::ONLY],
			'true as a digit' => [['_deleted' => '1'], DeletedLens::ONLY],
			'any' => [['_deleted' => 'any'], DeletedLens::ANY],
			'ANY' => [['_deleted' => 'ANY'], DeletedLens::ANY],
			'explicit false' => [['_deleted' => 'false'], DeletedLens::EXCLUDE],
			'a typo' => [['_deleted' => 'yes please'], DeletedLens::EXCLUDE],
			'empty' => [['_deleted' => ''], DeletedLens::EXCLUDE],
			'the older spelling of both' => [['_includeDeleted' => 'true'], DeletedLens::ANY],
			'the older spelling, false' => [['_includeDeleted' => 'false'], DeletedLens::EXCLUDE],
			'the lens wins over the older spelling' => [['_deleted' => 'true', '_includeDeleted' => 'true'], DeletedLens::ONLY],
		];
	}//end modes()

	/**
	 * `_deleted` is reserved, so it is never read as a filter on a schema
	 * property called "deleted" (which would answer `1 = 0` and say nothing).
	 *
	 * @return void
	 */
	public function testDeletedIsAReservedParameter(): void {
		$handler = (new ReflectionClass(objectOrClass: MagicSearchHandler::class))->newInstanceWithoutConstructor();
		$method = (new ReflectionClass(objectOrClass: MagicSearchHandler::class))->getMethod('getReservedParams');
		$method->setAccessible(true);

		$this->assertContains('_deleted', $method->invoke($handler));
	}//end testDeletedIsAReservedParameter()

	/**
	 * A handler wired over a fake database, enough to build a WHERE clause.
	 *
	 * @return MagicSearchHandler The handler.
	 */
	private function handlerWithDb(): MagicSearchHandler {
		$queryBuilder = $this->createMock(IQueryBuilder::class);
		$queryBuilder->method('getConnection')->willReturn(
			$this->createMock(IDBConnection::class)
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($queryBuilder);
		$db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());

		// RBAC waved through: this test is about the deleted condition, and an
		// RBAC double that answers an empty array makes the production code
		// read a key that is not there — a warning about the DOUBLE, mistakable
		// for one about the subject.
		$rbac = $this->createMock(MagicRbacHandler::class);
		$rbac->method('buildRbacConditionsSql')->willReturn(['bypass' => true, 'conditions' => []]);

		// Tenancy waved through for the same reason RBAC is: this test is about
		// the deleted condition. An organisation double that answers nothing
		// makes the renderer fail closed and add `1 = 0`, which is correct
		// behaviour and irrelevant noise here.
		$organisation = $this->createMock(MagicOrganizationHandler::class);
		$organisation->method('resolveOrganizationScope')->willReturn(
			['mode' => MagicOrganizationHandler::SCOPE_ALL, 'uuids' => []]
		);

		return new MagicSearchHandler(
			core: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
				db: $db,
				logger: $this->createMock(LoggerInterface::class),
				schemaTypeConverter: $this->createMock(SchemaTypeConverter::class),
				dateTimeNormalizer: $this->createMock(DateTimeNormalizer::class)
			),
			access: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
				rbacHandler: $rbac,
				organizationHandler: $organisation,
				relatedRows: $this->createMock(RelatedRowQueryApplier::class)
			)
		);
	}//end handlerWithDb()

	/**
	 * The UNION path: the working set by default, the deleted rows alone on
	 * `true`, and no condition on `any` (the control: a path that always
	 * emitted a condition would pass the first two).
	 *
	 * @return void
	 */
	public function testTheUnionPathCarriesTheLens(): void {
		$handler = $this->handlerWithDb();

		$working = $handler->buildWhereClause(request: new WhereClauseRequest(query: [], table: new MagicReadTable(schema: new Schema())));
		$only = $handler->buildWhereClause(request: new WhereClauseRequest(query: ['_deleted' => 'true'], table: new MagicReadTable(schema: new Schema())));
		$both = $handler->buildWhereClause(request: new WhereClauseRequest(query: ['_deleted' => 'any'], table: new MagicReadTable(schema: new Schema())));

		$this->assertContains('_deleted IS NULL', $working);
		$this->assertContains('_deleted IS NOT NULL', $only);
		$this->assertNotContains('_deleted IS NULL', $only);
		$this->assertNotContains('_deleted IS NULL', $both);
		$this->assertNotContains('_deleted IS NOT NULL', $both);
	}//end testTheUnionPathCarriesTheLens()

	/**
	 * The single-table path spells the same predicate, on its alias.
	 *
	 * @return void
	 */
	public function testTheSingleTablePathCarriesTheLens(): void {
		$this->assertSame('t._deleted IS NULL', (new DeletedLens())->condition(mode: DeletedLens::EXCLUDE, columnPrefix: 't.'));
		$this->assertSame('t._deleted IS NOT NULL', (new DeletedLens())->condition(mode: DeletedLens::ONLY, columnPrefix: 't.'));
		$this->assertNull((new DeletedLens())->condition(mode: DeletedLens::ANY, columnPrefix: 't.'));

		$added = [];
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createFunction')->willReturnCallback(static fn (string $sql): string => $sql);
		$qb->method('andWhere')->willReturnCallback(
			function (...$where) use (&$added, $qb) {
				$added = array_merge($added, $where);
				return $qb;
			}
		);
		$method = (new ReflectionClass(objectOrClass: MagicSearchHandler::class))->getMethod('applyBasicFilters');
		$method->setAccessible(true);
		$method->invoke($this->handlerWithDb(), new TableFilterRun(qb: $qb, query: ['_deleted' => 'true', '_archived' => 'any'], table: new MagicReadTable(schema: new Schema())));

		$this->assertContains('t._deleted IS NOT NULL', $added);
		$this->assertNotContains('t._deleted IS NULL', $added);
	}//end testTheSingleTablePathCarriesTheLens()

	/**
	 * A deleted row hydrates with its JSON marker, so the list that asked for
	 * it returns it; a bare timestamp from before the column was JSON still
	 * reads.
	 *
	 * @return void
	 */
	public function testADeletedRowKeepsItsMarker(): void {
		$method = (new ReflectionClass(objectOrClass: MagicSearchHandler::class))->getMethod('deletedMarker');
		$method->setAccessible(true);
		$handler = (new ReflectionClass(objectOrClass: MagicSearchHandler::class))->newInstanceWithoutConstructor();

		$json = '{"deletedAt": "2026-10-14T18:29:41+00:00", "deletedBy": "system", "purgeDate": "2028-10-13T18:29:41+00:00"}';
		$marker = $method->invoke($handler, $json);
		$legacy = $method->invoke($handler, '2026-10-14 18:29:41');

		$this->assertSame('system', $marker['deletedBy']);
		$this->assertSame('2028-10-13T18:29:41+00:00', $marker['purgeDate']);
		$this->assertStringStartsWith('2026-10-14T18:29:41', $legacy['deleted']);
	}//end testADeletedRowKeepsItsMarker()

	/**
	 * Consumers detect the lens by `MagicSearchHandler::DELETED_ONLY`.
	 *
	 * @return void
	 */
	public function testTheLensIsDiscoverableOnTheSearchHandler(): void {
		$this->assertTrue(defined('OCA\\OpenRegister\\Db\\MagicMapper\\MagicSearchHandler::DELETED_ONLY'));
		$this->assertSame(DeletedLens::ONLY, MagicSearchHandler::DELETED_ONLY);
	}//end testTheLensIsDiscoverableOnTheSearchHandler()
}//end class
