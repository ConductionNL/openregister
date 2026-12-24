<?php

/**
 * Validates a flow's TRIGGER nodes before the flow is written.
 *
 * 🔴 THIS CLOSES AN ORPHANED CAPABILITY, NOT A NEW RULE.
 *
 * Every trigger node has implemented `validateConfig()` since it was written.
 * `TriggerScheduleNode` refuses a missing or malformed cron expression;
 * `TriggerObjectNode` refuses a trigger with no subject. Nothing ever called
 * either on the save path: {@see FlowNodePreflight} invokes `validateConfig()`
 * only for STEPS, reading `$edge['config']`, and a trigger is not a step.
 *
 * Measured on the dev instance 2026-08-24: a schedule trigger posted with
 * `config: {}` — no cron, no identity — was stored with HTTP 201, and all three
 * live schedule-triggered flows carry exactly that shape. The validator was
 * written, unit-tested and unreachable, so the defect it existed to prevent
 * happened anyway. A test that calls `validateConfig()` directly passes while
 * the behaviour is absent from every real request.
 *
 * WHY TRIGGERS AND NOT EVERY NODE
 *
 * `flow-engine` requires that saving a half-wired flow SUCCEEDS and warns: an
 * editor cannot demand authors build a graph in an order that is never
 * disconnected. That rule is about WIRING, and an unconnected node mid-authoring
 * is normal.
 *
 * A trigger's own required fields are a different thing. A schedule with no cron
 * never fires; a schedule with no `runAs` has no identity to fire as. Neither is
 * a stage of authoring — both are a flow that is finished and broken, and both
 * fail silently at a time and place far from the author. So connectivity keeps
 * warning, and a trigger's own vocabulary is enforced here, before the write.
 *
 * Split out of {@see FlowService} because that class was already at its
 * complexity ceiling — the same reason the other `Flow*` collaborators in this
 * directory exist.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks every trigger node in a flow whether it accepts its own config.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowTriggerValidator implements FlowTriggerValidatorInterface {

	/**
	 * The trigger-config key recording WHO asserted the delegation.
	 *
	 * Server-written on every save, never trusted from a request body. Read at
	 * fire time as the principal whose grant must still be live.
	 *
	 * @var string
	 */
	public const CONFIG_DECLARED_BY = 'runAsDeclaredBy';

	/**
	 * Refuses or stamps each trigger's delegation.
	 *
	 * @var FlowTriggerDelegationCheck
	 */
	private readonly FlowTriggerDelegationCheck $delegation;

	/**
	 * Resolves a node as a trigger and lets it check its config.
	 *
	 * @var FlowTriggerNodeCheck
	 */
	private readonly FlowTriggerNodeCheck $nodes;

	/**
	 * Constructor.
	 *
	 * The registry is resolved lazily through the container rather than injected,
	 * matching the other collaborators here: this runs on a request path that
	 * already holds the container, and several tests build the surrounding
	 * service by hand.
	 *
	 * @param ContainerInterface $container Resolves the node registry.
	 * @param LoggerInterface    $logger    Records a registry that would not build.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
		$this->delegation = new FlowTriggerDelegationCheck(container: $container, logger: $logger);
		$this->nodes      = new FlowTriggerNodeCheck();
	}//end __construct()

	/**
	 * Let every resolvable trigger node reject its own config.
	 *
	 * Node types this instance cannot resolve are SKIPPED, not refused: a leaf
	 * app's trigger is not OpenRegister's to validate, and guessing would reject
	 * correct flows authored against a fuller instance.
	 *
	 * @param Flow $flow The flow about to be written.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When a trigger node rejects its config.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function validate(Flow $flow): void {
		// `getNodes()` is declared `array|null`, so the null-coalesce already
		// guarantees an array — an is_array() guard here is dead by construction
		// and PHPStan says so.
		$nodes = ($flow->getNodes() ?? []);

		// A webhook that answers its caller needs the run to finish inside the call.
		FlowWebhookResponse::refuseOnAsync(flow: $flow);

		$registry = $this->registry();
		if ($registry === null) {
			return;
		}

		// Resolved ONCE for the whole flow. The identity performing the save is a
		// property of the request, not of a node, and reading it per node would
		// invite the impression that different nodes could be saved by different
		// people.
		// A disabled flow never fires, so a schedule or webhook trigger on it may leave
		// `runAs` empty until an administrator names the account; switching
		// the flow on is a save like any other and validates in full.
		$run = new FlowTriggerValidationRun(
			registry: $registry,
			savedBy: $this->savingUid(),
			enabled: ($flow->getEnabled() === true)
		);

		$stamped = false;
		foreach ($nodes as $index => $node) {
			$result = $this->validateNode(run: $run, node: $node);
			if ($result !== null) {
				$nodes[$index] = $result;
				$stamped = true;
			}
		}

		if ($stamped === true) {
			$flow->setNodes($nodes);
		}

	}//end validate()

	/**
	 * The uid performing this save, or null when nothing is.
	 *
	 * Null means CODE-INITIATED — a migration, a repair step, an installation
	 * seed. Those run with no session at all, and there is no principal for a
	 * grant to be checked against, so the delegation check does not apply to
	 * them. That is not a hole to be closed by falling back to the flow's owner:
	 * `flow.owner` says who may edit the definition, and treating it as the
	 * saver would let a code path assert a grant on behalf of a person who is
	 * not present and did not ask.
	 *
	 * @return string|null The saving uid, or null when code-initiated.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function savingUid(): ?string {
		try {
			$session = $this->container->get(IUserSession::class);
		} catch (Throwable $e) {
			return null;
		}

		if (($session instanceof IUserSession) === false) {
			return null;
		}

		$user = $session->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end savingUid()

	/**
	 * Ask one node to reject its config, when it is a trigger this instance knows.
	 *
	 * Returns the node REWRITTEN when the delegation stamp changed, and null when
	 * it did not. Returning the node rather than mutating in place keeps the
	 * caller in charge of whether the flow gets written back at all.
	 *
	 * @param FlowTriggerValidationRun $run  The registry and the saving uid.
	 * @param mixed                    $node One entry from the flow's node list.
	 *
	 * @return array|null The rewritten node, or null when unchanged.
	 *
	 * @throws \InvalidArgumentException When the node rejects its config.
	 */
	private function validateNode(FlowTriggerValidationRun $run, mixed $node): ?array {
		if (is_array($node) === false) {
			return null;
		}

		$config = $this->nodes->checkedConfigFor(registry: $run->registry, node: $node, enabled: $run->enabled);
		if ($config === null) {
			return null;
		}

		return $this->stampedNode(node: $node, stamped: $this->delegation->validateDelegation(config: $config, savedBy: $run->savedBy));
	}//end validateNode()





	/**
	 * The node carrying its delegation-stamped config, or null when the stamp changed nothing.
	 *
	 * @param array<string, mixed> $node    The stored node.
	 * @param array<string, mixed> $stamped The config after the delegation check.
	 *
	 * @return array<string, mixed>|null The node with its stamped config, or null when unchanged.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function stampedNode(array $node, array $stamped): ?array {
		if ($stamped === $this->nodes->configOf(node: $node)) {
			return null;
		}

		$node['config'] = $stamped;

		return $node;
	}//end stampedNode()






	/**
	 * The node registry, or null when it cannot be built.
	 *
	 * A resolution failure is not a validation verdict. Refusing every save
	 * because the registry would not build turns an infrastructure fault into
	 * data loss for whoever was editing.
	 *
	 * @return object|null The registry, or null.
	 */
	private function registry(): ?object {
		try {
			return $this->container->get('OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface');
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowTriggerValidator] Could not resolve the node registry: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);

			return null;
		}
	}//end registry()
}//end class
