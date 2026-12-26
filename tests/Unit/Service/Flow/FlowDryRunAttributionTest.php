<?php

/**
 * A dry run acts as the user who started it: its steps see that user as
 * `triggeredBy`, as they would in a live run, so a step that refuses an
 * unattributed run is previewed instead of refused.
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
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A side-effect-free step that keeps the `triggeredBy` its call carried.
 */
class DryRunAttributionNode implements IFlowNode, IFlowSideEffectFree {
	public ?string $triggeredBy = null;

	public function getId(): string {
		return 'who';
	}

	public function getDisplayName(): string {
		return 'Who runs this';
	}

	public function getDescription(): string {
		return 'Keeps the run\'s triggeredBy.';
	}

	public function getIcon(): string {
		return '';
	}

	public function isAvailableForScope(int $scope): bool {
		return true;
	}

	public function validateConfig(array $config): void {
	}

	public function execute(FlowNodeCall $call): array {
		$this->triggeredBy = isset($call->context['triggeredBy']) === true ? (string)$call->context['triggeredBy'] : null;
		return $call->items;
	}
}

/**
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 */
class FlowDryRunAttributionTest extends TestCase {
	private DryRunAttributionNode $node;
	private ObjectService $objects;

	protected function setUp(): void {
		$this->node = new DryRunAttributionNode();
	}

	/**
	 * The service walking a one-step flow, with the given signed-in user.
	 *
	 * @param string|null $uid The caller's uid, or null for nobody signed in.
	 *
	 * @return FlowDryRunService
	 */
	private function serviceAs(?string $uid): FlowDryRunService {
		$node = $this->node;
		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturn($node);

		$flows = $this->createMock(FlowService::class);
		$flows->method('find')->willReturn(new Flow());

		$locator = $this->createMock(FlowLocator::class);
		$locator->method('resolveFlow')->willReturn([
			'id' => 'f1',
			'nodes' => [['id' => 'who', 'type' => 'who', 'label' => 'Who runs this?']],
			'edges' => [],
		]);

		$this->objects = $this->createMock(ObjectService::class);

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new FlowDryRunService(
			lookups: new FlowDryRunLookups(flows: $flows, locator: $locator, objects: $this->objects),
			walk: new FlowRunWalkServices(
				engine: new FlowEngine(new FlowDefinitionBuilder(), $this->createMock(LoggerInterface::class)),
				registry: $registry
			),
			session: $session
		);
	}

	public function testADryRunWithAPayloadActsAsItsCaller(): void {
		$result = $this->serviceAs(uid: 'pieter')->dryRunPayload(flowId: 'f1', payload: []);

		self::assertSame('completed', $result['status']);
		self::assertSame('pieter', $this->node->triggeredBy);
	}

	public function testADryRunAgainstAnObjectActsAsItsCaller(): void {
		$service = $this->serviceAs(uid: 'marieke');
		$object = new ObjectEntity();
		$object->setUuid('o1');
		$object->setObject(['amount' => 1]);
		$this->objects->method('find')->willReturn($object);

		$result = $service->dryRunObject(flowId: 'f1', ref: new ObjectRef(register: 'dossiq', schema: 'case', id: 'o1'));

		self::assertSame('completed', $result['status']);
		self::assertSame('marieke', $this->node->triggeredBy);
	}

	public function testADryRunWithNobodySignedInStaysUnattributed(): void {
		$this->serviceAs(uid: null)->dryRunPayload(flowId: 'f1', payload: []);

		self::assertNull($this->node->triggeredBy);
	}
}
