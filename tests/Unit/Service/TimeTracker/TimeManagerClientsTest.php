<?php

/**
 * Unit tests for TimeManagerClients.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\TimeTracker
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TimeTracker;

use Exception;
use OCA\OpenRegister\Service\LinkServiceRuntimeInterface;
use OCA\OpenRegister\Service\TimeTracker\ClientSearch;
use OCA\OpenRegister\Service\TimeTracker\NewClient;
use OCA\OpenRegister\Service\TimeTracker\TimeManagerClients;
use OCA\OpenRegister\Service\TimeTracker\TimeTrackerEntryInfo;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A new TimeManager client row, and the user's clients as picker rows.
 *
 * @covers \OCA\OpenRegister\Service\TimeTracker\TimeManagerClients
 * @uses   \OCA\OpenRegister\Service\TimeTracker\ClientSearch
 * @uses   \OCA\OpenRegister\Service\TimeTracker\NewClient
 * @uses   \OCA\OpenRegister\Service\TimeTracker\TimeTrackerEntryInfo
 */
final class TimeManagerClientsTest extends TestCase
{
	/**
	 * A client mapper that names its table.
	 *
	 * @return object
	 */
	private function clientMapper(): object {
		return new class {
			/**
			 * The table name.
			 *
			 * @return string
			 */
			public function getTableName(): string {
				return 'timemanager_client';
			}//end getTableName()
		};
	}//end clientMapper()

	/**
	 * The clients over a database and a logger.
	 *
	 * @param IDBConnection   $db     The database.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return TimeManagerClients
	 */
	private function clients(IDBConnection $db, LoggerInterface $logger): TimeManagerClients {
		$runtime = $this->createMock(originalClassName: LinkServiceRuntimeInterface::class);
		$runtime->method('logger')->willReturn($logger);

		return new TimeManagerClients(db: $db, entryInfo: new TimeTrackerEntryInfo(), runtime: $runtime);
	}//end clients()

	/**
	 * create() inserts a live row for the user into the mapper's table and returns its new v4 uuid.
	 *
	 * @return void
	 */
	public function testCreateInsertsALiveRowAndReturnsItsUuid(): void {
		$values = [];
		$qb     = $this->createMock(originalClassName: IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnCallback(static fn (mixed $value): string => (string)$value);
		$qb->expects($this->once())->method('insert')->with('timemanager_client')->willReturnSelf();
		$qb->method('values')->willReturnCallback(
			function (array $given) use (&$values, $qb): IQueryBuilder {
				$values = $given;
				return $qb;
			}
		);
		$qb->expects($this->once())->method('executeStatement')->willReturn(1);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$uuid = $this->clients(db: $db, logger: $this->createMock(originalClassName: LoggerInterface::class))
			->create(clientMapper: $this->clientMapper(), client: new NewClient(name: 'Acme', uid: 'bob'));

		self::assertMatchesRegularExpression(pattern: '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', string: $uuid);
		self::assertSame(expected: 'Acme', actual: $values['name']);
		self::assertSame(expected: 'bob', actual: $values['user_id']);
		self::assertSame(expected: $uuid, actual: $values['uuid']);
		self::assertSame(expected: '', actual: $values['status']);
		self::assertSame(expected: '', actual: $values['commit']);
	}//end testCreateInsertsALiveRowAndReturnsItsUuid()

	/**
	 * A failing insert is logged and refused as a 500.
	 *
	 * @return void
	 */
	public function testAFailingInsertIsRefusedAsA500(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new RuntimeException('read-only'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('TimeTrackerLinkService::createAndLinkClient failed: read-only');

		$this->expectException(exception: Exception::class);
		$this->expectExceptionCode(code: 500);
		$this->clients(db: $db, logger: $logger)->create(clientMapper: $this->clientMapper(), client: new NewClient(name: 'Acme', uid: 'bob'));
	}//end testAFailingInsertIsRefusedAsA500()

	/**
	 * pickerRows() lists the user's clients that have a uuid, as picker rows.
	 *
	 * @return void
	 */
	public function testPickerRowsListClientsWithAUuid(): void {
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(['uuid' => 'cli-1', 'name' => 'Acme'], ['uuid' => '', 'name' => 'Broken'], false);
		$result->expects($this->once())->method('closeCursor');
		$qb = $this->createMock(originalClassName: IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'orderBy'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($this->createMock(originalClassName: IExpressionBuilder::class));
		$qb->method('executeQuery')->willReturn($result);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$db->expects($this->once())->method('escapeLikeParameter')->with('Ac')->willReturn('Ac');

		$rows = $this->clients(db: $db, logger: $this->createMock(originalClassName: LoggerInterface::class))
			->pickerRows(clientMapper: $this->clientMapper(), search: new ClientSearch(uid: 'bob', search: 'Ac'));

		self::assertSame(expected: [['id' => 'cli-1', 'kind' => 'client', 'name' => 'Acme', 'title' => 'Acme']], actual: $rows);
	}//end testPickerRowsListClientsWithAUuid()

	/**
	 * A failing client query lists nothing.
	 *
	 * @return void
	 */
	public function testAFailingQueryListsNothing(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new RuntimeException('gone'));

		$rows = $this->clients(db: $db, logger: $this->createMock(originalClassName: LoggerInterface::class))
			->pickerRows(clientMapper: $this->clientMapper(), search: new ClientSearch(uid: 'bob'));

		self::assertSame(expected: [], actual: $rows);
	}//end testAFailingQueryListsNothing()
}//end class
