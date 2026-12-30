<?php

/**
 * Tests MigrateRegisterFlowsRun::recordRefresh(), the count of one refresh.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\MigrateRegisterFlowsRun;
use PHPUnit\Framework\TestCase;

/**
 * A refreshed flow counts as already there, a failed refresh as failed.
 */
class MigrateRegisterFlowsRunTest extends TestCase {

	/**
	 * A successful refresh counts as already, nothing else moves.
	 *
	 * @return void
	 */
	public function testRefreshedCountsAsAlready(): void {
		$run = new MigrateRegisterFlowsRun();
		$run->recordRefresh(refreshed: true);

		$this->assertSame(expected: [1, 0, 0, 0], actual: [$run->already, $run->failed, $run->moved, $run->notFlows]);
	}//end testRefreshedCountsAsAlready()

	/**
	 * A failed refresh counts as failed, nothing else moves.
	 *
	 * @return void
	 */
	public function testFailedRefreshCountsAsFailed(): void {
		$run = new MigrateRegisterFlowsRun();
		$run->recordRefresh(refreshed: false);
		$run->recordRefresh(refreshed: false);

		$this->assertSame(expected: [0, 2, 0, 0], actual: [$run->already, $run->failed, $run->moved, $run->notFlows]);
	}//end testFailedRefreshCountsAsFailed()
}//end class
