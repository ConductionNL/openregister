<?php

/**
 * Tail test for FederatedShareMapper::findAll(): each filter narrows the read by equality.
 *
 * Every `column => value` filter of the list query becomes one equality
 * condition, bound as a parameter, before the organisation filter and the read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/federation/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapper;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FederatedShareMapper::class)]
#[UsesClass(TenancyServices::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\FederatedShare::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FederatedShareMapperFiltersTailTest extends TestCase {

	public function testEachFilterBecomesABoundEqualityBeforeTheRead(): void {
		$conditions = [];
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $column, string $param): string => "$column = $param");
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('setFirstResult')->willReturnSelf();
		$qb->method('createNamedParameter')->willReturnCallback(static fn (mixed $value): string => ':' . $value);
		$qb->method('andWhere')->willReturnCallback(
			function (string $condition) use (&$conditions, &$qb): IQueryBuilder {
				$conditions[] = $condition;
				return $qb;
			}
		);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$share = new FederatedShare();
		$mapper = new class($db, new TenancyServices($this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)), $this->createMock(IAppConfig::class), [$share]) extends FederatedShareMapper {
			public function __construct(IDBConnection $db, TenancyServices $tenancy, IAppConfig $appConfig, private array $rows) {
				parent::__construct($db, $tenancy, $appConfig);
			}

			protected function applyOrganisationFilter(
				IQueryBuilder $qb,
				string $columnName = 'organisation',
				bool $allowNullOrg = false,
				string $tableAlias = '',
				bool $multiTenancyEnabled = true,
			): void {
			}

			protected function findEntities(IQueryBuilder $query): array {
				return $this->rows;
			}
		};

		$found = $mapper->findAll(new ListQuery(filters: ['status' => 'active', 'scope' => 'object']));

		$this->assertSame([$share], $found);
		$this->assertSame(['status = :active', 'scope = :object'], $conditions);
	}
}
