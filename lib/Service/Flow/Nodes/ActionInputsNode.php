<?php

/**
 * Puts the inputs an action was run with on every item, under `inputs`.
 *
 * An action's inputs travel in the run context (`context.inputs`), which a
 * template cannot read: `{{…}}` renders against the item. This step copies
 * them onto the item so every later step reads `{{inputs.from}}` with the
 * interpolation it already uses. `writeOnly` inputs are exchanged here for
 * the request-scoped values {@see ObjectActionSecrets} holds, so they are
 * usable by the steps and never stored with the run.
 *
 * Lowered inline `steps` start with this node. A stored flow bound to an
 * action may place it after its manual trigger for the same effect.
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
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;

/**
 * Copies the run's action inputs onto each item.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems::item() and ObjectActionSecrets::read() are the
 *   stateless item builder and the request-scoped holder every reader shares.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
 */
class ActionInputsNode extends LogicNodeBase implements IFlowNode, IFlowNodeConfigKeys, IFlowNodeTaxonomy, ActionInputsNodeInterface,
	IFlowNodeConfigForm
{

	/**
	 * The step type.
	 *
	 * @var string
	 */
	public const TYPE = 'openregister.action-inputs';

	/**
	 * The step type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	#[\Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Action inputs');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Make the inputs the action was run with readable as {{inputs.name}}.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/rename.svg');
	}//end getIcon()

	/**
	 * The step takes no configuration.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	#[\Override]
	public function configKeys(): array {
		return [];
	}//end configKeys()

	/**
	 * An action-inputs step takes no configuration, and says so.
	 *
	 * An empty form, not an absent one: the editor shows "this node takes no
	 * configuration" instead of a JSON pane over keys nothing reads.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-node-config-forms/tasks.md
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	#[\Override]
	public function configForm(): array {
		// The step's configKeys() is empty: the step reads the action's inputs from the run,
		// not from its own configuration.
		return [];
	}//end configForm()

	/**
	 * Nothing to validate.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface fixes the signature.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	#[\Override]
	public function validateConfig(array $config): void {
	}//end validateConfig()

	/**
	 * Set `inputs` on every item from the run context and the held writeOnly values.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each carrying `inputs`.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$context = $call->context;
		return $this->withInputs(items: $items, inputs: $this->inputsOf(context: $context));
	}//end execute()

	/**
	 * The run's inputs merged with the held writeOnly values.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return array The inputs every item carries.
	 */
	private function inputsOf(array $context): array {
		return array_merge(
			(array)($context['inputs'] ?? []),
			ObjectActionSecrets::read(ref: ($context[ObjectActionSecrets::CONTEXT_KEY] ?? null))
		);
	}//end inputsOf()

	/**
	 * Every item with `inputs` set on its json.
	 *
	 * @param array $items  The input items.
	 * @param array $inputs The inputs to set.
	 *
	 * @return array The items, each carrying `inputs`.
	 */
	private function withInputs(array $items, array $inputs): array {
		$out = [];
		foreach ($items as $index => $item) {
			$json = (array)($item[FlowItems::JSON] ?? []);
			$json['inputs'] = $inputs;
			$out[] = FlowItems::item(json: $json, options: new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: $index));
		}

		return $out;
	}//end withInputs()

	/**
	 * The BPMN kind.
	 *
	 * @return string The kind.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-running-an-action-validates-inputs-checks-the-right-and-the-precondition-then-executes-its-body
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SCRIPT_TASK;
	}//end getKind()
}//end class
