<?php

/**
 * A dry-run walks a flow through the real engine against an object: the
 * branch is decided as in a run, a step with side effects is described and
 * not performed, and the object is read without an audit entry.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowDryRunLookups;
use OCA\OpenRegister\Service\Flow\FlowDryRunService;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Support\FindCallShape;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/PreviewStepDispatcherTest.php';

/**
 * Tests for FlowDryRunService.
 */
class FlowDryRunServiceTest extends TestCase {
	private DryRunCountingNode $mail;
	private DryRunPureNode $switch;
	private ObjectService $objects;
	private FlowDryRunService $service;
	private FlowNodeRegistry $registry;
	private FlowService $flows;
	private Flow $flowRow;

	protected function setUp(): void {
		$this->mail = new DryRunCountingNode('mail');
		$this->switch = new DryRunPureNode('switch');
		$set = new DryRunPureNode('set');
		$nodes = ['mail' => $this->mail, 'switch' => $this->switch, 'set' => $set, 'strict' => new DryRunRefusingNode('strict')];

		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturnCallback(static fn (string $type): IFlowNode => $nodes[$type]);

		$this->flowRow = new Flow();
		$flows = $this->createMock(FlowService::class);
		$flows->method('find')->willReturnCallback(function (string $uuid): Flow {
			if ($uuid !== 'f1') {
				throw new DoesNotExistException('No such flow');
			}

			return $this->flowRow;
		});

		$this->registry = $registry;
		$this->flows = $flows;
		$this->service = $this->serviceWalking(document: [
			'id' => 'f1',
			'nodes' => [
				[
					'id' => 'check',
					'type' => 'switch',
					'label' => 'Large amount?',
					'exits' => [
						['id' => 'large', 'condition' => ['>' => [['var' => 'json.amount'], 1000]]],
						['id' => 'small'],
					],
				],
				['id' => 'tell', 'type' => 'mail', 'label' => 'Tell the controller'],
				['id' => 'mark', 'type' => 'set', 'label' => 'Mark as small'],
			],
			'edges' => [
				['id' => 'e1', 'from' => 'check', 'fromExit' => 'large', 'to' => 'tell'],
				['id' => 'e2', 'from' => 'check', 'fromExit' => 'small', 'to' => 'mark'],
			],
		]);
	}

	/**
	 * A service whose flow is the given document.
	 *
	 * @param array $document The flow document.
	 *
	 * @return FlowDryRunService
	 */
	private function serviceWalking(array $document): FlowDryRunService {
		$locator = $this->createMock(FlowLocator::class);
		$locator->method('resolveFlow')->willReturn($document);

		$this->objects = $this->createMock(ObjectService::class);

		return new FlowDryRunService(
			lookups: new FlowDryRunLookups(flows: $this->flows, locator: $locator, objects: $this->objects),
			walk: new FlowRunWalkServices(
				engine: new FlowEngine(new FlowDefinitionBuilder(), $this->createMock(LoggerInterface::class)),
				registry: $this->registry
			)
		);
	}

	/**
	 * An object found as the caller may read it, without an audit entry.
	 *
	 * @param array $data The object data.
	 *
	 * @return void
	 */
	private function objectIs(array $data): void {
		$object = new ObjectEntity();
		$object->setUuid('o1');
		$object->setObject($data);
		$this->objects->expects($this->once())->method('find')
			->with(...FindCallShape::findArgs('o1', [], false, 'dossiq', 'case', true, true, true, false))
			->willReturn($object);
	}

	/**
	 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
	 */
	public function testAStepPinnedOnTheDraftIsNotWalkedAndReportsAsPinned(): void {
		$this->flowRow->setPins(['tell' => [['json' => ['sent' => true]]]]);

		$result = $this->service->dryRunPayload(flowId: 'f1', payload: ['amount' => 5000]);

		self::assertSame(['check', 'tell'], array_column($result['steps'], 'nodeId'));
		self::assertSame('pinned', $result['steps'][1]['status']);
		self::assertNull($result['steps'][1]['preview']);
		self::assertSame(1, $result['steps'][1]['itemsOut']);
		self::assertSame('completed', $result['status']);
	}

	/**
	 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
	 */
	public function testAFlowWithoutPinsWalksEveryStep(): void {
		$result = $this->service->dryRunPayload(flowId: 'f1', payload: ['amount' => 5000]);

		self::assertNotSame('pinned', $result['steps'][1]['status']);
		self::assertSame(['performed' => false, 'summary' => 'Counting mail would run'], $result['steps'][1]['preview']);
	}

