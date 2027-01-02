<?php

/**
 * TimeManagerTablesTest: the TimeManager table names are the ones TimeManager creates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\TimeManagerRows;
use OCA\OpenRegister\Service\TimeManagerTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A wrong table name writes to a table TimeManager does not have.
 */
#[CoversClass(TimeManagerTables::class)]
final class TimeManagerTablesTest extends TestCase {

	/**
	 * The four tables are TimeManager's own.
	 *
	 * @return void
	 */
	public function testTheTablesAreTimeManagersOwn(): void {
		$this->assertSame(expected: 'timemanager_client', actual: TimeManagerTables::CLIENTS);
		$this->assertSame(expected: 'timemanager_project', actual: TimeManagerTables::PROJECTS);
		$this->assertSame(expected: 'timemanager_task', actual: TimeManagerTables::TASKS);
		$this->assertSame(expected: 'timemanager_time', actual: TimeManagerTables::TIMES);
	}//end testTheTablesAreTimeManagersOwn()

	/**
	 * The rows class still answers to the names callers outside the capture use.
	 *
	 * @return void
	 */
	public function testTheRowsClassKeepsTheNamesAsAliases(): void {
		$this->assertSame(expected: TimeManagerTables::CLIENTS, actual: TimeManagerRows::CLIENTS);
		$this->assertSame(expected: TimeManagerTables::PROJECTS, actual: TimeManagerRows::PROJECTS);
		$this->assertSame(expected: TimeManagerTables::TASKS, actual: TimeManagerRows::TASKS);
		$this->assertSame(expected: TimeManagerTables::TIMES, actual: TimeManagerRows::TIMES);
	}//end testTheRowsClassKeepsTheNamesAsAliases()
}//end class
