<?php

/**
 * SharedMasterDataUnreadableTableTest — a declaration table that cannot be
 * read (the migration has not run yet) declares nothing, and fails soft.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\SharedMasterDataService;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(SharedMasterDataService::class)]
final class SharedMasterDataUnreadableTableTest extends TestCase {

	public function testAnUnreadableDeclarationTableSharesNothing(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->expects($this->exactly(2))->method('executeQuery')->willThrowException(new RuntimeException('no such column: shared_with'));

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$service = new SharedMasterDataService($db);

		$this->assertSame([], $service->sharedIds(SharedMasterDataService::REGISTERS, ['org-b-uuid']));
		$this->assertSame([], $service->sharedIds(SharedMasterDataService::SCHEMAS, ['org-b-uuid']));
	}//end testAnUnreadableDeclarationTableSharesNothing()
}//end class
