<?php

/**
 * Asks a resolved flow node about a step: whether its runtime answers, whether
 * `validateConfig()` accepts the step's config, and which keys of that config the
 * node would silently ignore (its declared {@see IFlowNodeConfigKeys} vocabulary).
 * The reasons these questions are asked are set out on {@see FlowNodePreflight}.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-preflight/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Throwable;
use UnexpectedValueException;

/**
 * The resolved-node half of {@see FlowNodePreflight}: runtime, config and vocabulary findings.
 *
 * A node that throws for its own reasons never blocks a save: the failure is logged
 * at WARNING and the check carries on.
 *
 * @spec openspec/specs/flow-preflight/spec.md
 */
class FlowNodeConfigCheck {

	/**
	 * A report with no findings.
	 *
	 * @var array{blocking: array, warnings: array}
	 */
	private const NO_FINDINGS = [
		'blocking' => [],
		'warnings' => [],
	];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The findings about a step whose type resolves.
	 *
	 * The type resolving is only half the question. A node reads the config
	 * keys IT implements, and silently ignores the rest — so a step written in
	 * another node's dialect resolves fine, runs, and returns its input
	 * untouched while reporting COMPLETED.
	 *
	 * Measured across the ten hydra flows: four are inert this way.
	 * `hydra-analyze-verdicts` declares `routes.*.when`/`routes.*.to` where
	 * RouterNode reads `rules.*.output`, and `config.fields` where SetFieldsNode
	 * reads `set`/`compute`. The flow cannot run at all, and
	 * `scripts/test-flow-definitions.sh` passes on it — that script checks graph
	 * STRUCTURE and is blind to dialect.
	 *
	 * Every node already implements `validateConfig()`; the contract is on
	 * IFlowNode. It was simply never called at save time. SetFieldsNode's own
	 * docblock says the check exists so a malformed expression is "caught
	 * HERE, when the flow is saved, rather than evaluating to null on every
	 * item at 03:00" — which is exactly what it did NOT do, because nothing
	 * called it.
	 *
	 * ...and the half a required-key check cannot reach. A node only sees the
	 * keys it looks for; the ones it does not look for are invisible to it BY
	 * CONSTRUCTION, however careful its validateConfig() is. Only the node's
	 * declared vocabulary ({@see IFlowNodeConfigKeys}) can expose those.
	 *
	 * @param IFlowNode         $node The resolved node.
	 * @param FlowPreflightStep $step The step.
	 *
	 * @return array{blocking: array<int, array<string, string>>, warnings: array<int, array<string, string>>}
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-without-the-runner-the-code-step-is-hidden-and-refused
	 */
	public function findings(IFlowNode $node, FlowPreflightStep $step): array {
		$report = self::NO_FINDINGS;
		$unavailable = $this->runtimeUnavailable(node: $node);
		if ($unavailable !== null) {
			// The runtime is the reason the step cannot run. Its config may well be
			// right, so say only that, not "a config it cannot read".
			$report['blocking'][] = $step->finding(reason: FlowNodePreflight::REASON_RUNTIME_UNAVAILABLE, detail: $unavailable);
			return $this->withDialect(report: $report, dialect: $this->dialectFindings(node: $node, step: $step));
		}

		return $this->withDialect(report: $this->configReport(node: $node, step: $step), dialect: $this->dialectFindings(node: $node, step: $step));
	}//end findings()

	/**
	 * A config the node rejects blocks the step; a config it accepts gets the node's advice as warnings.
	 *
	 * @param IFlowNode         $node The resolved node.
	 * @param FlowPreflightStep $step The step.
	 *
	 * @return array{blocking: array<int, array<string, string>>, warnings: array<int, array<string, string>>}
	 *
	 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
	 */
	private function configReport(IFlowNode $node, FlowPreflightStep $step): array {
		$report = self::NO_FINDINGS;
		$rejection = $this->configRejection(node: $node, step: $step);
		if ($rejection === null) {
			$report['warnings'] = $this->adviceFindings(node: $node, step: $step);
			return $report;
		}

		$report['blocking'][] = $step->finding(reason: FlowNodePreflight::REASON_CONFIG_REJECTED, detail: $rejection);

		return $report;
	}//end configReport()

