<?php

/**
 * MigrateRegisterFlowsToTable: a flow that cannot be refreshed is logged and counted as failed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Repair\MigrateRegisterFlowsRun;
use OCA\OpenRegister\Repair\MigrateRegisterFlowsToTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Repair\MigrateRegisterFlowsToTable::class)]
#[UsesClass(\OCA\OpenRegister\Repair\MigrateRegisterFlowsRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
class MigrateRegisterFlowsRefreshFailureTest extends TestCase {

	/**
	 * An update that throws is logged with the row's uuid and counted as failed, not as already there.
	 *
	 * @return void
	 */
	public function testAFailedRefreshIsCountedAsFailed(): void {
		$flows = $this->createMock(FlowMapperInterface::class);
		$flows->expects($this->once())->method('update')->willThrowException(new RuntimeException('locked'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[MigrateRegisterFlowsToTable] could not refresh flow-1: locked');
		$tally = new MigrateRegisterFlowsRun();

		$refreshed = (new ReflectionMethod(MigrateRegisterFlowsToTable::class, 'refreshFlow'))->invoke(
			new MigrateRegisterFlowsToTable($flows, $this->createMock(ObjectOperationsInterface::class), $logger),
			new Flow(),
			['uuid' => 'flow-1', 'data' => ['name' => 'Intake']]
		);
		$tally->recordRefresh(refreshed: $refreshed);

		$this->assertFalse(condition: $refreshed);
		$this->assertSame(1, $tally->failed);
		$this->assertSame(0, $tally->already);
	}//end testAFailedRefreshIsCountedAsFailed()
}//end class
