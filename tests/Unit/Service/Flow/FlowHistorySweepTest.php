<?php

/**
 * FlowHistorySweep: removing a deleted flow's runs, steps, state and versions.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the flow history sweep.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowRunStepMapperInterface;
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowDeletionSweep;
use OCA\OpenRegister\Service\Flow\FlowHistorySweep;
use OCA\OpenRegister\Service\Flow\FlowServicePlatform;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for FlowHistorySweep.
 */
class FlowHistorySweepTest extends TestCase {

	/**
	 * The run mapper.
	 *
	 * @var FlowRunMapperInterface&MockObject
	 */
	private FlowRunMapperInterface&MockObject $runs;

	/**
	 * The run step mapper.
	 *
	 * @var FlowRunStepMapperInterface&MockObject
	 */
	private FlowRunStepMapperInterface&MockObject $steps;

	/**
	 * The flow state mapper.
	 *
	 * @var FlowStateMapperInterface&MockObject
	 */
	private FlowStateMapperInterface&MockObject $state;

	/**
	 * The flow version mapper (from the container).
	 *
	 * @var FlowVersionMapperInterface&MockObject
	 */
	private FlowVersionMapperInterface&MockObject $versions;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The unit under test.
	 *
	 * @var FlowHistorySweep
	 */
	private FlowHistorySweep $sweep;

	/**
	 * Wire the sweep over mocked mappers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->runs     = $this->createMock(FlowRunMapperInterface::class);
		$this->steps    = $this->createMock(FlowRunStepMapperInterface::class);
		$this->state    = $this->createMock(FlowStateMapperInterface::class);
		$this->versions = $this->createMock(FlowVersionMapperInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$container      = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(FlowVersionMapperInterface::class)->willReturn($this->versions);
		$this->sweep = new FlowHistorySweep(
			sweep: new FlowDeletionSweep(runs: $this->runs, steps: $this->steps, state: $this->state),
			platform: new FlowServicePlatform(
				userSession: $this->createMock(IUserSession::class),
				logger: $this->logger,
				container: $container
			)
		);
	}

	/**
	 * Every run's steps, then the state and the versions of the flow are deleted.
	 *
	 * @return void
	 */
	public function testSweepDeletesTheWholeHistory(): void {
		$this->runs->expects($this->once())->method('deleteByFlow')->with('flow-1')->willReturn(['run-a', 'run-b']);
		$deleted = [];
		$this->steps->expects($this->exactly(2))->method('deleteByRun')->willReturnCallback(
			function (string $runUuid) use (&$deleted): int {
				$deleted[] = $runUuid;
				return 1;
			}
		);
		$this->state->expects($this->once())->method('deleteByFlow')->with('flow-1');
		$this->versions->expects($this->once())->method('deleteByFlow')->with('flow-1');
		$this->logger->expects($this->never())->method('warning');
		$this->sweep->sweep('flow-1');
		$this->assertSame(['run-a', 'run-b'], $deleted);
	}

	/**
	 * A flow without runs still has its state and versions deleted.
	 *
	 * @return void
	 */
	public function testAFlowWithoutRuns(): void {
		$this->runs->method('deleteByFlow')->willReturn([]);
		$this->steps->expects($this->never())->method('deleteByRun');
		$this->state->expects($this->once())->method('deleteByFlow')->with('flow-2');
		$this->versions->expects($this->once())->method('deleteByFlow')->with('flow-2');
		$this->sweep->sweep('flow-2');
	}

	/**
	 * A failure stops the sweep and is logged as a warning, not thrown.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedNotThrown(): void {
		$this->runs->method('deleteByFlow')->willReturn(['run-a']);
		$this->steps->method('deleteByRun')->willThrowException(new RuntimeException('db gone'));
		$this->state->expects($this->never())->method('deleteByFlow');
		$this->versions->expects($this->never())->method('deleteByFlow');
		$this->logger->expects($this->once())->method('warning')->with(
			'[FlowService] Deleted flow flow-3 but could not sweep its history: db gone',
			$this->anything()
		);
		$this->sweep->sweep('flow-3');
	}
}
