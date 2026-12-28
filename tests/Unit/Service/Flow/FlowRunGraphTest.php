<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunGraph;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowRunGraphTest extends TestCase {
	private function graph(): FlowRunGraph {
		return new FlowRunGraph(
			stores: new FlowRunStores(mapper: $this->createMock(FlowRunMapperInterface::class), stateMapper: $this->createMock(FlowStateMapperInterface::class)),
			container: $this->createMock(ContainerInterface::class)
		);
	}

	public function testAnUnpinnedRunWalksTheDocumentItWasGiven(): void {
		$flow = ['uuid' => 'f1', 'nodes' => [['id' => 'a']]];
		$pass = new FlowRunPass(run: new FlowRun(), flow: $flow, subject: new \stdClass());

		$pinned = $this->graph()->pinned(pass: $pass);

		$this->assertNotNull($pinned);
		$this->assertSame($flow, $pinned->flow);
		$this->assertSame($pass->run, $pinned->run);
	}

	public function testWithoutStreamPersistenceThereIsNoStreamWalk(): void {
		$pass = new FlowRunPass(run: new FlowRun(), flow: [], subject: new \stdClass());

		$this->assertNull($this->graph()->streamWalkFor(pass: $pass, advance: null));
	}
}
