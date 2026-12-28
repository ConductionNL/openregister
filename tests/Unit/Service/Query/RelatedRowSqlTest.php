<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Db\MagicMapper\MagicTableHandlerInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Query\ReferencedRowJoin;
use OCA\OpenRegister\Service\Query\ReferencedRowJoinSql;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowApplyRun;
use OCA\OpenRegister\Service\Query\RelatedRowClauseWriter;
use OCA\OpenRegister\Service\Query\RelatedRowExistsClause;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowFilterTarget;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowSource;
use OCA\OpenRegister\Service\Query\RelatedRowSql;
use OCA\OpenRegister\Service\Query\RelatedRowTargets;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The SQL pieces of a related-row clause and a reference join.
 *
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowSql
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowClauseWriter
 * @covers \OCA\OpenRegister\Service\Query\ReferencedRowJoinSql
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowExistsClause
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowApplyRun
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowFilterTarget
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowSource
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowSqlTarget
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowInnerRow
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowSubquery
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowFilter
 * @uses \OCA\OpenRegister\Service\Query\ReferencedRowJoin
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowLookups
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowTargets
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\Register
 */
final class RelatedRowSqlTest extends TestCase {

	private IQueryBuilder&MockObject $qb;

	private MagicTableHandlerInterface&MockObject $tables;

	private RelatedRowSql $sql;

	/**
	 * Build the SQL helpers over a mocked query, table handler and access predicate.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->qb = $this->createMock(IQueryBuilder::class);
		$this->qb->method('createFunction')->willReturnCallback(static fn (string $sql): string => $sql);
		$this->tables = $this->createMock(MagicTableHandlerInterface::class);
		$access       = $this->createMock(RelatedRowAccess::class);
		$access->method('predicate')->willReturn('1 = 1');
		$this->sql = new RelatedRowSql(db: $this->createMock(IDBConnection::class), logger: new NullLogger(), access: $access);
	}//end setUp()

	/**
	 * The outer target: the mocked query in register 1.
	 *
	 * @return RelatedRowFilterTarget
	 */
	private function target(): RelatedRowFilterTarget {
		$register = new Register();
		$register->setId(1);

		return new RelatedRowFilterTarget(
			qb: $this->qb,
			register: $register,
			organisationScopeFor: static fn (Schema $schema, int $registerId): array => []
		);
	}//end target()

	/**
	 * A schema with an id.
	 *
	 * @return Schema
	 */
	private static function person(): Schema {
		$schema = new Schema();
		$schema->setId(12);
		$schema->setProperties(['name' => ['type' => 'string']]);
		return $schema;
	}//end person()

	/**
	 * The writer over the mocked table handler.
	 *
	 * @param RelatedRowAccess $access The access rules.
	 *
	 * @return RelatedRowClauseWriter
	 */
	private function writer(RelatedRowAccess $access): RelatedRowClauseWriter {
		$lookups = new RelatedRowLookups(schemaMapper: $this->createMock(SchemaMapperInterface::class), tableHandler: $this->tables);

		return new RelatedRowClauseWriter(
			lookups: $lookups,
			access: $access,
			targets: new RelatedRowTargets(lookups: $lookups, logger: new NullLogger()),
			sql: $this->sql
		);
	}//end writer()

	/**
	 * A run carries the target's query and register, with no clause applied yet.
	 *
	 * @return void
	 */
	public function testARunCarriesTheTarget(): void {
		$target = $this->target();
		$run    = $this->sql->applyRun(target: $target);

		$this->assertSame($this->qb, $run->qb);
		$this->assertSame($target->register, $run->register);
		$this->assertSame(0, $run->applied);
		$this->assertSame(RelatedRowExistsClause::ENGINE_MARIADB, $run->engine);
	}//end testARunCarriesTheTarget()

	/**
	 * The subquery reads the prefixed related table, joined to the outer alias, under the related access predicate.
	 *
	 * @return void
	 */
	public function testTheSubqueryReadsThePrefixedTableUnderTheRelatedPredicate(): void {
		$run      = $this->sql->applyRun(target: $this->target());
		$source   = new RelatedRowSource(schema: self::person(), tableName: 'openregister_table_1_12', alias: 'rel0', scope: []);
		$subquery = $this->sql->subquery(run: $run, source: $source);

		$this->assertSame('*PREFIX*openregister_table_1_12', $subquery->target->table);
		$this->assertSame('t', $subquery->target->outerAlias);
		$this->assertSame(RelatedRowSql::OUTER_ALIAS, \OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::OUTER_ALIAS);
		$this->assertSame('1 = 1', $subquery->inner->accessPredicate);
		$this->assertSame('rel0', $subquery->inner->alias);
	}//end testTheSubqueryReadsThePrefixedTableUnderTheRelatedPredicate()

	/**
	 * A missing related table makes the query match nothing; an existing one leaves it alone.
	 *
	 * @return void
	 */
	public function testAMissingTableMatchesNothing(): void {
		$this->tables->method('existsTableForRegisterSchema')->willReturnOnConsecutiveCalls(false, true);
		$this->qb->expects($this->once())->method('andWhere')->with('1 = 0');
		$writer = $this->writer(access: $this->createMock(RelatedRowAccess::class));
		$run    = $this->sql->applyRun(target: $this->target());

		$this->assertTrue($writer->matchesNothing(run: $run, schema: self::person(), register: $run->register));
		$this->assertFalse($writer->matchesNothing(run: $run, schema: self::person(), register: $run->register));
	}//end testAMissingTableMatchesNothing()

