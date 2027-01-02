<?php

/**
 * Unit tests for EntryRowReader.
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

use OCA\OpenRegister\Service\LinkServiceRuntimeInterface;
use OCA\OpenRegister\Service\TimeTracker\EntryRowLookup;
use OCA\OpenRegister\Service\TimeTracker\EntryRowReader;
use OCA\OpenRegister\Service\TimeTracker\TimeTrackerEntryInfo;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * One TimeManager row read by uuid for its owner: its metadata, nothing when absent, nothing when the query fails.
 *
 * @covers \OCA\OpenRegister\Service\TimeTracker\EntryRowReader
 * @uses   \OCA\OpenRegister\Service\TimeTracker\EntryRowLookup
 * @uses   \OCA\OpenRegister\Service\TimeTracker\TimeTrackerEntryInfo
 */
final class EntryRowReaderTest extends TestCase
{
	/**
	 * A reader over a query that answers with the given row.
	 *
	 * @param array<string, mixed>|false $row    The row, or false for none.
	 * @param LoggerInterface|null       $logger The logger, or a silent one.
	 *
	 * @return EntryRowReader
	 */
	private function reader(array|false $row, ?LoggerInterface $logger=null): EntryRowReader {
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetch')->willReturn($row);
		$qb = $this->createMock(originalClassName: IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($this->createMock(originalClassName: IExpressionBuilder::class));
		$qb->method('executeQuery')->willReturn($result);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$runtime = $this->createMock(originalClassName: LinkServiceRuntimeInterface::class);
		$runtime->method('logger')->willReturn($logger ?? $this->createMock(originalClassName: LoggerInterface::class));

		return new EntryRowReader(db: $db, entryInfo: new TimeTrackerEntryInfo(), runtime: $runtime);
	}//end reader()

	/**
	 * A found row becomes its name, duration, billable flag and start.
	 *
	 * @return void
	 */
	public function testAFoundRowBecomesItsMetadata(): void {
		$info = $this->reader(row: ['name' => 'Standup', 'duration' => 1.5, 'payed' => 0, 'start' => '2026-01-02 09:00:00'])
			->fetchRow(lookup: new EntryRowLookup(table: 'timemanager_time', uuid: 'tim-1', uid: 'bob'));

		self::assertNotNull(actual: $info);
		self::assertSame(expected: 'Standup', actual: $info['name']);
		self::assertTrue(condition: $info['billable']);
		self::assertSame(expected: '2026-01-02 09:00:00', actual: $info['startedAt']->format('Y-m-d H:i:s'));
	}//end testAFoundRowBecomesItsMetadata()

	/**
	 * No row for the uuid and user gives nothing.
	 *
	 * @return void
	 */
	public function testNoRowGivesNothing(): void {
		self::assertNull(actual: $this->reader(row: false)->fetchRow(lookup: new EntryRowLookup(table: 't', uuid: 'u', uid: 'bob')));
	}//end testNoRowGivesNothing()

	/**
	 * A failing query gives nothing and is logged at debug level.
	 *
	 * @return void
	 */
	public function testAFailingQueryGivesNothingAndIsLogged(): void {
		$qb = $this->createMock(originalClassName: IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($this->createMock(originalClassName: IExpressionBuilder::class));
		$qb->method('executeQuery')->willThrowException(new RuntimeException('no table'));
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('TimeTrackerLinkService::queryRowByUuid failed: no table');
		$runtime = $this->createMock(originalClassName: LinkServiceRuntimeInterface::class);
		$runtime->method('logger')->willReturn($logger);
		$reader = new EntryRowReader(db: $db, entryInfo: new TimeTrackerEntryInfo(), runtime: $runtime);

		self::assertNull(actual: $reader->fetchRow(lookup: new EntryRowLookup(table: 't', uuid: 'u', uid: 'bob')));
	}//end testAFailingQueryGivesNothingAndIsLogged()
}//end class
