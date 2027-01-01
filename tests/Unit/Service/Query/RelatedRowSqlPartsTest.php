<?php

/**
 * The SQL parts of a related-row filter: what happens when the related table does not exist yet.
 *
 * A filter on rows of a schema that has no table yet can match nothing, so the
 * outer query must answer no objects. Leaving the filter out instead would
 * answer the unfiltered list to a deliberately narrow question.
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

use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowFilterTarget;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowSqlParts;
use OCA\OpenRegister\Service\Query\RelatedRowSubqueries;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowApplyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubqueries::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
class RelatedRowSqlPartsTest extends TestCase {

	/**
	 * A missing related table narrows the outer query to nothing.
	 *
	 * @return void
	 */
	public function testAMissingTableMatchesNothing(): void {
		$where = [];
		$parts = $this->parts(tableExists: false);

		$this->assertTrue($parts->matchesNothing(run: $parts->applyRun(target: $this->target(where: $where)), table: $this->table()));
		$this->assertSame(['1 = 0'], $where);
	}//end testAMissingTableMatchesNothing()

	/**
	 * An existing related table leaves the outer query alone, for the filter itself to narrow.
	 *
	 * @return void
	 */
	public function testAnExistingTableLeavesTheQueryAlone(): void {
		$where = [];
		$parts = $this->parts(tableExists: true);

		$this->assertFalse($parts->matchesNothing(run: $parts->applyRun(target: $this->target(where: $where)), table: $this->table()));
		$this->assertSame([], $where);
	}//end testAnExistingTableLeavesTheQueryAlone()

	/**
	 * A run carries the target's query, register and scope resolver, and the SQL engine of the parts.
	 *
	 * @return void
	 */
	public function testARunCarriesTheTargetAndTheEngine(): void {
		$where  = [];
		$target = $this->target(where: $where);
		$run    = $this->parts(tableExists: true)->applyRun(target: $target);

		$this->assertSame($target->qb, $run->qb);
		$this->assertSame($target->register, $run->register);
		$this->assertSame('postgres', $run->engine);
	}//end testARunCarriesTheTargetAndTheEngine()

	/**
	 * The parts over a table handler that reports the related table as existing or not.
	 *
	 * @param bool $tableExists What the table handler answers.
	 *
	 * @return RelatedRowSqlParts The parts.
	 */
	private function parts(bool $tableExists): RelatedRowSqlParts {
		$tables = $this->createMock(MagicTableHandler::class);
		$tables->method('existsTableForRegisterSchema')->willReturn($tableExists);

		return new RelatedRowSqlParts(
			lookups: new RelatedRowLookups(schemaMapper: $this->createMock(SchemaMapper::class), tableHandler: $tables),
			subqueries: new RelatedRowSubqueries(
				access: new RelatedRowAccess(rbac: $this->createMock(MagicRbacHandler::class), logger: new NullLogger()),
				engine: 'postgres'
			)
		);
	}//end parts()

	/**
	 * A target whose query records every WHERE expression it is given.
	 *
	 * @param array<int, string> $where The recorded expressions.
	 *
	 * @return RelatedRowFilterTarget The target.
	 */
	private function target(array &$where): RelatedRowFilterTarget {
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

		$register = new Register();
		$register->setId(1);

		return new RelatedRowFilterTarget(qb: $qb, register: $register, organisationScopeFor: static fn (): array => []);
	}//end target()

	/**
	 * The related table of schema 12 in register 1.
	 *
	 * @return RegisterSchema The table.
	 */
	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(12);

		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()
}//end class
