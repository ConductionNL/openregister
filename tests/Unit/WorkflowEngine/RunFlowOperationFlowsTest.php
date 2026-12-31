<?php

/**
 * RunFlowOperationFlows carries the flow mapper and the run service.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\WorkflowEngine
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\WorkflowEngine;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\WorkflowEngine\RunFlowOperationFlows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * RunFlowOperationFlows carries the flow mapper and the run service.
 */
#[CoversClass(RunFlowOperationFlows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(FlowRunQueueOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RunFlowOperationFlowsTest extends TestCase {
	public function testCarriesMapperAndRunner(): void {
		$flows  = $this->createMock(FlowMapperInterface::class);
		$runner = $this->createMock(FlowRunServiceInterface::class);

		$bundle = new RunFlowOperationFlows(flows: $flows, runner: $runner);

		self::assertSame($flows, $bundle->flows);
		self::assertSame($runner, $bundle->runner);
	}

	public function testNamedKeepsOnlyTheFlowsWithThatName(): void {
		$first = $this->flowNamed('sync');
		$other = $this->flowNamed('other');
		$again = $this->flowNamed('sync');
		$flows = $this->createMock(FlowMapperInterface::class);
		$flows->expects(self::once())->method('findAllFlows')->willReturn([$first, $other, $again]);

		$bundle = new RunFlowOperationFlows(flows: $flows, runner: $this->createMock(FlowRunServiceInterface::class));

		self::assertSame([$first, $again], $bundle->named(name: 'sync'));
		self::assertSame([], (new RunFlowOperationFlows(flows: $this->emptyMapper(), runner: $this->createMock(FlowRunServiceInterface::class)))->named(name: 'sync'));
	}

	public function testQueueRunsTheFlowAsItsOwnerForTheSubject(): void {
		$flow = $this->getMockBuilder(Flow::class)->disableOriginalConstructor()->addMethods(['getUuid', 'getOwner'])->getMock();
		$flow->method('getUuid')->willReturn('flow-1');
		$flow->method('getOwner')->willReturn('alice');
		$subject = ['uuid' => 'obj-1', 'register' => '3', 'schema' => '7'];
		$seen    = [];
		$runner  = $this->createMock(FlowRunServiceInterface::class);
		$run     = $this->createStub(FlowRun::class);
		$runner->expects(self::once())->method('queueRun')->willReturnCallback(
			static function (string $flowId, FlowRunQueueOptions $options) use (&$seen, $run): FlowRun {
				$seen = [$flowId, $options->subject, $options->trigger, $options->user];
				return $run;
			}
		);

		(new RunFlowOperationFlows(flows: $this->createMock(FlowMapperInterface::class), runner: $runner))->queue(flow: $flow, subject: $subject);

		self::assertSame(['flow-1', $subject, 'nextcloud-flow', 'alice'], $seen);
	}

	private function flowNamed(string $name): Flow {
		$flow = $this->getMockBuilder(Flow::class)->disableOriginalConstructor()->addMethods(['getName'])->getMock();
		$flow->method('getName')->willReturn($name);
		return $flow;
	}

	private function emptyMapper(): FlowMapperInterface {
		$flows = $this->createMock(FlowMapperInterface::class);
		$flows->method('findAllFlows')->willReturn([]);
		return $flows;
	}
}
