<?php

/**
 * A related-row narrowing pairs one filter block with the related table it
 * narrows over, and narrowBy() narrows the outer query by exactly that pair.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use Error;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowExistsClause;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowFilterTarget;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowNarrowing;
use OCA\OpenRegister\Service\Query\RelatedRowSource;
use OCA\OpenRegister\Service\Query\RelatedRowSqlParts;
use OCA\OpenRegister\Service\Query\RelatedRowSubqueries;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowNarrowing::class)]
#[CoversMethod(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class, 'narrowing')]
#[CoversMethod(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class, 'narrowBy')]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubqueries::class)]
class RelatedRowNarrowingTest extends TestCase {

	/**
	 * narrowing() hands back the very filter and source it was given.
	 *
	 * @return void
	 */
	public function testNarrowingPairsTheFilterWithItsSource(): void {
		$filter = $this->filter(field: 'status', value: 'open');
		$source = $this->source(table: 'openregister_table_1_12', alias: 'r1');

		$narrowing = $this->parts()->narrowing(filter: $filter, source: $source);

		$this->assertInstanceOf(RelatedRowNarrowing::class, $narrowing);
		$this->assertSame($filter, $narrowing->filter);
		$this->assertSame($source, $narrowing->source);
	}//end testNarrowingPairsTheFilterWithItsSource()

	/**
	 * Two narrowings of the same parts do not share state.
	 *
	 * @return void
	 */
	public function testEachNarrowingKeepsItsOwnPair(): void {
		$parts = $this->parts();
		$one   = $parts->narrowing(filter: $this->filter(field: 'status', value: 'open'), source: $this->source(table: 'a', alias: 'r1'));
		$two   = $parts->narrowing(filter: $this->filter(field: 'kind', value: 'x'), source: $this->source(table: 'b', alias: 'r2'));

		$this->assertNotSame($one, $two);
		$this->assertSame('a', $one->source->tableName);
		$this->assertSame('b', $two->source->tableName);
		$this->assertSame('status', $one->filter->conditions[0]['field']);
		$this->assertSame('kind', $two->filter->conditions[0]['field']);
	}//end testEachNarrowingKeepsItsOwnPair()

	/**
	 * narrowBy() adds one EXISTS clause over the narrowing's own table and
	 * alias, and binds the narrowing's condition value as a parameter.
	 *
	 * @return void
	 */
	public function testNarrowByUsesTheNarrowingsTableAndCondition(): void {
		$where      = [];
		$parameters = [];
		$parts      = $this->parts();
		$run        = $parts->applyRun(target: $this->target(where: $where, parameters: $parameters));

		$parts->narrowBy(
			run: $run,
			narrowing: $parts->narrowing(
				filter: $this->filter(field: 'status', value: 'open'),
				source: $this->source(table: 'openregister_table_1_12', alias: 'r1')
			)
		);

		$this->assertCount(1, $where);
		$this->assertStringContainsString('EXISTS', strtoupper($where[0]));
		$this->assertStringContainsString('*PREFIX*openregister_table_1_12', $where[0]);
		$this->assertStringContainsString('r1', $where[0]);
		$this->assertContains('open', array_values($parameters));
	}//end testNarrowByUsesTheNarrowingsTableAndCondition()

	/**
	 * An inverse filter block with one equality condition.
	 *
	 * @param string $field The related row's field.
	 * @param string $value The value it must hold.
	 *
	 * @return RelatedRowFilter The filter.
	 */
	private function filter(string $field, string $value): RelatedRowFilter {
		return new RelatedRowFilter(
			schema: 'related',
			foreignKey: 'case',
			conditions: [['field' => $field, 'operator' => 'eq', 'value' => $value]]
		);
	}//end filter()

	/**
	 * A related table with a string field.
	 *
	 * @param string $table The table name.
	 * @param string $alias The alias of its rows.
	 *
	 * @return RelatedRowSource The source.
	 */
	private function source(string $table, string $alias): RelatedRowSource {
		$schema = new Schema();
		$schema->setId(12);
		$schema->setProperties(['status' => ['type' => 'string'], 'kind' => ['type' => 'string'], 'case' => ['type' => 'string']]);

		return new RelatedRowSource(schema: $schema, tableName: $table, alias: $alias, scope: []);
	}//end source()

	/**
	 * The SQL parts on PostgreSQL, with every related table present.
	 *
	 * @return RelatedRowSqlParts The parts.
	 */
	private function parts(): RelatedRowSqlParts {
		$tables = $this->createMock(MagicTableHandler::class);
		$tables->method('existsTableForRegisterSchema')->willReturn(true);

		return new RelatedRowSqlParts(
			lookups: new RelatedRowLookups(schemaMapper: $this->createMock(SchemaMapper::class), tableHandler: $tables),
			subqueries: new RelatedRowSubqueries(
				access: new RelatedRowAccess(rbac: $this->createMock(MagicRbacHandler::class), logger: new NullLogger()),
				engine: RelatedRowExistsClause::ENGINE_POSTGRES
			)
		);
	}//end parts()

	/**
	 * A target whose query records its WHERE expressions and parameters.
	 *
	 * @param array<int, string>    $where      The recorded expressions.
	 * @param array<string, mixed> $parameters The recorded parameters.
	 *
	 * @return RelatedRowFilterTarget The target.
	 */
	private function target(array &$where, array &$parameters): RelatedRowFilterTarget {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createFunction')->willReturnCallback(
			function (string $sql): IQueryFunction {
				$function = $this->createMock(IQueryFunction::class);
				$function->method('__toString')->willReturn($sql);

				return $function;
			}
		);
		$qb->method('andWhere')->willReturnCallback(
			static function (...$expressions) use (&$where, $qb): IQueryBuilder {
				foreach ($expressions as $expression) {
					$where[] = (string)$expression;
				}

				return $qb;
			}
		);
		$qb->method('setParameter')->willReturnCallback(
			static function ($name, $value) use (&$parameters, $qb): IQueryBuilder {
				$parameters[(string)$name] = $value;

				return $qb;
			}
		);

		$register = new Register();
		$register->setId(1);

		return new RelatedRowFilterTarget(qb: $qb, register: $register, organisationScopeFor: static fn (): array => []);
	}//end target()

	/**
	 * The source's text columns are its plain string properties: not dates or times, not other types.
	 *
	 * @return void
	 */
	public function testTheSourceNamesOnlyItsPlainStringColumnsAsText(): void {
		$narrowing = new RelatedRowNarrowing(
			filter: new RelatedRowFilter(schema: 'besluit', foreignKey: 'zaak', conditions: [], direction: RelatedRowFilter::DIRECTION_FORWARD),
			source: new RelatedRowSource(schema: $this->schema(), tableName: 'oc_openregister_table_1_2', alias: 'rr0', scope: [])
		);

		$this->assertSame(['title', 'code'], $narrowing->source->textColumns());
	}//end testTheSourceNamesOnlyItsPlainStringColumnsAsText()

	/**
	 * The block cannot be swapped once the narrowing is built.
	 *
	 * @return void
	 */
	public function testTheBlockCannotChangeAfterwards(): void {
		$narrowing = new RelatedRowNarrowing(
			filter: new RelatedRowFilter(schema: 'besluit', foreignKey: 'zaak', conditions: []),
			source: new RelatedRowSource(schema: $this->schema(), tableName: 't', alias: 'rr0', scope: [])
		);

		$this->expectException(Error::class);
		$narrowing->filter = new RelatedRowFilter(schema: 'other', foreignKey: 'x', conditions: []);
	}//end testTheBlockCannotChangeAfterwards()

	/**
	 * A schema with string, date, time, number and malformed properties.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'title' => ['type' => 'string'],
				'decided' => ['type' => 'string', 'format' => 'date'],
				'stamp' => ['type' => 'string', 'format' => 'date-time'],
				'legacy' => ['type' => 'string', 'format' => 'datetime'],
				'at' => ['type' => 'string', 'format' => 'time'],
				'amount' => ['type' => 'number'],
				'code' => ['type' => 'string', 'format' => 'uuid'],
				'broken' => 'string',
			]
		);

		return $schema;
	}//end schema()
}//end class
