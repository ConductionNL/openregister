<?php

/**
 * Ends the run deliberately — n8n's "Stop And Error".
 *
 * A flow sometimes needs to stop on purpose: a guard condition was met, a
 * precondition failed, a branch should go no further. This node throws
 * {@see FlowStop}, which the engine turns into a clean `stopped` or, when the
 * node is configured as an error, a `failed` run carrying the message.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-logic/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowStop;
use OCA\OpenRegister\Service\Flow\IFlowEndNode;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;

/**
 * Stops the run, optionally as an error.
 */
class EndNode extends LogicNodeBase implements IFlowNode, EndNodeInterface,
	IFlowNodeConfigKeys, IFlowNodeConfigForm, IFlowEndNode, IFlowNodeTaxonomy, IFlowSideEffectFree
{
	/**
	 * The step type.
	 *
	 * @return string The id.
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.end';
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('End');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('End the flow here, optionally as an error with a message.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/close.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of a stop step.
	 *
	 * Both keys are OPTIONAL — a stop with no config is a perfectly good "end
	 * this branch here" — which is why `validateConfig()` below has nothing to
	 * require and why an empty body was, on its own terms, correct. It is also
	 * why this node was the one that let `{"status": "...", "reason": "..."}`
	 * through: a required-key check cannot object to a config with no required
	 * keys. Naming the vocabulary is the only thing that can.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		// `next` overrides the manual trigger's hint for the run that reached
		// THIS ending: "close and notify" and "close and move on" can be one
		// flow with two endings.
		return ['error', 'message', 'next', 'scope'];
	}//end configKeys()

	/**
	 * Whether this ending is a failure, its message, and where the person goes afterwards.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	#[\Override]
	public function configForm(): array {
		return [$this->errorField(), $this->messageField(), $this->nextField()];
	}//end configForm()

	/**
	 * The field that ends the run as failed.
	 *
	 * @return array<string, mixed>
	 */
	private function errorField(): array {
		return [
			'key' => 'error',
			'label' => $this->l10n->t('End the run as failed'),
			'type' => 'boolean',
			'help' => $this->l10n->t('Failing is an outcome, not the absence of one: leave this off for an ending the flow expects.'),
		];
	}//end errorField()

	/**
	 * The field for the message written to the run log.
	 *
	 * @return array<string, mixed>
	 */
	private function messageField(): array {
		return [
			'key' => 'message',
			'label' => $this->l10n->t('Message'),
			'type' => 'text',
			'help' => $this->l10n->t('Written to the run log as the reason the run ended here.'),
		];
	}//end messageField()

	/**
	 * The field for where the person goes after a run that ends here.
	 *
	 * @return array<string, mixed>
	 */
	private function nextField(): array {
		return [
			'key' => 'next',
			'label' => $this->l10n->t('Afterwards, go to'),
			'type' => 'text',
			'help' => $this->l10n->t(
				'Overrides the manual trigger\'s choice for a run that ends here: "stay", "next" or "list". Empty keeps the trigger\'s choice.'
			),
		];
	}//end nextField()

	/**
	 * Nothing to REQUIRE — a stop with no message is a fine clean stop.
	 *
	 * Empty, and correct to be: this node has no mandatory key, so there is
	 * nothing here to miss. The check that catches a stop step written in
	 * another node's dialect is {@see self::configKeys()} above, which is a
	 * different question and needed a different method to ask it.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) IFlowNode::validateConfig() declares the config;
	 *     this node takes no configuration to check.
	 */
	#[\Override]
	public function validateConfig(array $config): void {

	}//end validateConfig()

	/**
	 * End the run.
	 *
	 * Ends the run when it receives items. An EMPTY item list means this
	 * branch was not taken, and the node passes through instead — see the
	 * comment in the body for why that distinction is load-bearing.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The empty item list, when there was nothing to stop for.
	 *
	 * @throws FlowStop When items reached it — this is how the node ends the run.
	 *
	 * @spec openspec/changes/end-node-path-scope/specs/flow-engine/spec.md
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$config = $call->config;
		// A stop that received NOTHING is a branch that was not taken.
		//
		// `FlowEngine::advanceItems()` marks every place on a firing
		// transition's `to` list and then distributes items to them by output
		// tag — so after a route, the branch the router did NOT choose is
		// marked and holds zero items. Its steps still fire. For an item-driven
		// node that is harmless (zero items, zero work; `SourceCallNode` even
		// short-circuits explicitly). For a stop it was not: the node threw
		// regardless, so a graph with a refusal stop on each guard branch ended
		// its run on a guard that had not tripped.
		//
		// Measured on hydra's commit-by-API flow: every step through
		// `move-ref` completed, the branch ref genuinely moved on GitHub — and
		// the run reported `failed` with "the branch tip moved while the commit
		// was being built". The opposite of what happened, and the failure the
		// rail exists to report is exactly the one it falsely claimed. A caller
		// reading the run status would roll back a commit that was correct.
		//
		// Refusing on an empty branch also cannot be what an author meant: they
		// wrote the stop to describe a condition, and no items reaching it means
		// the condition did not select anything.
		if ($items === [] || $this->endsOnlyItsPath(config: $config) === true) {
			return [];
		}

		throw $this->stopFor(config: $config);
	}//end execute()

	/**
	 * Whether this end closes only the path it sits on (`scope: "path"`), leaving other branches running.
	 *
	 * The default, `run`, ends the whole run, which existing flows rely on (a refusal stop on one
	 * branch ends the run). An error end always fails the run: a failure is never local to a path.
	 *
	 * @param array $config The node config.
	 *
	 * @return bool True for a clean end with `scope: "path"`.
	 *
	 * @spec openspec/changes/end-node-path-scope/specs/flow-engine/spec.md
	 */
	private function endsOnlyItsPath(array $config): bool {
		return (($config['scope'] ?? 'run') === 'path' && ($config['error'] ?? false) !== true);
	}//end endsOnlyItsPath()

	/**
	 * The stop a reached end node throws: its configured message, or the
	 * default for a plain or an error stop.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return FlowStop The stop to throw.
	 */
	private function stopFor(array $config): FlowStop {
		$isError = (($config['error'] ?? false) === true);
		$message = trim((string)($config['message'] ?? ''));
		if ($message === '' && $isError === true) {
			return new FlowStop(reason: 'Flow stopped with an error', isError: true);
		}

		if ($message === '') {
			$message = 'Flow stopped';
		}

		return new FlowStop(reason: $message, isError: $isError);
	}//end stopFor()

	/**
	 * What kind of step this is. An end.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/specs/flow-node-taxonomy/spec.md#requirement-a-node-declares-a-semantic-kind-drawn-from-bpmn
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_EVENT;

	}//end getKind()
}//end class
