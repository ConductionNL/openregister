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

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use OCA\OpenRegister\Service\Delegation\DelegationService;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWhileDisabledInterface;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use UnexpectedValueException;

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
		// A webhook that answers its caller needs the run to finish inside the call.
		FlowWebhookResponse::refuseOnAsync(flow: $flow);

		$run = $this->runFor(flow: $flow);
		if ($run !== null) {
			$this->stampNodes(flow: $flow, run: $run);
		}
	}//end validate()

	/**
	 * The validation run for this save, or null when no node registry is available.
	 *
	 * Resolved ONCE for the whole flow. The identity performing the save is a
	 * property of the request, not of a node, and reading it per node would
	 * invite the impression that different nodes could be saved by different
	 * people. A disabled flow never fires, so a schedule or webhook trigger on it
	 * may leave `runAs` empty until an administrator names the account; switching
	 * the flow on is a save like any other and validates in full.
	 *
	 * @param Flow $flow The flow being saved.
	 *
	 * @return FlowTriggerValidationRun|null The run, or null when there is nothing to validate against.
	 */
	private function runFor(Flow $flow): ?FlowTriggerValidationRun {
		$registry = $this->registry();
		if ($registry === null) {
			return null;
		}

		return new FlowTriggerValidationRun(
			registry: $registry,
			savedBy: $this->savingUid(),
			enabled: ($flow->getEnabled() === true)
		);
	}//end runFor()

	/**
	 * Validates every node and writes the nodes back when a trigger node was stamped.
	 *
	 * @param Flow                     $flow The flow being saved.
	 * @param FlowTriggerValidationRun $run  The validation run for this save.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a trigger node's configuration is refused.
	 */
	private function stampNodes(Flow $flow, FlowTriggerValidationRun $run): void {
		// `getNodes()` is declared `array|null`, so the null-coalesce already
		// guarantees an array: an is_array() guard here is dead by construction.
		$nodes   = ($flow->getNodes() ?? []);
		$stamped = false;
		foreach ($nodes as $index => $node) {
			$result = $this->validateNode(run: $run, node: $node);
			if ($result !== null) {
				$nodes[$index] = $result;
				$stamped       = true;
			}
		}

		if ($stamped === true) {
			$flow->setNodes($nodes);
		}
	}//end stampNodes()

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

		$resolved = $this->triggerNodeFor(registry: $run->registry, node: $node);
		if ($resolved === null) {
			return null;
		}

		$config = $this->checkedConfig(node: $node, resolved: $resolved, enabled: $run->enabled);

		return $this->stampedNode(node: $node, stamped: $this->validateDelegation(config: $config, savedBy: $run->savedBy));
	}//end validateNode()

	/**
	 * The trigger node a stored node's type resolves to, or null when it is not one.
	 *
	 * @param object               $registry The node registry.
	 * @param array<string, mixed> $node     The stored node.
	 *
	 * @return IFlowNode|null The trigger node.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function triggerNodeFor(object $registry, array $node): ?IFlowNode {
		$type = trim((string)($node['type'] ?? ''));
		if ($type === '') {
			return null;
		}

		try {
			$resolved = $registry->get($type);
		} catch (UnexpectedValueException $e) {
			// An unknown node type is not this class's verdict to give. It is a
			// leaf app's node that is not installed here, or a typo the preflight
			// already reports — either way refusing the save would make this
			// instance unable to store a flow authored against a fuller one.
			return null;
		}

		// BOTH interfaces, deliberately. `IFlowTriggerNode` is an empty MARKER —
		// it says "this node is an entry point" and declares no methods — so
		// narrowing on it alone leaves `validateConfig()` unproven, which is
		// exactly what PHPStan flagged. `IFlowNode` is what declares the method.
		return $this->asTriggerNode(resolved: $resolved);
	}//end triggerNodeFor()

	/**
	 * A resolved node, when it is BOTH an entry point and a validating node.
	 *
	 * @param mixed $resolved What the registry returned.
	 *
	 * @return IFlowNode|null The node, or null for anything else.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function asTriggerNode(mixed $resolved): ?IFlowNode {
		if ($resolved instanceof IFlowTriggerNode && $resolved instanceof IFlowNode) {
			return $resolved;
		}

		return null;
	}//end asTriggerNode()

	/**
	 * A stored node's config, as an array.
	 *
	 * @param array<string, mixed> $node The stored node.
	 *
	 * @return array<string, mixed> The config, empty when absent or not an array.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function configOf(array $node): array {
		$config = ($node['config'] ?? []);
		if (is_array($config) === false) {
			return [];
		}

		return $config;
	}//end configOf()

	/**
	 * Let the trigger refuse its config; the config when it passes.
	 *
	 * A schedule or webhook trigger on a DISABLED flow is asked through
	 * {@see TriggerWhileDisabledInterface::validateConfigWhileDisabled()}, which
	 * accepts an empty `runAs`. Every other trigger, and every enabled flow,
	 * is asked through validateConfig() as before.
	 *
	 * @param array<string, mixed> $node     The stored node.
	 * @param IFlowNode            $resolved The trigger node.
	 * @param boolean              $enabled  Whether the flow is saved switched on.
	 *
	 * @return array<string, mixed> The config the node accepted.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function checkedConfig(array $node, IFlowNode $resolved, bool $enabled): array {
		$config = $this->configOf(node: $node);

		// The node's own message goes through unchanged: it names the key and
		// says why, which is the point of asking the node rather than
		// re-implementing its rules out here.
		if ($enabled === false && $resolved instanceof TriggerWhileDisabledInterface) {
			$resolved->validateConfigWhileDisabled($config);

			return $config;
		}

		$resolved->validateConfig($config);

		return $config;
	}//end checkedConfig()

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
		if ($stamped === $this->configOf(node: $node)) {
			return null;
		}

		$node['config'] = $stamped;

		return $node;
	}//end stampedNode()

	/**
	 * Refuse a trigger that names someone the saver holds no grant for.
	 *
	 * Naming YOURSELF stays free — that is not delegation, and requiring a grant
	 * for it would make the ordinary case need a record nobody would ever answer.
	 *
	 * 🔴 A PASS HERE IS NOT STANDING AUTHORIZATION. It answers "may this be
	 * saved", judged against the grants that exist at save time. The grant can be
	 * revoked before the schedule ever fires, which is why the fire path resolves
	 * again rather than trusting that the definition was once valid. Save-time
	 * checking exists so an author is told at the keyboard instead of at 03:00 in
	 * a log nobody reads — not so the fire path can skip the question.
	 *
	 * THE STAMP
	 *
	 * When the delegation is permitted the config is returned carrying
	 * `runAsDeclaredBy: <saver>`. That field is what makes the fire-time re-check
	 * possible at all: a schedule fires unattended, so at 03:00 there is no
	 * principal in the room to check a grant against, and without a record of who
	 * asserted the delegation the only candidate left is `flow.owner` — which
	 * answers a different question and would quietly re-introduce the fallback
	 * ADR-099 removed.
	 *
	 * 🔴 The stamp is SERVER-WRITTEN on every save and never read from the
	 * request. A client can put any `runAsDeclaredBy` it likes in the POST body;
	 * overwriting it unconditionally — and STRIPPING it when the trigger names
	 * the saver — is what stops a forged value from standing in for a grant.
	 *
	 * @param array       $config  The trigger's config.
	 * @param string|null $savedBy The uid performing the save, or null when code-initiated.
	 *
	 * @return array The config, with the delegation stamp corrected.
	 *
	 * @throws \InvalidArgumentException When the saver may not delegate to the named user.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function validateDelegation(array $config, ?string $savedBy): array {
		$runAs = trim((string)($config['runAs'] ?? ''));
		if ($this->assertsDelegation(runAs: $runAs, savedBy: $savedBy) === false) {
			// No delegation is being asserted, so no stamp may survive. A value
			// left here from a previous save — or supplied by a client that
			// noticed the field — would be read at fire time as an assertion
			// nobody made.
			unset($config[self::CONFIG_DECLARED_BY]);

			return $config;
		}

		$request = new DelegationRequest(principal: $savedBy, actingAs: $runAs, scope: [], now: new DateTime());
		$verdict = $this->delegationVerdict(request: $request);
		if ($verdict->permitted === true) {
			$config[self::CONFIG_DECLARED_BY] = $savedBy;

			return $config;
		}

		throw $this->delegationRefusal(request: $request, verdict: $verdict);
	}//end validateDelegation()

	/**
	 * Whether the saver may act as the trigger's identity.
	 *
	 * @param DelegationRequest $request The saver acting as the trigger's identity, now.
	 *
	 * @return DelegationVerdict The verdict.
	 */
	private function delegationVerdict(DelegationRequest $request): DelegationVerdict {
		// Only NOW does the delegation service become load-bearing, and only now
		// does a resolution failure have to fail closed. Refusing every flow save
		// because a container could not build a service most saves never touch
		// would turn an infrastructure fault into an editing outage — the same
		// reasoning that makes registry() return null rather than throw.
		$delegation = $this->delegationService(savedBy: $request->principal, runAs: $request->actingAs);

		return $delegation->verdictFor(request: $request);
	}//end delegationVerdict()

	/**
	 * The refusal of a schedule trigger whose saver may not act as its identity.
	 *
	 * @param DelegationRequest $request The refused delegation.
	 * @param DelegationVerdict $verdict Why it was refused.
	 *
	 * @return InvalidArgumentException The refusal.
	 */
	private function delegationRefusal(DelegationRequest $request, DelegationVerdict $verdict): InvalidArgumentException {
		// The reason is in the message because the four refusals send the author
		// to four different places — ask, wait, give up, or find an
		// administrator. "Not allowed" sends them to all four.
		return new InvalidArgumentException(
			sprintf(
				'The schedule trigger names "%s", but "%s" may not act as them (%s). %s',
				$request->actingAs,
				$request->principal,
				$verdict->reason,
				$verdict->detail
			)
		);
	}//end delegationRefusal()

	/**
	 * Whether a trigger asserts a delegation: it names someone other than the saving user.
	 *
	 * @param string      $runAs   The trimmed `runAs`.
	 * @param string|null $savedBy The saving user, null for a code-initiated save.
	 *
	 * @return bool True when the delegation has to be checked.
	 *
	 * @phpstan-assert-if-true string $savedBy
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function assertsDelegation(string $runAs, ?string $savedBy): bool {
		return $runAs !== '' && $savedBy !== null && $runAs !== $savedBy;
	}//end assertsDelegation()

	/**
	 * The delegation service; failing to resolve it refuses the delegation (fail closed).
	 *
	 * @param string $savedBy The saving user.
	 * @param string $runAs   The identity the trigger names.
	 *
	 * @return DelegationService The service.
	 *
	 * @throws InvalidArgumentException When the service cannot be resolved.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function delegationService(string $savedBy, string $runAs): DelegationService {
		try {
			return $this->container->get(DelegationService::class);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[FlowTriggerValidator] Could not resolve the delegation service; refusing the delegation: '
					. $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'savedBy' => $savedBy, 'runAs' => $runAs]
			);

			throw new InvalidArgumentException(
				sprintf(
					'Cannot verify that "%s" may schedule runs as "%s": the delegation store is unavailable. '
					. 'The trigger has not been saved.',
					$savedBy,
					$runAs
				)
			);
		}//end try
	}//end delegationService()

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
