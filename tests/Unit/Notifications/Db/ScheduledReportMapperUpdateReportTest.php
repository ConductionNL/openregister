<?php

/**
 * Unit tests for ScheduledReportMapper::updateReport.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Db;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportInterface;
use OCA\OpenRegister\Notifications\Db\ScheduledReport;
use OCA\OpenRegister\Notifications\Db\ScheduledReportMapper;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Notifications\Db\ScheduledReportMapper::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\ScheduledReport::class)]
final class ScheduledReportMapperUpdateReportTest extends TestCase {

	/**
	 * A stored row is handed to the mapper's own update.
	 *
	 * @return void
	 */
	public function testAStoredRowIsUpdated(): void {
		$report = new ScheduledReport();
		$mapper = $this->getMockBuilder(className: ScheduledReportMapper::class)
			->setConstructorArgs(arguments: [$this->createMock(originalClassName: IDBConnection::class)])
			->onlyMethods(methods: ['update'])
			->getMock();
		$mapper->expects($this->once())->method('update')->with($report)->willReturnArgument(0);

		$mapper->updateReport(report: $report);
	}//end testAStoredRowIsUpdated()

	/**
	 * Any other implementation of the contract is refused and nothing is written.
	 *
	 * @return void
	 */
	public function testAnythingElseIsRefusedWithoutAWrite(): void {
		$mapper = $this->getMockBuilder(className: ScheduledReportMapper::class)
			->setConstructorArgs(arguments: [$this->createMock(originalClassName: IDBConnection::class)])
			->onlyMethods(methods: ['update'])
			->getMock();
		$mapper->expects($this->never())->method('update');

		$this->expectException(exception: InvalidArgumentException::class);
		$mapper->updateReport(report: $this->createMock(originalClassName: ScheduledReportInterface::class));
	}//end testAnythingElseIsRefusedWithoutAWrite()
}//end class
