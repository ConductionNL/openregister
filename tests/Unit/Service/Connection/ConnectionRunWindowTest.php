<?php

/**
 * Unit tests for ConnectionRunWindow.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Connection
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Connection;

use Error;
use OCA\OpenRegister\Service\Connection\ConnectionRunWindow;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Connection\ConnectionRunWindow
 */
final class ConnectionRunWindowTest extends TestCase {

	public function testItKeepsTheCurrentAndPreviousRunsApart(): void {
		$current  = [['id' => 'run-2', 'status' => 'failed']];
		$previous = [['id' => 'run-1', 'status' => 'success'], ['id' => 'run-0', 'status' => 'success']];
		$names    = ['sync-1' => ['name' => 'Daily intake', 'source' => 'Zaaksysteem']];

		$window = new ConnectionRunWindow($current, $previous, 1767052800, $names);

		$this->assertSame($current, $window->current);
		$this->assertSame($previous, $window->previous);
		$this->assertSame(1767052800, $window->now);
		$this->assertSame($names, $window->names);
	}//end testItKeepsTheCurrentAndPreviousRunsApart()

	public function testEmptyWindowsStayEmpty(): void {
		$window = new ConnectionRunWindow([], [], 0, []);

		$this->assertSame([], $window->current);
		$this->assertSame([], $window->previous);
		$this->assertSame(0, $window->now);
		$this->assertSame([], $window->names);
	}//end testEmptyWindowsStayEmpty()

	public function testTheWindowCannotBeChangedAfterItIsBuilt(): void {
		$window = new ConnectionRunWindow([], [], 10, []);

		$this->expectException(Error::class);
		$this->expectExceptionMessageMatches('/readonly/');

		$window->now = 20;
	}//end testTheWindowCannotBeChangedAfterItIsBuilt()
}//end class
