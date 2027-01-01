<?php

/**
 * Golden pin: the built-in flow nodes reach the registry in exactly this order.
 *
 * The listener is assembled by walking its constructor the way the container
 * does, so the pin holds whatever shape the constructor takes.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\FlowNodeRegistrationListener;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

#[CoversClass(\OCA\OpenRegister\Listener\FlowNodeRegistrationListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\ActionFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\BoundaryFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\BranchFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\CaseFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\CoordinationFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\CoreFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\DataMappingFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\DataShapingFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\DestinationFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\EvaluationFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\FieldFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\HandOffFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\HumanTaskFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\ItemHandlingFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\ItemCombineFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\ItemListFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\JoinFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\ItemLoopFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\LockFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\MessagingFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\ObjectChangeFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\ObjectFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\ObjectLookupFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\OutputFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\ReshapingFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\RoutingFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\TriggerFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\OptionalFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\OutboundFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\WaitAndBranchFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Listener\FlowNodes\WaitFlowNodes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::class)]
class FlowNodeRegistrationOrderTest extends TestCase {

	/**
	 * The declared type of every node mock, keyed by object id.
	 *
	 * @var array<int, string>
	 */
	private array $typeOf = [];

	/**
	 * Build a class by autowiring its constructor; node types become mocks.
	 *
	 * @param string $class The class or interface to supply.
	 *
	 * @return object The instance.
	 */
	private function build(string $class): object {
		if (is_a($class, IFlowNode::class, true) === true) {
			$mock = $this->createMock($class);
			$this->typeOf[spl_object_id($mock)] = $class;
			return $mock;
		}

		$ctor = (new ReflectionClass($class))->getConstructor();
		$args = [];
		foreach ($ctor?->getParameters() ?? [] as $param) {
			$type = $param->getType();
			$this->assertInstanceOf(ReflectionNamedType::class, $type);
			$args[] = $this->build($type->getName());
		}

		return (new ReflectionClass($class))->newInstanceArgs($args);
	}//end build()

	/**
	 * The registration order, node type by node type.
	 *
	 * @return void
	 */
	public function testBuiltInsRegisterInThisExactOrder(): void {
		$listener = $this->build(FlowNodeRegistrationListener::class);

		$registered = [];
		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('register')->willReturnCallback(
			function (IFlowNode $node) use (&$registered): void {
				$registered[] = $this->typeOf[spl_object_id($node)];
			}
		);

		$listener->handle(new RegisterFlowNodesEvent(registry: $registry));

		$ns = 'OCA\\OpenRegister\\Service\\Flow\\Nodes\\';
		$this->assertSame(
			[
				$ns . 'SetFieldsNodeInterface',
				$ns . 'ActionInputsNodeInterface',
				$ns . 'ExplodeNodeInterface',
				$ns . 'FilterNodeInterface',
				$ns . 'AggregateNodeInterface',
				$ns . 'AntiJoinNodeInterface',
				$ns . 'JoinNodeInterface',
				$ns . 'CollectNodeInterface',
				$ns . 'WaitNodeInterface',
				$ns . 'AwaitSignalNodeInterface',
				$ns . 'SwitchNodeInterface',
				$ns . 'EndNodeInterface',
				$ns . 'MergeNodeInterface',
				$ns . 'LoopNodeInterface',
				$ns . 'SubFlowNodeInterface',
				$ns . 'RouterNodeInterface',
				$ns . 'ObjectWriteNodeInterface',
				$ns . 'TransitionNodeInterface',
				$ns . 'TagObjectNodeInterface',
				$ns . 'ObjectNoteNodeInterface',
				$ns . 'ObjectFollowNodeInterface',
				$ns . 'LinkObjectNodeInterface',
				$ns . 'ObjectReadNodeInterface',
				$ns . 'AuditTrailNodeInterface',
				$ns . 'ExtendInputNodeInterface',
				$ns . 'EntityReadNodeInterface',
				$ns . 'FlowStateNodeInterface',
				$ns . 'MapNodeInterface',
				$ns . 'IterateNodeInterface',
				$ns . 'DecisionTableNodeInterface',
				$ns . 'SendNotificationNodeInterface',
				$ns . 'SendEmailNodeInterface',
				$ns . 'SendTalkMessageNodeInterface',
				$ns . 'SurveyInviteNodeInterface',
				$ns . 'UserTaskNodeInterface',
				$ns . 'PortalTaskNodeInterface',
				$ns . 'LockObjectNodeInterface',
				$ns . 'UnlockObjectNodeInterface',
				'OCA\\OpenRegister\\Service\\Case\\Nodes\\CaseOpenNodeInterface',
				'OCA\\OpenRegister\\Service\\Case\\Nodes\\CaseAdvanceNodeInterface',
				$ns . 'TriggerObjectNodeInterface',
				$ns . 'TriggerScheduleNodeInterface',
				$ns . 'TriggerManualNodeInterface',
				$ns . 'TriggerCalendarNodeInterface',
				$ns . 'TriggerWebhookNodeInterface',
				$ns . 'HarvestSourceNodeInterface',
				// The code step hides itself while its runner is absent; the write-file step follows it.
				$ns . 'CodeNodeInterface',
				$ns . 'WriteFileNodeInterface',
				$ns . 'McpClientNodeInterface',
			],
			$registered
		);
	}//end testBuiltInsRegisterInThisExactOrder()
}//end class
