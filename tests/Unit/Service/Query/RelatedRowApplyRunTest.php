<?php

/**
 * RelatedRowApplyRun test.
 *
 * A run moved to another register keeps the query, the scope resolver and the
 * engine, reads the new register, and starts its own count of applied clauses.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Query\RelatedRowApplyRun;
use OCA\OpenRegister\Service\Query\RelatedRowExistsClause;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RelatedRowApplyRun::class)]
class RelatedRowApplyRunTest extends TestCase {

	public function testInRegisterKeepsTheQueryScopeAndEngineAndReadsTheNewRegister(): void {
		$qb    = $this->createMock(IQueryBuilder::class);
		$scope = static fn (Schema $schema, int $registerId): array => ['register' => $registerId];
		$outer = new Register();
		$outer->setId(1);
		$other = new Register();
		$other->setId(7);
		$run = new RelatedRowApplyRun(qb: $qb, register: $outer, organisationScopeFor: $scope, engine: RelatedRowExistsClause::ENGINE_MARIADB);

		$moved = $run->inRegister(register: $other);

		$this->assertNotSame($run, $moved);
		$this->assertSame($qb, $moved->qb);
		$this->assertSame($other, $moved->register);
		$this->assertSame($scope, $moved->organisationScopeFor);
		$this->assertSame(RelatedRowExistsClause::ENGINE_MARIADB, $moved->engine);
		$this->assertSame($outer, $run->register);
	}//end testInRegisterKeepsTheQueryScopeAndEngineAndReadsTheNewRegister()

	public function testInRegisterStartsItsOwnCountOfAppliedClauses(): void {
		$run = new RelatedRowApplyRun(
			qb: $this->createMock(IQueryBuilder::class),
			register: new Register(),
			organisationScopeFor: static fn (): array => [],
			engine: RelatedRowExistsClause::ENGINE_MARIADB
		);
		$run->applied = 3;

		$moved = $run->inRegister(register: new Register());

		$this->assertSame(0, $moved->applied);
		$this->assertSame(3, $run->applied);
	}//end testInRegisterStartsItsOwnCountOfAppliedClauses()
}//end class
