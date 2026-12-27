<?php

/**
 * Unit test for ObjectActionFlowStarter.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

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
use OCA\OpenRegister\Service\ObjectAction\ObjectActionStepsFlow;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionTarget;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\ObjectAction\ObjectActionFlowStarter
 */
class ObjectActionFlowStarterTest extends TestCase {

	private const FLOW_UUID = '0b0c0d0e-1111-4222-8333-444455556666';

	/**
	 * The flow service double.
	 *
	 * @var FlowService&MockObject
	 */
	private FlowService&MockObject $flows;

	/**
	 * The macro resolver double.
	 *
	 * @var MacroActionResolver&MockObject
	 */
	private MacroActionResolver&MockObject $macros;

	/**
	 * The steps flow double.
	 *
	 * @var ObjectActionStepsFlow&MockObject
	 */
	private ObjectActionStepsFlow&MockObject $steps;

	protected function setUp(): void {
		$this->flows  = $this->createMock(originalClassName: FlowService::class);
		$this->macros = $this->createMock(originalClassName: MacroActionResolver::class);
		$this->steps  = $this->createMock(originalClassName: ObjectActionStepsFlow::class);
	}

	private function starter(): ObjectActionFlowStarter {
		return new ObjectActionFlowStarter(engines: new ObjectActionFlowEngines(steps: $this->steps, flows: $this->flows, macros: $this->macros));
	}

	private function bodyRun(array $declaration): FlowBodyRun {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		return new FlowBodyRun(
			target: new ObjectActionTarget(object: $object, schema: new Schema(), register: 'zaken', schemaRef: 'zaak'),
			definition: ObjectActionDefinition::fromDeclaration(key: 'close', definition: $declaration),
			storable: []
		);
	}

	public function testAFlowNamedByUuidRunsSynchronouslyOnTheSubject(): void {
		$flowRun = new FlowRun();
		$this->macros->expects($this->never())->method('declaredFlowUuid');
		$this->flows->expects($this->once())->method('run')
			->with(self::FLOW_UUID, ['uuid' => 'obj-1', 'register' => 'zaken', 'schema' => 'zaak'], ['ctx' => 1], true)
			->willReturn(value: $flowRun);

		$start = $this->starter()->start(run: $this->bodyRun(declaration: ['flow' => self::FLOW_UUID]), context: ['ctx' => 1]);

		$this->assertSame(expected: $flowRun, actual: $start->run);
		$this->assertSame(expected: self::FLOW_UUID, actual: $start->flowUuid);
		$this->assertTrue(condition: $start->sync);
	}

	public function testAFlowNamedBySlugResolvesThroughTheSchemaDeclaration(): void {
		$this->macros->method('declaredFlowUuid')->willReturn(value: self::FLOW_UUID);
		$this->flows->expects($this->once())->method('run')
			->with(self::FLOW_UUID, $this->anything(), $this->anything(), false)
			->willReturn(value: new FlowRun());

		$start = $this->starter()->start(run: $this->bodyRun(declaration: ['flow' => 'close-and-notify', 'mode' => 'async']), context: []);

		$this->assertSame(expected: self::FLOW_UUID, actual: $start->flowUuid);
		$this->assertFalse(condition: $start->sync);
	}

	public function testAnUndeclaredSlugIsRunAsItIsNamed(): void {
		$this->macros->method('declaredFlowUuid')->willReturn(value: null);
		$this->flows->expects($this->once())->method('run')
			->with('close-and-notify')
			->willReturn(value: new FlowRun());

		$start = $this->starter()->start(run: $this->bodyRun(declaration: ['flow' => 'close-and-notify']), context: []);

		$this->assertSame(expected: 'close-and-notify', actual: $start->flowUuid);
	}

	public function testAStepsBodyRunsItsSystemFlowForTheAction(): void {
		$flowRun = new FlowRun();
		$this->steps->method('flowFor')->willReturn(value: 'steps-flow');
		$this->flows->expects($this->never())->method('run');
		$this->flows->expects($this->once())->method('runForAction')
			->with(
				'steps-flow',
				$this->callback(
					callback: static fn (FlowRunOptions $options): bool => $options->subject === ['uuid' => 'obj-1', 'register' => 'zaken', 'schema' => 'zaak']
						&& $options->context === ['ctx' => 2]
						&& $options->sync === true
						&& $options->trigger === Flow::TRIGGER_MANUAL
				)
			)
			->willReturn(value: $flowRun);

		$start = $this->starter()->start(run: $this->bodyRun(declaration: ['steps' => []]), context: ['ctx' => 2]);

		$this->assertSame(expected: $flowRun, actual: $start->run);
		$this->assertSame(expected: 'steps-flow', actual: $start->flowUuid);
	}
}//end class
