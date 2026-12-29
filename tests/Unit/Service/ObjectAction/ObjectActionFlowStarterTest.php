<?php

/**
 * Unit test for ObjectActionFlowStarter: secret holding, context and flow start.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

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

/**
 * Pins the starter's secret handling, context and flow lookup.
 */
class ObjectActionFlowStarterTest extends TestCase {

	private const UUID = '0b5f3c1e-1111-4222-8333-444455556666';

	private FlowService&MockObject $flows;

	private MacroActionResolver&MockObject $macros;

	private ObjectActionStepsFlow&MockObject $steps;

	protected function setUp(): void {
		parent::setUp();
		$this->flows  = $this->createMock(FlowService::class);
		$this->macros = $this->createMock(MacroActionResolver::class);
		$this->steps  = $this->createMock(ObjectActionStepsFlow::class);
	}//end setUp()

	private function starter(): ObjectActionFlowStarter {
		return new ObjectActionFlowStarter(new ObjectActionFlowEngines($this->steps, $this->flows, $this->macros));
	}//end starter()

	/**
	 * A run of a declared action on a target.
	 *
	 * @param array<string, mixed> $declaration The action declaration.
	 *
	 * @return FlowBodyRun
	 */
	private function bodyRun(array $declaration): FlowBodyRun {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		return new FlowBodyRun(
			new ObjectActionTarget($object, new Schema(), 'reg', 'sch'),
			ObjectActionDefinition::fromDeclaration('act', $declaration),
			['note' => 'hi']
		);
	}//end run()

	public function testNoWriteOnlyInputsHoldsNothing(): void {
		$this->assertNull($this->starter()->holdSecrets([]));
	}//end testNoWriteOnlyInputsHoldsNothing()

	public function testAHeldSecretIsReadableUntilReleased(): void {
		$ref = $this->starter()->holdSecrets(['pin' => '1234']);

		$this->assertIsString($ref);
		$this->assertSame(['pin' => '1234'], (new ObjectActionSecrets())->read($ref));

		$this->starter()->releaseSecrets($ref);
		$this->assertSame([], (new ObjectActionSecrets())->read($ref));
	}//end testAHeldSecretIsReadableUntilReleased()

	public function testReleasingNothingIsANoOp(): void {
		$this->starter()->releaseSecrets(null);
		$this->addToAssertionCount(1);
	}//end testReleasingNothingIsANoOp()

	public function testContextWithoutASecretCarriesNoRef(): void {
		$context = $this->starter()->context($this->bodyRun(['steps' => []]), null);

		$this->assertSame(['action' => 'act', 'inputs' => ['note' => 'hi']], $context);
		$this->assertArrayNotHasKey(ObjectActionSecrets::CONTEXT_KEY, $context);
	}//end testContextWithoutASecretCarriesNoRef()

	public function testContextWithASecretCarriesItsRef(): void {
		$context = $this->starter()->context($this->bodyRun(['steps' => []]), 'ref-1');

		$this->assertSame('ref-1', $context[ObjectActionSecrets::CONTEXT_KEY]);
	}//end testContextWithASecretCarriesItsRef()

	public function testAStepsActionStartsItsFlowManuallyWithTheModesSyncFlag(): void {
		$this->steps->method('flowFor')->willReturn('steps-flow');
		$flowRun = new FlowRun();
		$this->flows->expects($this->once())->method('runForAction')->willReturnCallback(
			function (string $uuid, FlowRunOptions $options) use ($flowRun): FlowRun {
				$this->assertSame('steps-flow', $uuid);
				$this->assertSame(Flow::TRIGGER_MANUAL, $options->trigger);
				$this->assertTrue($options->sync);
				$this->assertSame(['uuid' => 'obj-1', 'register' => 'reg', 'schema' => 'sch'], $options->subject);
				$this->assertSame(['k' => 'v'], $options->context);
				return $flowRun;
			}
		);

		$start = $this->starter()->start($this->bodyRun(['steps' => []]), ['k' => 'v']);

		$this->assertSame($flowRun, $start->run);
		$this->assertSame('steps-flow', $start->flowUuid);
		$this->assertTrue($start->sync);
	}//end testAStepsActionStartsItsFlowManuallyWithTheModesSyncFlag()

	public function testAnAsyncStepsActionIsNotRunSynchronously(): void {
		$this->steps->method('flowFor')->willReturn('steps-flow');
		$this->flows->method('runForAction')->willReturn(new FlowRun());

		$start = $this->starter()->start($this->bodyRun(['steps' => [], 'mode' => 'async']), []);

		$this->assertFalse($start->sync);
	}//end testAnAsyncStepsActionIsNotRunSynchronously()

	public function testAMacroNamedByUuidIsRunAsIs(): void {
		$this->macros->expects($this->never())->method('declaredFlowUuid');
		$this->flows->expects($this->once())->method('run')->with(self::UUID, $this->anything(), ['k' => 'v'], true)->willReturn(new FlowRun());

		$start = $this->starter()->start($this->bodyRun(['flow' => self::UUID]), ['k' => 'v']);

		$this->assertSame(self::UUID, $start->flowUuid);
	}//end testAMacroNamedByUuidIsRunAsIs()

	public function testAMacroNamedByNameResolvesThroughTheDeclaredFlow(): void {
		$this->macros->method('declaredFlowUuid')->willReturn(self::UUID);
		$this->flows->expects($this->once())->method('run')->with(self::UUID)->willReturn(new FlowRun());

		$start = $this->starter()->start($this->bodyRun(['flow' => 'send-letter']), []);

		$this->assertSame(self::UUID, $start->flowUuid);
	}//end testAMacroNamedByNameResolvesThroughTheDeclaredFlow()

	public function testAMacroWithNoDeclaredFlowFallsBackToItsName(): void {
		$this->macros->method('declaredFlowUuid')->willReturn(null);
		$this->flows->method('run')->willReturn(new FlowRun());

		$start = $this->starter()->start($this->bodyRun(['flow' => 'send-letter']), []);

		$this->assertSame('send-letter', $start->flowUuid);
	}//end testAMacroWithNoDeclaredFlowFallsBackToItsName()
}//end class
