<?php

/**
 * A flow step whose node type no installed app contributes fails, naming the
 * type, rather than being skipped as a no-op.
 *
 * The real engine runs the flow, and the step is resolved through the real
 * node registry with no node registered, the same lookup the production
 * dispatcher makes before it runs a node.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#scenario-a-missing-contributor-degrades-honestly
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunStart;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;

require_once __DIR__ . '/FlowEngineTest.php';

/**
 * Tests that a node type with no contributor fails its step by name.
 */
class FlowMissingContributorTest extends TestCase {

	/**
	 * A run whose second step names an uncontributed type ends failed, with
	 * that step failed and its error naming the type; the first step ran and
	 * nothing after the missing one is recorded as completed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#scenario-a-missing-contributor-degrades-honestly
	 */
	public function testAStepWhoseContributorIsNotInstalledFailsNamingTheType(): void {
		$registry = new FlowNodeRegistry(
			dispatcher: $this->createMock(IEventDispatcher::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$dispatcher = new class($registry) implements FlowStepDispatcher {
			/**
			 * The step types this dispatcher ran.
			 *
			 * @var array<int, string>
			 */
			public array $ran = [];

			/**
			 * Constructor.
			 *
			 * @param FlowNodeRegistry $registry The registry steps resolve through.
			 */
			public function __construct(private readonly FlowNodeRegistry $registry) {
			}//end __construct()

			/**
			 * Resolve the step's node through the registry, then pass the items on.
			 *
			 * @param array $step    The step.
			 * @param array $items   The items.
			 * @param array $context The run context.
			 *
			 * @return array The items.
			 */
			public function dispatch(array $step, array $items, array $context): array {
				$type = (string)($step['type'] ?? '');
				if ($type !== 'test.local') {
					$this->registry->get(type: $type);
				}

				$this->ran[] = (string)($step['id'] ?? '');
				return $items;
			}//end dispatch()
		};

		$flow = [
			'id' => 'sync-then-write',
			'nodes' => [
				['id' => 'prepare', 'type' => 'test.local'],
				['id' => 'sync', 'type' => 'openconnector.synchronization'],
				['id' => 'after', 'type' => 'test.local'],
			],
			'edges' => [
				['id' => 'prepare-sync', 'from' => 'prepare', 'to' => 'sync'],
				['id' => 'sync-after', 'from' => 'sync', 'to' => 'after'],
			],
		];

		$engine = new FlowEngine(new FlowDefinitionBuilder(), $this->createMock(LoggerInterface::class));
		$result = $engine->run(
			start: new FlowRunStart(flow: $flow, store: new MethodMarkingStore(false, 'marking'), subject: new FlowSubject(), dispatcher: $dispatcher)
		);

		$this->assertSame(FlowEngine::STATUS_FAILED, $result['status']);
		$this->assertSame(['prepare'], $dispatcher->ran);

		$byStep = [];
		foreach ($result['log'] as $entry) {
			$byStep[(string)$entry['transition']] = $entry;
		}

		$this->assertSame('completed', $byStep['prepare']['status'] ?? null);
		$this->assertSame('failed', $byStep['sync']['status'] ?? null);
		$this->assertStringContainsString('"openconnector.synchronization"', (string)$byStep['sync']['error']);
		$this->assertStringContainsString('No app provides the flow node type', (string)$result['error']);
		$this->assertArrayNotHasKey('after', $byStep);
	}//end testAStepWhoseContributorIsNotInstalledFailsNamingTheType()
}//end class
