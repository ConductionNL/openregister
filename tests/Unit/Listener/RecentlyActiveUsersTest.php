<?php

/**
 * Unit tests for RecentlyActiveUsers: the users with a session token used within the window.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/realtime-updates/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\RecentlyActiveUsers;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The read of live sessions, and its soft failure.
 */
class RecentlyActiveUsersTest extends TestCase {

	/**
	 * The ids come back as strings in the order the query gives, and the window starts a day before now.
	 *
	 * @return void
	 */
	public function testReturnsTheUserIdsOfTheWindow(): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(['uid' => 'alice'], ['uid' => 42], false);
		$result->expects(self::once())->method('closeCursor');

		$query = $this->query(result: $result);
		$query->expects(self::once())->method('createNamedParameter')->with(1_000_000 - RecentlyActiveUsers::WINDOW_SECONDS)->willReturn(':since');
		$query->expects(self::once())->method('setMaxResults')->with(RecentlyActiveUsers::MAX_USERS)->willReturnSelf();

		self::assertSame(['alice', '42'], $this->users(query: $query)->userIds());
	}//end testReturnsTheUserIdsOfTheWindow()

	/**
	 * A failing read answers no users and is logged, never thrown.
	 *
	 * @return void
	 */
	public function testAFailedReadAnswersNoUsers(): void {
		$query = $this->query(result: null);
		$query->method('executeQuery')->willThrowException(new RuntimeException('no table'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('debug');

		self::assertSame([], $this->users(query: $query, logger: $logger)->userIds());
	}//end testAFailedReadAnswersNoUsers()

	/**
	 * A fluent query builder double whose query answers the result.
	 *
	 * @param IResult|null $result The result, or null to leave executeQuery unset.
	 *
	 * @return IQueryBuilder&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function query(?IResult $result): IQueryBuilder {
		$query = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'selectAlias', 'from', 'where', 'groupBy', 'orderBy'] as $method) {
			$query->method($method)->willReturnSelf();
		}

		$func = $this->createMock(IFunctionBuilder::class);
		$func->method('max')->willReturn($this->createMock(IQueryFunction::class));
		$query->method('func')->willReturn($func);
		$query->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		if ($result !== null) {
			$query->method('executeQuery')->willReturn($result);
		}

		return $query;
	}//end query()

	/**
	 * The service over the query, at a fixed time.
	 *
	 * @param IQueryBuilder        $query  The query builder.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return RecentlyActiveUsers
	 */
	private function users(IQueryBuilder $query, ?LoggerInterface $logger=null): RecentlyActiveUsers {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($query);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1_000_000);

		return new RecentlyActiveUsers(db: $db, time: $time, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end users()
}//end class
