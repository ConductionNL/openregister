<?php

/**
 * RbacFilterCallTest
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

use OCA\OpenRegister\Db\MagicMapper\RbacFilterCall;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An RBAC filter call reads columns under the `t.` alias, defaults to the read action, and denies every row with a
 * condition that is always false.
 */
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacFilterCall::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
class RbacFilterCallTest extends TestCase {

	public function testItFiltersUnderTheTableAliasForReading(): void {
		$schema = new Schema();
		$call   = new RbacFilterCall(qb: $this->createMock(IQueryBuilder::class), schema: $schema);

		$this->assertSame('t.', $call->columnPrefix);
		$this->assertSame($schema, $call->schema);
		$this->assertSame('read', $call->action);
		$this->assertNull($call->administrator);
	}//end testItFiltersUnderTheTableAliasForReading()

	public function testDenyAllAddsAConditionThatIsNeverTrue(): void {
		$params = [];
		$where  = [];
		$expr   = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $a, string $b): string => $a . ' = ' . $b);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			static function (mixed $value) use (&$params): string {
				$params[] = $value;
				return ':p' . count($params);
			}
		);
		$qb->method('andWhere')->willReturnCallback(
			static function (string $condition) use (&$where, &$qb) {
				$where[] = $condition;
				return $qb;
			}
		);

		(new RbacFilterCall(qb: $qb, schema: new Schema()))->denyAll();

		$bound = [':p1' => (string) $params[0], ':p2' => (string) $params[1]];
		$this->assertSame(['1 = 0'], array_map(static fn (string $c): string => strtr($c, $bound), $where));
	}//end testDenyAllAddsAConditionThatIsNeverTrue()
}//end class
