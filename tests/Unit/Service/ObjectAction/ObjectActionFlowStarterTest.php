<?php

/**
 * Unit tests for the flow starter: the writeOnly inputs are held only while
 * the run starts, the stored flow is found from the body, and steps and flow
 * bodies take their own route into the flow engine.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Flow\FlowRunOptions;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\MacroActionResolver;
use OCA\OpenRegister\Service\ObjectAction\FlowBodyRun;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionFlowEngines;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionFlowStarter;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionStepsFlow;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionTarget;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ObjectActionFlowStarterTest extends TestCase {

	private const FLOW_UUID = '0f9c6a52-3d1e-4b7a-9c2f-5e8d1a6b4c30';

	private ObjectActionStepsFlow&MockObject $steps;

	private FlowService&MockObject $flows;

	private MacroActionResolver&MockObject $macros;

	protected function setUp(): void {
		parent::setUp();
		$this->steps  = $this->createMock(ObjectActionStepsFlow::class);
		$this->flows  = $this->createMock(FlowService::class);
		$this->macros = $this->createMock(MacroActionResolver::class);
	}//end setUp()

	/**
	 * The starter over the mocked engines.
	 *
	 * @return ObjectActionFlowStarter The starter.
	 */
	private function starter(): ObjectActionFlowStarter {
		return new ObjectActionFlowStarter(new ObjectActionFlowEngines($this->steps, $this->flows, $this->macros));
	}//end starter()

	/**
	 * A body run of the given action on an object with a known uuid.
	 *
	 * @param ObjectActionDefinition $definition The action.
	 * @param array<string, mixed>   $storable   The inputs without writeOnly ones.
	 *
	 * @return FlowBodyRun The run.
	 */
	private function bodyRun(ObjectActionDefinition $definition, array $storable=[]): FlowBodyRun {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		return new FlowBodyRun(new ObjectActionTarget($object, new Schema(), 'reg', 'sch'), $definition, $storable);
	}//end bodyRun()

	/**
	 * A finished flow run.
	 *
	 * @return FlowRun The run.
	 */
	private function flowRun(): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus(FlowRun::STATUS_COMPLETED);
		return $run;
	}//end flowRun()

	public function testAStepsBodyRunsItsStoredFlowAsAManualActionRunWithTheSecretHeld(): void {
		$definition = ObjectActionDefinition::fromDeclaration('sign', ['steps' => []]);
		$this->steps->expects($this->once())->method('flowFor')->willReturn('steps-flow');
		$seen = null;
		$this->flows->expects($this->never())->method('run');
		$this->flows->expects($this->once())->method('runForAction')->willReturnCallback(
			function (string $uuid, FlowRunOptions $options) use (&$seen): FlowRun {
				$this->assertSame('steps-flow', $uuid);
				$this->assertSame(['uuid' => 'obj-1', 'register' => 'reg', 'schema' => 'sch'], $options->subject);
				$this->assertSame(Flow::TRIGGER_MANUAL, $options->trigger);
				$this->assertTrue($options->sync);
				$this->assertSame('sign', $options->context['action']);
				$this->assertSame(['note' => 'ok'], $options->context['inputs']);
				$seen = $options->context[ObjectActionSecrets::CONTEXT_KEY];
				$this->assertSame(['pin' => '1234'], (new ObjectActionSecrets())->read($seen));
				return $this->flowRun();
			}
		);

		$start = $this->starter()->start($this->bodyRun($definition, ['note' => 'ok']), ['pin' => '1234']);

		$this->assertSame('steps-flow', $start->flowUuid);
		$this->assertSame('run-1', $start->run->getUuid());
		$this->assertSame([], (new ObjectActionSecrets())->read($seen));
	}//end testAStepsBodyRunsItsStoredFlowAsAManualActionRunWithTheSecretHeld()

	public function testWithoutWriteOnlyInputsTheContextCarriesNoSecretReference(): void {
		$definition = ObjectActionDefinition::fromDeclaration('sign', ['steps' => []]);
		$this->steps->method('flowFor')->willReturn('steps-flow');
		$this->flows->expects($this->once())->method('runForAction')->willReturnCallback(
			function (string $uuid, FlowRunOptions $options): FlowRun {
				$this->assertSame(['action' => 'sign', 'inputs' => []], $options->context);
				return $this->flowRun();
			}
		);

		$this->starter()->start($this->bodyRun($definition), []);
	}//end testWithoutWriteOnlyInputsTheContextCarriesNoSecretReference()

	public function testTheSecretIsReleasedWhenTheStartThrows(): void {
		$definition = ObjectActionDefinition::fromDeclaration('sign', ['steps' => []]);
		$this->steps->method('flowFor')->willReturn('steps-flow');
		$seen = null;
		$this->flows->method('runForAction')->willReturnCallback(
			function (string $uuid, FlowRunOptions $options) use (&$seen): FlowRun {
				$seen = $options->context[ObjectActionSecrets::CONTEXT_KEY];
				throw new RuntimeException('No engine.');
			}
		);

		try {
			$this->starter()->start($this->bodyRun($definition), ['pin' => '1234']);
			$this->fail('The start should have thrown.');
		} catch (RuntimeException $e) {
			$this->assertSame('No engine.', $e->getMessage());
		}

		$this->assertNotNull($seen);
		$this->assertSame([], (new ObjectActionSecrets())->read($seen));
	}//end testTheSecretIsReleasedWhenTheStartThrows()

	public function testAFlowBodyNamingAUuidRunsThatFlowDirectly(): void {
		$definition = ObjectActionDefinition::fromDeclaration('close', ['flow' => self::FLOW_UUID, 'mode' => 'async']);
		$this->macros->expects($this->never())->method('declaredFlowUuid');
		$this->flows->expects($this->never())->method('runForAction');
		$this->flows->expects($this->once())->method('run')
			->with(self::FLOW_UUID, ['uuid' => 'obj-1', 'register' => 'reg', 'schema' => 'sch'], ['action' => 'close', 'inputs' => []], false)
			->willReturn($this->flowRun());

		$start = $this->starter()->start($this->bodyRun($definition), []);

		$this->assertSame(self::FLOW_UUID, $start->flowUuid);
	}//end testAFlowBodyNamingAUuidRunsThatFlowDirectly()

	public function testAFlowBodyNamingAMacroRunsTheFlowItsSchemaDeclares(): void {
		$definition = ObjectActionDefinition::fromDeclaration('close', ['flow' => 'close-and-notify']);
		$this->macros->expects($this->once())->method('declaredFlowUuid')
			->with($this->isInstanceOf(Schema::class), 'close-and-notify')
			->willReturn(self::FLOW_UUID);
		$this->flows->expects($this->once())->method('run')
			->with(self::FLOW_UUID, $this->anything(), $this->anything(), true)
			->willReturn($this->flowRun());

		$start = $this->starter()->start($this->bodyRun($definition), []);

		$this->assertSame(self::FLOW_UUID, $start->flowUuid);
	}//end testAFlowBodyNamingAMacroRunsTheFlowItsSchemaDeclares()

	public function testAnUndeclaredFlowNameIsPassedOnAsGiven(): void {
		$definition = ObjectActionDefinition::fromDeclaration('close', ['flow' => 'unknown']);
		$this->macros->method('declaredFlowUuid')->willReturn(null);
		$this->flows->expects($this->once())->method('run')->with('unknown')->willReturn($this->flowRun());

		$start = $this->starter()->start($this->bodyRun($definition), []);

		$this->assertSame('unknown', $start->flowUuid);
	}//end testAnUndeclaredFlowNameIsPassedOnAsGiven()
}//end class