	/**
	 * Why a step's runtime is missing here, or null when it answers or the node needs none.
	 *
	 * A node that cannot say is treated as available: an infrastructure fault while asking
	 * must not block a save, and the step still fails loudly if it runs without its runtime.
	 *
	 * @param IFlowNode $node The resolved node.
	 *
	 * @return string|null The node's reason, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-without-the-runner-the-code-step-is-hidden-and-refused
	 */
	private function runtimeUnavailable(IFlowNode $node): ?string {
		if (($node instanceof IFlowNodeRuntime) === false) {
			return null;
		}

		try {
			return $node->unavailableReason();
		} catch (Throwable $e) {
			$this->logNodeFailure(message: 'Could not ask a node whether its runtime answers: ' . $e->getMessage(), node: $node);
			return null;
		}
	}//end runtimeUnavailable()

	/**
	 * Ask the node whether it can read this step's config.
	 *
	 * @param IFlowNode         $node The resolved node.
	 * @param FlowPreflightStep $step The step.
	 *
	 * @return string|null The node's message, or null when it accepts the config.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	private function configRejection(IFlowNode $node, FlowPreflightStep $step): ?string {
		$config = $step->config();
		if (is_array($config) === false) {
			return 'Step config must be an object.';
		}

		return $this->refusalOf(node: $node, config: $config);
	}//end configRejection()

	/**
	 * The node's own refusal of a config, or null when it accepts it.
	 *
	 * A node that throws for a reason of its own (a broken translation, a
	 * missing collaborator) must not block the save — that would turn one bad
	 * node into an unsavable instance. Only the node's own refusal counts.
	 *
	 * BOTH SPL "bad argument" exceptions count as a refusal. This used to catch
	 * `UnexpectedValueException` alone, on the stated grounds that it "is what
	 * every implementation in-tree raises". That was untrue:
	 * `TriggerScheduleNode`, `TriggerObjectNode` and `FlowStateNode` all raise
	 * `InvalidArgumentException`, so their refusals were swallowed into the
	 * warning below and the flow saved clean.
	 *
	 * The consequence was the worst shape a validator can have — silent
	 * acceptance of exactly the configs it exists to catch. Measured against a
	 * live instance: a `trigger-schedule` carrying `cron: "@hourly"` (not a
	 * five-field expression) and a `trigger-object` naming a register that does
	 * not exist BOTH returned `{"valid":true,"blocking":[],"warnings":[]}`. The
	 * first flow would never fire; the second would subscribe to nothing.
	 * Neither failure is visible anywhere until someone wonders why a flow has
	 * not run.
	 *
	 * Discriminating on the SPL subclass was always fragile: both mean "this
	 * argument is wrong", the choice between them is a matter of taste, and
	 * third-party nodes (openconnector, hermiq) pick whichever they like. The
	 * distinction that actually matters — the node REFUSED the config, versus
	 * the node BROKE — is preserved by keeping the `Throwable` arm below.
	 *
	 * @param IFlowNode $node   The resolved node.
	 * @param array     $config The step's configuration.
	 *
	 * @return string|null The node's message, or null when it accepts the config.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	private function refusalOf(IFlowNode $node, array $config): ?string {
		try {
			$node->validateConfig($config);
		} catch (UnexpectedValueException | InvalidArgumentException $e) {
			return $e->getMessage();
		} catch (Throwable $e) {
			$this->logNodeFailure(
				message: 'A node\'s validateConfig() failed for its own reasons, not blocking: ' . $e->getMessage(),
				node: $node
			);
		}

		return null;
	}//end refusalOf()

	/**
	 * Log a node that broke while being asked about itself.
	 *
	 * @param string    $message What failed, without the class prefix.
	 * @param IFlowNode $node    The node that failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	private function logNodeFailure(string $message, IFlowNode $node): void {
		$this->logger->warning(
			message: '[FlowNodePreflight] ' . $message,
			context: ['file' => __FILE__, 'line' => __LINE__, 'node' => get_class($node)]
		);
	}//end logNodeFailure()

	/**
	 * Every config key on this step that the node will never read.
	 *
	 * Only asked of a node that declares its vocabulary. A node that does not
	 * implement {@see IFlowNodeConfigKeys} is skipped entirely and silently:
	 * OpenRegister cannot know what `openconnector.source-call` or
	 * `hermiq.agent-step` read, and guessing would refuse correct flows from
	 * apps that shipped before this contract existed. That is today's behaviour
	 * preserved exactly — no node gets WORSE, some get better.
	 *
	 * Four exemptions, all deliberate:
	 *
	 * - A key beginning with `$` is an authoring annotation. `$why` and
	 *   `$comment` appear throughout the fleet's flow documents, explaining to
	 *   the next reader why a step exists. The engine has never read them. A
	 *   check without this exemption would refuse nearly every real flow, which
	 *   is a worse outcome than no check at all.
	 * - `runAsDeclaredBy` on a node that reads `runAs` is not author config:
	 *   FlowTriggerValidator writes it on every save that delegates, and
	 *   FlowRunAttribution reads it at fire time. Refusing it refused every
	 *   delegated schedule, calendar or webhook trigger on its own save.
	 * - `suppressEvents` on a trigger step is a run option the engine reads
	 *   ({@see FlowRunEvents}), not the trigger node's own config.
	 * - `onError` gets its own diagnosis rather than a generic "unknown key",
	 *   because the author did not invent it — they put a real engine option
	 *   one level too deep, and telling them so is worth more than telling them
	 *   the key is unrecognised.
	 *
	 * @param IFlowNode         $node The resolved node.
	 * @param FlowPreflightStep $step The step.
	 *
	 * @return array{blocking: array<int, array<string, string>>, warnings: array<int, array<string, string>>}
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	private function dialectFindings(IFlowNode $node, FlowPreflightStep $step): array {
		$config = $step->config();
		$known = $this->declaredKeys(node: $node);
		if ($known === null || is_array($config) === false || $config === []) {
			return self::NO_FINDINGS;
		}

		// A node that reads runAs carries the delegation stamp the trigger
		// validator writes on save and the run attribution reads at fire time.
		if (in_array('runAs', $known, true) === true) {
			$known[] = FlowTriggerValidator::CONFIG_DECLARED_BY;
		}

		// A trigger step declares whether the flow's runs suppress events.
		if ($node instanceof IFlowTriggerNode) {
			$known[] = FlowRunEvents::KEY;
		}

		return $step->dialectFindings(known: $known);
	}//end dialectFindings()

	/**
	 * The node's advice on a config it accepts, as warnings.
	 *
	 * A node whose advice throws gives none: advice must never block a save.
	 *
	 * @param IFlowNode         $node The resolved node.
	 * @param FlowPreflightStep $step The step.
	 *
	 * @return array<int, array<string, string>> The warnings.
	 *
	 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
	 */
	private function adviceFindings(IFlowNode $node, FlowPreflightStep $step): array {
		return array_map(
			static fn (string $line): array => $step->finding(reason: FlowNodePreflight::REASON_CONFIG_ADVICE, detail: $line),
			$this->adviceLines(node: $node, config: $step->config())
		);
	}//end adviceFindings()

