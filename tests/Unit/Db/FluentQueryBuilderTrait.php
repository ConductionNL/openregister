<?php

/**
 * A fluent IQueryBuilder double for exercising QBMapper subclasses without a database.
 *
 * Every builder method returns the builder itself, parameters and functions
 * stringify to their input, and the execute calls return what the test hands
 * in. The point is not to assert SQL text (the platform does that) but to
 * walk the mapper's own code — which predicate it adds, which column it sets,
 * what it does with an affected-row count — so a mapper method that would
 * throw or branch wrongly is caught here rather than on the first request.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\OpenRegister\Tests\Support\ResultRowReaderTrait;

/**
 * Builds a recording, fluent query builder and a connection that serves it.
 */
trait FluentQueryBuilderTrait {
	use ResultRowReaderTrait;


	/**
	 * Every raw SQL fragment handed to createFunction(), in order.
	 *
	 * @var array<int, string>
	 */
	private array $functions = [];

	/**
	 * Every (method, first argument) the builder saw, in order.
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $calls = [];

	/**
	 * Every orderBy()/addOrderBy() call with its column AND direction, in order.
	 *
	 * @var array<int, array{0: string, 1: mixed, 2: mixed}>
	 */
	private array $orderings = [];

	/**
	 * A connection whose getQueryBuilder() always hands back one fluent builder.
	 *
	 * @param int $affectedRows What executeStatement() reports.
	 * @param array<int, array<string, mixed>> $rows What executeQuery() yields.
	 *
	 * @return IDBConnection&MockObject The connection.
	 */
	private function connectionWith(int $affectedRows = 1, array $rows = []): IDBConnection&MockObject {
		$db = $this->createMock(IDBConnection::class);
		$platform = $this->createMock(MySQLPlatform::class);
		$platform->method('quoteIdentifier')->willReturnCallback(static fn (string $s): string => '`' . $s . '`');
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('escapeLikeParameter')->willReturnArgument(0);
		$db->method('getQueryBuilder')->willReturnCallback(
			fn (): IQueryBuilder => $this->fluentBuilder(affectedRows: $affectedRows, rows: $rows)
		);

		return $db;
	}//end connectionWith()