	/**
	 * Each filter becomes one EXISTS clause with its own alias, after the read check.
	 *
	 * @return void
	 */
	public function testEachFilterBecomesOneExistsClause(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findBySlug')->willReturn([self::person()]);
		$this->tables->method('existsTableForRegisterSchema')->willReturn(true);
		$this->tables->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_12');
		$access = $this->createMock(RelatedRowAccess::class);
		$access->expects($this->exactly(2))->method('assertReadable');
		$access->method('predicate')->willReturn('1 = 1');
		$clauses = [];
		$this->qb->method('andWhere')->willReturnCallback(function (string $sql) use (&$clauses): IQueryBuilder {
			$clauses[] = $sql;
			return $this->qb;
		});
		$lookups = new RelatedRowLookups(schemaMapper: $schemas, tableHandler: $this->tables);
		$sql     = new RelatedRowSql(db: $this->createMock(IDBConnection::class), logger: new NullLogger(), access: $access);
		$writer  = new RelatedRowClauseWriter(
			lookups: $lookups,
			access: $access,
			targets: new RelatedRowTargets(lookups: $lookups, logger: new NullLogger()),
			sql: $sql
		);
		$run     = $sql->applyRun(target: $this->target());
		$filters = [
			new RelatedRowFilter(schema: 'person', foreignKey: 'case', conditions: [['field' => 'name', 'operator' => 'eq', 'value' => 'Ada']]),
			new RelatedRowFilter(schema: 'person', foreignKey: 'case', conditions: [['field' => 'name', 'operator' => 'eq', 'value' => 'Bob']]),
		];

		$this->assertSame($filters, $writer->applyAll(run: $run, filters: $filters));
		$this->assertSame(2, $run->applied);
		$this->assertCount(2, $clauses);
		$this->assertStringContainsString('EXISTS', $clauses[0]);
		$this->assertStringContainsString('rel0', $clauses[0]);
		$this->assertStringContainsString('rel1', $clauses[1]);
	}//end testEachFilterBecomesOneExistsClause()

	/**
	 * A reference join joins the referenced table to the outer alias and answers the field's expression.
	 *
	 * @return void
	 */
	public function testAReferenceJoinJoinsTheReferencedTable(): void {
		$this->tables->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_12');
		$lookups = new RelatedRowLookups(schemaMapper: $this->createMock(SchemaMapperInterface::class), tableHandler: $this->tables);
		$join    = new ReferencedRowJoinSql(lookups: $lookups, sql: $this->sql);
		$filter  = new RelatedRowFilter(
			schema: '12',
			foreignKey: 'owner',
			conditions: [['field' => 'name', 'operator' => 'eq', 'value' => null]],
			direction: RelatedRowFilter::DIRECTION_FORWARD
		);
		$target  = $this->target();
		$this->qb->expects($this->once())->method('leftJoin')
			->with('t', 'openregister_table_1_12', 'ord0', $this->isType('string'));
		$this->qb->expects($this->never())->method('innerJoin');

		$expression = $join->join(
			run: new RelatedRowApplyRun(qb: $this->qb, register: $target->register, organisationScopeFor: $target->organisationScopeFor, engine: RelatedRowExistsClause::ENGINE_MARIADB),
			how: new ReferencedRowJoin(filter: $filter, referenced: self::person(), alias: 'ord0', joinType: 'leftJoin')
		);

		$this->assertStringContainsString('ord0', $expression);
		$this->assertStringContainsString('name', $expression);
	}//end testAReferenceJoinJoinsTheReferencedTable()

	/**
	 * A reference join reads the table and the organisation scope of the register its run is in, not the outer one.
	 *
	 * @return void
	 */
	public function testAReferenceJoinReadsTheRegisterOfItsRun(): void {
		$referencedRegister = new Register();
		$referencedRegister->setId(7);
		$this->tables->expects($this->once())->method('getTableNameForRegisterSchema')
			->with($referencedRegister, $this->isInstanceOf(Schema::class))
			->willReturn('openregister_table_7_12');
		$scopedFor = [];
		$lookups   = new RelatedRowLookups(schemaMapper: $this->createMock(SchemaMapperInterface::class), tableHandler: $this->tables);
		$join      = new ReferencedRowJoinSql(lookups: $lookups, sql: $this->sql);
		$filter    = new RelatedRowFilter(
			schema: '12',
			foreignKey: 'owner',
			conditions: [['field' => 'name', 'operator' => 'eq', 'value' => null]],
			direction: RelatedRowFilter::DIRECTION_FORWARD
		);
		$target    = $this->target();
		$this->qb->expects($this->once())->method('innerJoin')
			->with('t', 'openregister_table_7_12', 'rf0', $this->isType('string'));
		$outer = new RelatedRowApplyRun(
			qb: $this->qb,
			register: $target->register,
			organisationScopeFor: static function (Schema $schema, int $registerId) use (&$scopedFor): array {
				$scopedFor[] = $registerId;
				return [];
			},
			engine: RelatedRowExistsClause::ENGINE_MARIADB
		);

		$join->join(
			run: $outer->inRegister(register: $referencedRegister),
			how: new ReferencedRowJoin(filter: $filter, referenced: self::person(), alias: 'rf0', joinType: 'innerJoin')
		);

		$this->assertSame([7], $scopedFor);
	}//end testAReferenceJoinReadsTheRegisterOfItsRun()
}//end class
