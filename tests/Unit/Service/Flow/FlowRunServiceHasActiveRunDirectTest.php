<?php

/**
 * FlowRunService::hasActiveRun called by name: the scheduler's "is tick N still going" answer is the run mapper's, for that flow.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see FlowRunService::hasActiveRun()}.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunWalkServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStreamStores::class)]
final class FlowRunServiceHasActiveRunDirectTest extends TestCase {

	/**
	 * The run rows.
	 *
	 * @var FlowRunMapper&MockObject
	 */
	private FlowRunMapper&MockObject $runs;

	/**
	 * The service over a mocked run mapper.
	 *
	 * @return FlowRunService The service.
	 */
	private function service(): FlowRunService {
		$this->runs = $this->createMock(originalClassName: FlowRunMapper::class);

		return new FlowRunService(
			stores: new FlowRunStores(mapper: $this->runs, stateMapper: $this->createMock(originalClassName: FlowStateMapper::class)),
			walk: new FlowRunWalkServices(
				engine: $this->createMock(originalClassName: FlowEngine::class),
				registry: $this->createMock(originalClassName: FlowNodeRegistry::class)
			),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			container: $this->createMock(originalClassName: ContainerInterface::class)
		);
	}//end service()

	/**
	 * A flow with an unfinished run answers true, asked once for that flow.
	 *
	 * @return void
	 */
	public function testAnUnfinishedRunIsActive(): void {
		$service = $this->service();
		$this->runs->expects(self::once())->method('hasActiveRun')->with('flow-1')->willReturn(true);

		self::assertTrue(condition: $service->hasActiveRun(flowId: 'flow-1'));
	}//end testAnUnfinishedRunIsActive()

	/**
	 * A flow whose runs all finished answers false.
	 *
	 * @return void
	 */
	public function testOnlyFinishedRunsIsNotActive(): void {
		$service = $this->service();
		$this->runs->expects(self::once())->method('hasActiveRun')->with('flow-2')->willReturn(false);

		self::assertFalse(condition: $service->hasActiveRun(flowId: 'flow-2'));
	}//end testOnlyFinishedRunsIsNotActive()
}//end class
