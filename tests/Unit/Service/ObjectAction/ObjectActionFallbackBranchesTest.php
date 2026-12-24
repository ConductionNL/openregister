<?php

/**
 * Unit tests for the fallback branches of the object-action services that no other test runs.
 *
 * A self-assign with nobody signed in, a redaction of no text, a step with no
 * type at save time, and a flow action bound by name rather than by uuid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCA\OpenRegister\Service\Flow\MacroActionResolver;
use OCA\OpenRegister\Service\Oas\OasRequestValidator;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionFlowEngines;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionFlowRun;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionInputs;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionInvocation;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRunRecorder;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSelfAssign;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionStepsFlow;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionTarget;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectWriterInterface;
use OCA\OpenRegister\Service\Merge\MasterRecomputeInterface;
use OCA\OpenRegister\Service\Object\ObjectWrites;
use OCA\OpenRegister\Service\Object\ObjectWriteRunState;
use OCA\OpenRegister\Service\Object\ObjectWriteChecks;
use OCA\OpenRegister\Service\Object\SaveObjectWriterInterface;
use OCA\OpenRegister\Service\Object\RunLockReleaseInterface;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class ObjectActionFallbackBranchesTest extends TestCase {

	private const FLOW_UUID = '0f6a1b2c-0000-4000-8000-000000000009';

	/**
	 * A self-assign action on `handler`.
	 *
	 * @return ObjectActionDefinition The action.
	 */
	private function takeCase(): ObjectActionDefinition {
		return ObjectActionDefinition::fromDeclaration('take', ['name' => 'Take', 'selfAssign' => ['field' => 'handler']]);
	}//end takeCase()

	/**
	 * The self-assign writer for a session.
	 *
	 * @param IUser|null $user The signed-in caller, or null for nobody.
	 *
	 * @return array{0: ObjectActionSelfAssign, 1: ObjectOperationsInterface} The writer and its object store.
	 */
	private function selfAssign(?IUser $user): array {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$objects = $this->createMock(ObjectOperationsInterface::class);

		return [new ObjectActionSelfAssign($objects, $session, $this->writes()), $objects];
	}//end selfAssign()

	public function testASelfAssignWithNobodySignedInWritesNothing(): void {
		[$writer, $objects] = $this->selfAssign(null);
		$objects->expects($this->never())->method('patchObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('A self-assign action needs a signed-in caller.');

		$writer->assign(new ObjectEntity(), $this->takeCase());
	}//end testASelfAssignWithNobodySignedInWritesNothing()

	public function testAnActionThatIsNoSelfAssignWritesNothingEvenForACaller(): void {
		[$writer, $objects] = $this->selfAssign($this->createMock(IUser::class));
		$objects->expects($this->never())->method('patchObject');

		$this->expectException(RuntimeException::class);

		$writer->assign(new ObjectEntity(), ObjectActionDefinition::fromDeclaration('finish', ['transition' => 'finish']));
	}//end testAnActionThatIsNoSelfAssignWritesNothingEvenForACaller()

	public function testRedactingNoTextIsNoText(): void {
		$ref = (new ObjectActionSecrets())->hold(['pin' => '1234']);
		try {
			$this->assertNull((new ObjectActionSecrets())->redactText(text: null, ref: $ref));
		} finally {
			(new ObjectActionSecrets())->release($ref);
		}
	}//end testRedactingNoTextIsNoText()

	public function testAStepWithoutATypeIsLeftToTheShapeCheckAndAsksNoNode(): void {
		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->expects($this->never())->method('get');
		$registry->expects($this->never())->method('isTrigger');
		$registry->expects($this->never())->method('isEnd');
		$steps = new ObjectActionStepsFlow($registry, new FlowDefinitionBuilder(), $this->createMock(FlowMapper::class), $this->createMock(FlowVersionService::class));

		$refusals = $steps->refusals(['x-openregister-action' => ['publish' => ['name' => 'Publish', 'steps' => [['config' => []], ['type' => '  ']]]]]);

		$this->assertSame([], $refusals);
		$this->assertNotSame([], ObjectActionDefinition::refusals(['x-openregister-action' => ['publish' => ['name' => 'Publish', 'steps' => [['config' => []]]]]]));
	}//end testAStepWithoutATypeIsLeftToTheShapeCheckAndAsksNoNode()

	/**
	 * Run a flow action whose body names its flow, and report the uuid the run started.
	 *
	 * @param string|null $declared The uuid the schema declares for that name, or null for none.
	 *
	 * @return string The uuid handed to the flow engine.
	 */
	private function startedFlowFor(?string $declared): string {
		$schema = new Schema();
		$schema->setSlug('besluit');
		$macros = $this->createMock(MacroActionResolver::class);
		$macros->expects($this->once())->method('declaredFlowUuid')->with($schema, 'close-and-notify')->willReturn($declared);
		$flows   = $this->createMock(FlowService::class);
		$started = null;
		$flows->expects($this->never())->method('runForAction');
		$flows->method('run')->willReturnCallback(
			function (string $uuid) use (&$started): FlowRun {
				$started = $uuid;
				$run     = new FlowRun();
				$run->setUuid('run-1');
				$run->setStatus(FlowRun::STATUS_COMPLETED);
				return $run;
			}
		);
		$body = new ObjectActionFlowRun(
			new ObjectActionFlowEngines($this->createMock(ObjectActionStepsFlow::class), $flows, $macros),
			new ObjectActionInputs(new OasRequestValidator()),
			$this->createMock(ObjectActionRunRecorder::class),
			new NullLogger()
		);
		$definition = ObjectActionDefinition::fromDeclaration('close', ['name' => 'Close', 'flow' => 'close-and-notify']);

		$answer = $body->run(new ObjectActionTarget(new ObjectEntity(), $schema, '', ''), new ObjectActionInvocation($definition, []));

		$this->assertSame(200, $answer['status']);
		return (string)$started;
	}//end startedFlowFor()

	public function testAFlowNamedByTheSchemaRunsTheFlowItDeclares(): void {
		$this->assertSame(self::FLOW_UUID, $this->startedFlowFor(self::FLOW_UUID));
	}//end testAFlowNamedByTheSchemaRunsTheFlowItDeclares()

	public function testAFlowNameTheSchemaDoesNotDeclareIsHandedOnAsNamed(): void {
		$this->assertSame('close-and-notify', $this->startedFlowFor(null));
	}//end testAFlowNameTheSchemaDoesNotDeclareIsHandedOnAsNamed()

	/**
	 * The Core writer port as Core builds it, so the empty-property claim is the real one.
	 *
	 * @return ObjectWrites
	 */
	private function writes(): ObjectWrites {
		return new ObjectWrites(
$this->createMock(MagicObjectWriterInterface::class),
$this->createMock(SaveObjectWriterInterface::class),
new ObjectWriteChecks($this->createMock(ObjectValidatorInterface::class)),
new ObjectWriteRunState($this->createMock(RunLockReleaseInterface::class), $this->createMock(MasterRecomputeInterface::class))
);
	}//end writes()
}//end class
