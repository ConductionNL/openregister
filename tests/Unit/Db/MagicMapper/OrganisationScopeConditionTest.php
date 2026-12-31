<?php

/**
 * OrganisationScopeConditionTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeCondition;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The organisation scope of a read becomes one condition on the query: nothing for every organisation, a false
 * condition for none, organisationless rows only, the caller's organisations, or those plus organisationless rows;
 * a given alternative is OR-ed in.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationScopeCondition::class)]
class OrganisationScopeConditionTest extends TestCase {

	/**
	 * Conditions added with andWhere, in order.
	 *
	 * @var array<int, string>
	 */
	private array $where = [];

	/**
	 * Bound parameters, in order, as [value, type].
	 *
	 * @var array<int, array{0: mixed, 1: mixed}>
	 */
	private array $params = [];

	/**
	 * An OR of these parts that reads as "(a OR b)".
	 *
	 * @param array<int, mixed> $parts The parts.
	 *
	 * @return ICompositeExpression
	 */
	private static function orOf(array $parts): ICompositeExpression {
		return new class ($parts) implements ICompositeExpression {

			/**
			 * Constructor.
			 *
			 * @param array<int, mixed> $parts The parts.
			 */
			public function __construct(private array $parts) {
			}//end __construct()

			/**
			 * Add parts.
			 *
			 * @param array<int, mixed> $parts The parts.
			 *
			 * @return ICompositeExpression
			 */
			public function addMultiple(array $parts=[]): ICompositeExpression {
				array_push($this->parts, ...$parts);
				return $this;
			}//end addMultiple()

			/**
			 * Add a part.
			 *
			 * @param mixed $part The part.
			 *
			 * @return ICompositeExpression
			 */
			public function add($part): ICompositeExpression {
				$this->parts[] = $part;
				return $this;
			}//end add()

			/**
			 * The number of parts.
			 *
			 * @return int
			 */
			public function count(): int {
				return count($this->parts);
			}//end count()

			/**
			 * The type.
			 *
			 * @return string
			 */
			public function getType(): string {
				return 'OR';
			}//end getType()

			/**
			 * The expression as text.
			 *
			 * @return string
			 */
			public function __toString(): string {
				return '(' . implode(' OR ', array_map('strval', $this->parts)) . ')';
			}//end __toString()
		};
	}//end orOf()

	/**
	 * Apply a scope to a recording query builder.
	 *
	 * @param array<string, mixed> $scope  The scope.
	 * @param mixed                $orAlso An alternative condition, or null.
	 *
	 * @return void
	 */
	private function apply(array $scope, mixed $orAlso=null): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('isNull')->willReturnCallback(static fn (string $c): string => $c . ' IS NULL');
		$expr->method('eq')->willReturnCallback(static fn (string $c, string $v): string => $c . ' = ' . $v);
		$expr->method('in')->willReturnCallback(static fn (string $c, string $v): string => $c . ' IN ' . $v);
		$expr->method('orX')->willReturnCallback(static fn (mixed ...$parts): ICompositeExpression => self::orOf(parts: $parts));

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value, mixed $type=IQueryBuilder::PARAM_STR): string {
				$this->params[] = [$value, $type];
				return ':p' . count($this->params);
			}
		);
		$qb->method('andWhere')->willReturnCallback(
			function (mixed $condition) use (&$qb) {
				$this->where[] = (string) $condition;
				return $qb;
			}
		);

		(new OrganisationScopeCondition())->apply(qb: $qb, scope: $scope, orAlso: $orAlso);
	}//end apply()

	public function testEveryOrganisationAddsNoCondition(): void {
		$this->apply(scope: ['mode' => 'all'], orAlso: 'shared = 1');

		$this->assertSame([], $this->where);
	}//end testEveryOrganisationAddsNoCondition()

	public function testNoOrganisationMatchesNothing(): void {
		$this->apply(scope: ['mode' => 'none']);

		$this->assertSame(['1 = 0'], $this->where);
	}//end testNoOrganisationMatchesNothing()

	public function testNullOnlyMatchesOrganisationlessRows(): void {
		$this->apply(scope: ['mode' => 'null-only']);

		$this->assertSame(['t._organisation IS NULL'], $this->where);
	}//end testNullOnlyMatchesOrganisationlessRows()

	public function testOneOrganisationIsAnEquality(): void {
		$this->apply(scope: ['mode' => 'in', 'uuids' => ['org-a']]);

		$this->assertSame(['(t._organisation = :p2)'], $this->where);
		$this->assertSame('org-a', $this->params[1][0]);
	}//end testOneOrganisationIsAnEquality()

	public function testSeveralOrganisationsAreAListParameter(): void {
		$this->apply(scope: ['mode' => 'in', 'uuids' => ['org-a', 'org-b']]);

		$this->assertSame(['(t._organisation IN :p1)'], $this->where);
		$this->assertSame([['org-a', 'org-b'], IQueryBuilder::PARAM_STR_ARRAY], $this->params[0]);
	}//end testSeveralOrganisationsAreAListParameter()

	public function testInOrNullAlsoAdmitsOrganisationlessRows(): void {
		$this->apply(scope: ['mode' => 'in-or-null', 'uuids' => ['org-a', 'org-b']]);

		$this->assertSame(['(t._organisation IN :p1 OR t._organisation IS NULL)'], $this->where);
	}//end testInOrNullAlsoAdmitsOrganisationlessRows()

	public function testAnAlternativeIsOrEdWithTheScope(): void {
		$this->apply(scope: ['mode' => 'none'], orAlso: 't._shared = 1');

		$this->assertSame(['(1 = 0 OR t._shared = 1)'], $this->where);
	}//end testAnAlternativeIsOrEdWithTheScope()
}//end class