	public function testTakesTheBranchTheObjectLeadsToAndPerformsNoSideEffect(): void {
		$this->objectIs(['amount' => 5000]);

		$result = $this->service->dryRunObject(flowId: 'f1', ref: new ObjectRef(register: 'dossiq', schema: 'case', id: 'o1'));

		self::assertSame(['check', 'tell'], array_column($result['steps'], 'nodeId'));
		self::assertSame(['Large amount?', 'Tell the controller'], array_column($result['steps'], 'label'));
		self::assertSame(['performed' => false, 'summary' => 'Counting mail would run'], $result['steps'][1]['preview']);
		self::assertSame(0, $this->mail->runs);
		self::assertSame('completed', $result['status']);
	}

	public function testTakesTheOtherBranchForAnotherObject(): void {
		$this->objectIs(['amount' => 20]);

		$result = $this->service->dryRunObject(flowId: 'f1', ref: new ObjectRef(register: 'dossiq', schema: 'case', id: 'o1'));

		self::assertSame(['check', 'mark'], array_column($result['steps'], 'nodeId'));
		self::assertTrue($result['steps'][1]['preview']['performed']);
	}

	public function testWalksTheReferencedObjectAsTheIdentifierFormDoes(): void {
		$this->objectIs(['amount' => 5000]);

		$result = $this->service->dryRunObject(flowId: 'f1', ref: new ObjectRef(register: 'dossiq', schema: 'case', id: 'o1'));

		self::assertSame(['check', 'tell'], array_column($result['steps'], 'nodeId'));
		self::assertSame('completed', $result['status']);
		self::assertSame(0, $this->mail->runs);
	}

	public function testReportsAStepThatRefusesItsConfigurationAsTheRealRunWould(): void {
		$service = $this->serviceWalking(document: [
			'id' => 'f1',
			'nodes' => [['id' => 'write', 'type' => 'strict', 'label' => 'Write the work order']],
			'edges' => [],
		]);

		$result = $service->dryRunPayload(flowId: 'f1', payload: ['amount' => 5000]);

		self::assertSame('failed', $result['status']);
		self::assertSame('An object-write step needs an operation.', $result['error']);
		self::assertSame('failed', $result['steps'][0]['status']);
		self::assertSame('An object-write step needs an operation.', $result['steps'][0]['error']);
	}

	public function testRefusesAFlowTheCallerCannotSee(): void {
		$this->expectException(DoesNotExistException::class);
		$this->service->dryRunObject(flowId: 'other', ref: new ObjectRef(register: 'dossiq', schema: 'case', id: 'o1'));
	}

	public function testRefusesAnObjectTheCallerCannotRead(): void {
		$this->objects->method('find')->willReturn(null);

		$this->expectException(DoesNotExistException::class);
		$this->service->dryRunObject(flowId: 'f1', ref: new ObjectRef(register: 'dossiq', schema: 'case', id: 'o1'));
	}

	public function testWalksAnExamplePayloadAsItWouldAnObject(): void {
		$this->objects->expects($this->never())->method('find');

		$result = $this->service->dryRunPayload(flowId: 'f1', payload: ['amount' => 5000]);

		self::assertSame(['check', 'tell'], array_column($result['steps'], 'nodeId'));
		self::assertSame(0, $this->mail->runs);
		self::assertSame('completed', $result['status']);
	}

	public function testTakesTheOtherBranchForAnotherPayload(): void {
		$result = $this->service->dryRunPayload(flowId: 'f1', payload: ['amount' => 20]);

		self::assertSame(['check', 'mark'], array_column($result['steps'], 'nodeId'));
	}

	public function testRefusesAPayloadOnAFlowTheCallerCannotSee(): void {
		$this->expectException(DoesNotExistException::class);
		$this->service->dryRunPayload(flowId: 'other', payload: ['amount' => 5000]);
	}

	public function testRefusesAFlowWhoseDocumentDoesNotResolve(): void {
		// The flow row is in reach, but no definition resolves for it: refused as
		// absent, before the object is read.
		$locator = $this->createMock(FlowLocator::class);
		$locator->expects($this->once())->method('resolveFlow')->with('f1')->willReturn(null);
		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->expects($this->never())->method('find');
		$service = new FlowDryRunService(
			lookups: new FlowDryRunLookups(flows: $this->flows, locator: $locator, objects: $this->objects),
			walk: new FlowRunWalkServices(
				engine: new FlowEngine(new FlowDefinitionBuilder(), $this->createMock(LoggerInterface::class)),
				registry: $this->registry
			)
		);

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('No such flow');
		$service->dryRunObject(flowId: 'f1', ref: new ObjectRef(register: 'dossiq', schema: 'case', id: 'o1'));
	}
}
