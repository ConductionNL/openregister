<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- the stub node implements IFlowNode; its methods are self-describing.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowQuietRun;
use OCA\OpenRegister\Service\Flow\FlowToken;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowRun;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowTarget;
use OCA\OpenRegister\Service\Flow\RegistryStepDispatcher;
use OCA\OpenRegister\Service\Object\QuietWriteScope;
use PHPUnit\Framework\TestCase;

/**
 * A flow run's declaration that its writes suppress events: where it comes from and what the dispatcher does with it.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
 */
class FlowQuietRunTest extends TestCase {
	/**
	 * Spec scenario: a trigger step that declares suppressEvents makes the run quiet from then on.
	 *
	 * @return void
	 */
	public function testATriggerStepDeclarationMakesTheRunQuiet(): void {
		$token = new FlowToken();
		$quiet = new FlowQuietRun();

		$this->assertTrue($quiet->quiet(step: ['type' => 'openregister.trigger-manual', 'config' => ['suppressEvents' => true]], token: $token));
		$this->assertTrue($quiet->quiet(step: ['type' => 'openregister.object-write'], token: $token));
		$this->assertTrue($token->get(key: FlowQuietRun::KEY));
	}//end testATriggerStepDeclarationMakesTheRunQuiet()

	/**
	 * Spec scenario: a flow without the declaration is not quiet; a non-trigger step cannot declare it.
	 *
	 * @return void
	 */
	public function testWithoutATriggerDeclarationTheRunIsNotQuiet(): void {
		$token = new FlowToken();
		$quiet = new FlowQuietRun();

		$this->assertFalse($quiet->quiet(step: ['type' => 'openregister.trigger-manual', 'config' => []], token: $token));
		$this->assertFalse($quiet->quiet(step: ['type' => 'openregister.object-write', 'config' => ['suppressEvents' => true]], token: $token));
		$this->assertFalse($quiet->quiet(step: ['type' => 'openregister.trigger-manual', 'config' => ['suppressEvents' => 'yes']], token: $token));
		$this->assertFalse($quiet->quiet(step: ['type' => 'openregister.trigger-manual', 'config' => ['suppressEvents' => true]], token: null));
	}//end testWithoutATriggerDeclarationTheRunIsNotQuiet()

	/**
	 * Spec scenario: a run started with context.suppressEvents carries it on its token, which a sub-flow copies.
	 *
	 * @return void
	 */
	public function testARunContextDeclarationTravelsOnTheToken(): void {
		$token = new FlowToken();
		$quiet = new FlowQuietRun();
		$quiet->fromRunContext(context: ['suppressEvents' => true], token: $token);

		// A sub-flow run starts from a copy of its parent's token values.
		$child = FlowToken::fromArray($token->all());
		$this->assertTrue($quiet->quiet(step: ['type' => 'openregister.object-write'], token: $child));

		$loud = new FlowToken();
		$quiet->fromRunContext(context: [], token: $loud);
		$this->assertFalse($quiet->quiet(step: ['type' => 'openregister.object-write'], token: $loud));
	}//end testARunContextDeclarationTravelsOnTheToken()

	/**
	 * The dispatcher runs a quiet run's node inside a quiet write scope, and a loud run's outside it.
	 *
	 * @return void
	 */
	public function testTheDispatcherRunsAQuietRunsNodeInsideTheScope(): void {
		$node = new class implements IFlowNode {
			/**
			 * Whether a quiet write scope was open each time the node ran.
			 *
			 * @var list<bool>
			 */
			public array $seen = [];

			public function getId(): string {
				return 'openregister.object-write';
			}

			public function getDisplayName(): string {
				return 'Write';
			}

			public function getDescription(): string {
				return 'Records whether its work ran quiet.';
			}

			public function getIcon(): string {
				return 'icon-edit';
			}

			public function isAvailableForScope(int $scope): bool {
				return true;
			}

			public function validateConfig(array $config): void {
			}

			public function execute(FlowNodeCall $call): array {
				$this->seen[] = (new QuietWriteScope())->isActive();

				return $call->items;
			}
		};
		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturn($node);
		$dispatcher = new RegistryStepDispatcher(registry: $registry);

		$quietToken = new FlowToken(['suppressEvents' => true]);
		$out        = $dispatcher->dispatch(['id' => 'w', 'type' => 'openregister.object-write'], [['a' => 1]], [FlowToken::CONTEXT_KEY => $quietToken]);
		$dispatcher->dispatch(['id' => 'w', 'type' => 'openregister.object-write'], [['a' => 1]], [FlowToken::CONTEXT_KEY => new FlowToken()]);

		$this->assertSame([['a' => 1]], $out);
		$this->assertSame([true, false], $node->seen);
		$this->assertFalse((new QuietWriteScope())->isActive());
	}//end testTheDispatcherRunsAQuietRunsNodeInsideTheScope()

	/**
	 * Spec scenario: a quiet run's sub-flow is quiet too, through the sub-flow node's own token hand-off.
	 *
	 * @return void
	 */
	public function testASubFlowStartedByAQuietRunIsQuiet(): void {
		$parent = new FlowToken();
		(new FlowQuietRun())->fromRunContext(context: ['suppressEvents' => true], token: $parent);
		$subFlow = new SubFlowRun(
			target: new SubFlowTarget(flow: ['id' => 'child'], flowId: 'child', stack: ['child']),
			config: ['flow' => 'child'],
			context: [FlowToken::CONTEXT_KEY => $parent]
		);

		// The child run's stored context, rehydrated the way FlowRunService does it.
		$childContext = $subFlow->withChildToken(context: []);
		$childToken   = FlowToken::fromArray($childContext[FlowToken::CONTEXT_KEY]);

		$this->assertTrue((new FlowQuietRun())->quiet(step: ['type' => 'openregister.object-write'], token: $childToken));
	}//end testASubFlowStartedByAQuietRunIsQuiet()
}//end class
