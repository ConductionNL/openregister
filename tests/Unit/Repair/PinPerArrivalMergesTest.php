<?php

/**
 * Stored flows keep their merges firing once per arriving branch.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowGraphMaintenanceInterface;
use OCA\OpenRegister\Repair\PerArrivalMergePin;
use OCA\OpenRegister\Repair\PinPerArrivalMerges;
use OCA\OpenRegister\Service\Flow\FlowGraphMaintenance;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Repair\PinPerArrivalMerges
 * @covers \OCA\OpenRegister\Repair\PerArrivalMergePin
 * @covers \OCA\OpenRegister\Service\Flow\FlowGraphMaintenance
 */
class PinPerArrivalMergesTest extends TestCase {

	/**
	 * A stored flow.
	 *
	 * @param string $uuid   Its uuid.
	 * @param bool   $merges Whether two edges lead to one node.
	 *
	 * @return Flow The flow.
	 */
	private static function flow(string $uuid, bool $merges): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);
		$flow->setNodes([['id' => 'a', 'type' => 'pass'], ['id' => 'b', 'type' => 'pass'], ['id' => 'm', 'type' => 'pass']]);
		$edges = [['id' => 'a-m', 'from' => 'a', 'to' => 'm']];
		if ($merges === true) {
			$edges[] = ['id' => 'b-m', 'from' => 'b', 'to' => 'm'];
		}

		$flow->setEdges($edges);
		return $flow;
	}//end flow()

	/**
	 * The step over these flows and this flag state.
	 *
	 * @param array<int, Flow>  $flows   The stored flows.
	 * @param bool              $ran     Whether the flag is already set.
	 * @param array<int, Flow>  $written Receives every flow written.
	 * @param array<int, mixed> $flags   Receives every flag write.
	 *
	 * @return PinPerArrivalMerges The step.
	 */
	private function step(array $flows, bool $ran, array &$written, array &$flags): PinPerArrivalMerges {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findAllFlows')->willReturn($flows);
		$byUuid = [];
		foreach ($flows as $flow) {
			$byUuid[$flow->getUuid()] = $flow;
		}

		$mapper->method('findByUuid')->willReturnCallback(fn (string $uuid): Flow => $byUuid[$uuid]);
		$mapper->method('update')->willReturnCallback(function (Flow $flow) use (&$written): Flow {
			$written[] = $flow;
			return $flow;
		});

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(FlowGraphMaintenanceInterface::class)->willReturn(new FlowGraphMaintenance($mapper));

		$config = $this->createMock(IAppConfig::class);
		$config->method('hasKey')->willReturn($ran);
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value) use (&$flags): bool {
			$flags[] = [$app, $key, $value];
			return true;
		});

		return new PinPerArrivalMerges($container, $config);
	}//end step()

	/**
	 * The first run pins only the flow that has a merge and sets the flag.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-the-first-upgrade-pins-a-later-one-does-not
	 *
	 * @return void
	 */
	public function testItPinsTheMergesOfStoredFlowsOnceAndSetsTheFlag(): void {
		$written = [];
		$flags   = [];
		$this->step(flows: [self::flow('f-1', true), self::flow('f-2', false)], ran: false, written: $written, flags: $flags)
			->run($this->createMock(IOutput::class));

		$this->assertCount(1, $written, 'only the flow with a merge is written');
		$this->assertSame('f-1', $written[0]->getUuid());
		$this->assertSame('each', $written[0]->getNodes()[2]['merge']);
		$this->assertSame([['openregister', PinPerArrivalMerges::DONE_FLAG, 'yes']], $flags);
	}//end testItPinsTheMergesOfStoredFlowsOnceAndSetsTheFlag()

	/**
	 * A run after the flag is set writes no flow.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-the-first-upgrade-pins-a-later-one-does-not
	 *
	 * @return void
	 */
	public function testASecondUpgradeLeavesFlowsSavedSinceAlone(): void {
		$written = [];
		$flags   = [];
		$this->step(flows: [self::flow('f-1', true)], ran: true, written: $written, flags: $flags)
			->run($this->createMock(IOutput::class));

		$this->assertSame([], $written);
		$this->assertSame([], $flags);
	}//end testASecondUpgradeLeavesFlowsSavedSinceAlone()

	public function testAnUnreadableStoreLeavesTheFlagUnsetSoTheNextUpgradeRetries(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no table'));
		$config = $this->createMock(IAppConfig::class);
		$config->method('hasKey')->willReturn(false);
		$config->expects($this->never())->method('setValueString');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning');

		(new PinPerArrivalMerges($container, $config))->run($output);
	}//end testAnUnreadableStoreLeavesTheFlagUnsetSoTheNextUpgradeRetries()

	public function testAFlowThatCannotBeWrittenIsNamedAndTheOthersArePinned(): void {
		$flows = $this->createMock(FlowGraphMaintenanceInterface::class);
		$flows->method('graphs')->willReturn([
			['uuid' => 'f-1', 'nodes' => self::flow('f-1', true)->getNodes(), 'edges' => self::flow('f-1', true)->getEdges()],
			['uuid' => 'f-2', 'nodes' => self::flow('f-2', true)->getNodes(), 'edges' => self::flow('f-2', true)->getEdges()],
		]);
		$written = [];
		$flows->method('replaceNodes')->willReturnCallback(function (string $uuid) use (&$written): void {
			if ($uuid === 'f-1') {
				throw new RuntimeException('locked');
			}

			$written[] = $uuid;
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($flows);
		$config = $this->createMock(IAppConfig::class);
		$config->method('hasKey')->willReturn(false);
		$config->expects($this->once())->method('setValueString');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('"f-1"'));

		(new PinPerArrivalMerges($container, $config))->run($output);
		$this->assertSame(['f-2'], $written);
	}//end testAFlowThatCannotBeWrittenIsNamedAndTheOthersArePinned()

	public function testOnlyUndeclaredMergesArePinned(): void {
		$pin   = new PerArrivalMergePin();
		$edges = [['from' => 'a', 'to' => 'm'], ['from' => 'b', 'to' => ['m', 'solo']], ['from' => 'c', 'to' => 'j'], ['from' => 'd', 'to' => 'j']];
		$nodes = $pin->pinned(
			nodes: [['id' => 'm', 'type' => 'pass'], ['id' => 'solo', 'type' => 'pass'], ['id' => 'j', 'type' => 'openregister.join']],
			edges: $edges
		);

		$this->assertSame('each', $nodes[0]['merge']);
		$this->assertArrayNotHasKey('merge', $nodes[1], 'one edge leads to it');
		$this->assertArrayNotHasKey('merge', $nodes[2], 'a join step always waits');

		$this->assertNull($pin->pinned(nodes: [['id' => 'm', 'type' => 'pass', 'merge' => 'all']], edges: $edges), 'a declared rule is kept');
		$this->assertNull($pin->pinned(nodes: [['id' => 'm', 'type' => 'pass', 'join' => true]], edges: $edges), 'an AND-join is no merge');
	}//end testOnlyUndeclaredMergesArePinned()
}//end class