	/**
	 * The fluent builder itself.
	 *
	 * @param int $affectedRows What executeStatement() reports.
	 * @param array<int, array<string, mixed>> $rows What executeQuery() yields.
	 *
	 * @return IQueryBuilder&MockObject The builder.
	 */
	private function fluentBuilder(int $affectedRows, array $rows): IQueryBuilder&MockObject {
		$qb = $this->createMock(IQueryBuilder::class);

		$record = function (string $method) use ($qb) {
			return function (mixed ...$args) use ($qb, $method) {
				$this->calls[] = [$method, ($args[0] ?? null)];
				if ($method === 'orderBy' || $method === 'addOrderBy') {
					$this->orderings[] = [$method, ($args[0] ?? null), ($args[1] ?? null)];
				}

				return $qb;
			};
		};
		foreach (['select', 'selectAlias', 'from', 'where', 'andWhere', 'update', 'insert', 'delete', 'set', 'setValue', 'orderBy', 'addOrderBy', 'groupBy', 'setMaxResults', 'setFirstResult', 'innerJoin'] as $method) {
			$qb->method($method)->willReturnCallback($record($method));
		}

		// PHPUnit refuses to configure __toString on a mock, so the three
		// value types are tiny real implementations instead.
		$qb->method('createNamedParameter')->willReturn(self::stringable(IParameter::class, ':p'));

		$qb->method('createFunction')->willReturnCallback(
			function (string $sql): IQueryFunction {
				$this->functions[] = $sql;

				return self::stringable(IQueryFunction::class, $sql);
			}
		);

		$composite = new class () implements ICompositeExpression {
			/**
			 * @param array<int, mixed> $parts Ignored.
			 */
			public function addMultiple(array $parts = []): ICompositeExpression {
				return $this;
			}

			/**
			 * @param mixed $part Ignored.
			 */
			public function add($part): ICompositeExpression {
				return $this;
			}

			public function count(): int {
				return 1;
			}

			public function getType(): string {
				return 'OR';
			}

			public function __toString(): string {
				return '(composite)';
			}
		};
		$expr = $this->createMock(IExpressionBuilder::class);
		foreach (['eq', 'neq', 'lt', 'gt', 'gte', 'lte', 'in', 'notIn', 'like', 'isNull', 'isNotNull'] as $method) {
			$expr->method($method)->willReturnCallback(
				function (mixed ...$args) use ($method): string {
					$this->calls[] = ['expr.' . $method, ($args[0] ?? null)];

					return $method . '(' . (string)($args[0] ?? '') . ')';
				}
			);
		}

		$expr->method('orX')->willReturn($composite);
		$expr->method('andX')->willReturn($composite);
		$qb->method('expr')->willReturn($expr);

		$function = self::stringable(IQueryFunction::class, 'fn()');
		$func = $this->createMock(IFunctionBuilder::class);
		$func->method('count')->willReturn($function);
		$func->method('max')->willReturn($function);
		$qb->method('func')->willReturn($func);

		$qb->method('executeStatement')->willReturn($affectedRows);
		$qb->method('getLastInsertId')->willReturn(77);

		$result = $this->createMock(IResult::class);
		$queue = $rows;

		// BOTH SPELLINGS OF THE ROW READER ARE STUBBED, sharing ONE queue.
		//
		// QBMapper calls the result differently per server major: up to NC 34
		// `findOneQuery()`/`findEntities()` call `fetch()`/`fetchAll()`, and from
		// NC 35 they call `fetchAssociative()`/`fetchAllAssociative()` (the forms
		// IResult has recommended since 33.0.0). Stubbing only the older pair
		// left every mapper test on stable35 reading an EMPTY result from a
		// builder that had rows: 6 x `DoesNotExistException: Did expect one
		// result but found none`, a run of `Call to a member function getUuid()
		// on null`, and 16 `actual size 0 matches expected size 1`.
		//
		// Both names are declared on OCP\DB\IResult in 34 AND 35, so
		// configuring both is safe across the whole declared range rather than
		// something to switch on the version. They share `$queue` by reference
		// so a test that reads twice gets two different rows whichever name the
		// server under test happens to call.
		$next = static function () use (&$queue): array|false {
			if ($queue === []) {
				return false;
			}

			return array_shift($queue);
		};

		$this->stubRowReader($result, $next);
		$this->stubAllRowsReader($result, $rows);
		$qb->method('executeQuery')->willReturn($result);
		$qb->method('getTableName')->willReturn('openregister_tasks');
		// A subquery is embedded through createFunction(getSQL()); the text is
		// not under test, the predicate around it is.
		$qb->method('getSQL')->willReturn('SELECT subquery');

		return $qb;
	}//end fluentBuilder()

	/**
	 * A real, stringable IParameter or IQueryFunction.
	 *
	 * @param class-string $interface IParameter::class or IQueryFunction::class.
	 * @param string $text What it stringifies to.
	 *
	 * @return IParameter|IQueryFunction The value.
	 */
	private static function stringable(string $interface, string $text): IParameter|IQueryFunction {
		if ($interface === IParameter::class) {
			return new class ($text) implements IParameter {
				public function __construct(private readonly string $text) {
				}

				public function __toString(): string {
					return $this->text;
				}
			};
		}

		return new class ($text) implements IQueryFunction {
			public function __construct(private readonly string $text) {
			}

			public function __toString(): string {
				return $this->text;
			}
		};
	}//end stringable()

	/**
	 * Whether the builder saw a call.
	 *
	 * @param string $method The builder or `expr.` method.
	 * @param mixed $firstArgument Its first argument, or null for any.
	 *
	 * @return boolean True when recorded.
	 */
	private function saw(string $method, mixed $firstArgument = null): bool {
		foreach ($this->calls as [$seenMethod, $seenArgument]) {
			if ($seenMethod === $method && ($firstArgument === null || $seenArgument === $firstArgument)) {
				return true;
			}
		}

		return false;
	}//end saw()
}//end trait
