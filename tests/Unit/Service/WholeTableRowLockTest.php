<?php

/**
 * WholeTableRowLock: the lock on every row of a schema's table, taken only on a server that supports it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;


use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Service\WholeTableRowLock;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/retention-management/spec.md#requirement-a-frozen-record-cannot-be-deleted
 */
#[CoversClass(\OCA\OpenRegister\Service\WholeTableRowLock::class)]
class WholeTableRowLockTest extends TestCase {

	private function register(): Register {
		$register = new Register();
		$register->setId(4);
		return $register;
	}

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(9);
		return $schema;
	}

	private function lockWith(MockObject&IDBConnection $db): WholeTableRowLock {
		$tables = $this->createMock(ObjectTablesInterface::class);
		$tables->method('getTableNameForRegisterSchema')->willReturn('or_table_4_9');
		return new WholeTableRowLock($tables, $db);
	}

	public function testSqliteTakesNoLock(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_SQLITE);
		$db->expects($this->never())->method('executeStatement');
		$db->expects($this->never())->method('executeQuery');
		$db->expects($this->never())->method('getQueryBuilder');

		$this->lockWith($db)->hold($this->register(), $this->schema());
	}

	/**
	 * @return array{0: MockObject&IDBConnection, 1: MockObject&IQueryBuilder}
	 */
	private function connectionWithSelect(string $provider): array {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('x = y');
		$query = $this->createMock(IQueryBuilder::class);
		$query->method('select')->willReturnSelf();
		$query->method('from')->willReturnSelf();
		$query->method('where')->willReturnSelf();
		$query->method('andWhere')->willReturnSelf();
		$query->method('expr')->willReturn($expr);
		$query->method('createNamedParameter')->willReturn(':p');
		$query->method('getSQL')->willReturn('SELECT _uuid FROM or_table_4_9 WHERE _register = :p');
		$query->method('getParameters')->willReturn([]);
		$query->method('getParameterTypes')->willReturn([]);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn($provider);
		$db->method('getQueryBuilder')->willReturn($query);
		return [$db, $query];
	}

	public function testPostgresSetsALockTimeoutThenLocksEveryRow(): void {
		[$db] = $this->connectionWithSelect(IDBConnection::PLATFORM_POSTGRES);
		$db->expects($this->once())->method('executeStatement')
			->with("SET LOCAL lock_timeout = '50s'");
		$result = $this->createMock(\OCP\DB\IResult::class);
		$result->expects($this->once())->method('closeCursor');
		$db->expects($this->once())->method('executeQuery')
			->with($this->stringEndsWith(' FOR UPDATE'))
			->willReturn($result);

		$this->lockWith($db)->hold($this->register(), $this->schema());
	}

	public function testMysqlLocksRowsWithoutALockTimeoutStatement(): void {
		[$db] = $this->connectionWithSelect(IDBConnection::PLATFORM_MYSQL);
		$db->expects($this->never())->method('executeStatement');
		$result = $this->createMock(\OCP\DB\IResult::class);
		$result->expects($this->once())->method('closeCursor');
		$db->expects($this->once())->method('executeQuery')
			->with($this->stringEndsWith(' FOR UPDATE'))
			->willReturn($result);

		$this->lockWith($db)->hold($this->register(), $this->schema());
	}
}