	/**
	 * The advice lines a node gives on a config, or none when it gives no advice or its advice throws.
	 *
	 * @param IFlowNode $node   The resolved node.
	 * @param mixed     $config The step's config.
	 *
	 * @return array<int, string> The lines.
	 *
	 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
	 */
	private function adviceLines(IFlowNode $node, mixed $config): array {
		if (($node instanceof IFlowNodeConfigAdvice) === false || is_array($config) === false) {
			return [];
		}

		try {
			return array_values($node->configAdvice(config: $config));
		} catch (Throwable $e) {
			$this->logNodeFailure(message: 'A node\'s configAdvice() failed, skipping its advice: '.$e->getMessage(), node: $node);
			return [];
		}
	}//end adviceLines()

	/**
	 * A node's declared config vocabulary, or null when it declares none.
	 *
	 * Null and `[]` are different answers and the caller must be able to tell
	 * them apart: `[]` is `openregister.switch` saying it reads no config at
	 * all, null is a node that never joined the contract and must therefore not
	 * be judged by it.
	 *
	 * A node whose own vocabulary lookup throws must not block the save — same
	 * reasoning as refusalOf(): one broken node cannot be allowed to make the
	 * instance unsavable.
	 *
	 * @param IFlowNode $node The resolved node.
	 *
	 * @return array<int, string>|null The keys, or null when unchecked.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	private function declaredKeys(IFlowNode $node): ?array {
		if (($node instanceof IFlowNodeConfigKeys) === false) {
			return null;
		}

		try {
			$known = $node->configKeys();
		} catch (Throwable $e) {
			$this->logNodeFailure(message: 'A node\'s configKeys() failed, skipping the dialect check: ' . $e->getMessage(), node: $node);
			return null;
		}

		return array_map(static fn ($key): string => (string)$key, (array)$known);
	}//end declaredKeys()

	/**
	 * Add the vocabulary findings of a node to a report.
	 *
	 * @param array{blocking: array, warnings: array} $report  The findings so far.
	 * @param array{blocking: array, warnings: array} $dialect The vocabulary findings.
	 *
	 * @return array{blocking: array, warnings: array}
	 */
	private function withDialect(array $report, array $dialect): array {
		return [
			'blocking' => array_merge($report['blocking'], $dialect['blocking']),
			'warnings' => array_merge($report['warnings'], $dialect['warnings']),
		];
	}//end withDialect()
}//end class
