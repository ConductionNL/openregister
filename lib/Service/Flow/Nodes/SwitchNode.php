<?php

/**
 * The visible anchor for a branch — If / Switch.
 *
 * The routing itself is not done here: the engine picks which outgoing edge to
 * follow by evaluating each edge's `condition`, so a Switch is just a node with
 * several conditioned edges leaving it. This node is the thing an author drops
 * on the canvas and draws those edges from; it passes its items straight
 * through, unchanged, to whichever branch the engine selects.
 *
 * Keeping the decision on the edges rather than in a node is deliberate: it
 * means any node can branch (an agent step can have a "succeeded" and a
 * "failed" edge), and the palette entry is a convenience, not a requirement.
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
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;

/**
 * A pass-through node whose outgoing edges carry the routing conditions.
 */
class SwitchNode extends LogicNodeBase implements IFlowNode, IFlowNodeConfigKeys, IFlowNodeTaxonomy, IFlowSideEffectFree, SwitchNodeInterface,
	IFlowNodeConfigForm
{
	/**
	 * The step type.
	 *
	 * @return string The id.
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.switch';
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Switch');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Send the flow down one of several branches, chosen by the condition on each.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/caret.svg');
	}//end getIcon()

	/**
	 * A switch reads NO config — its conditions live on its outgoing edges.
	 *
	 * The empty list is a real statement, not a stub: any key at all on a
	 * switch step is one nothing will ever read. An author who writes
	 * `config.rules` here has written a route and drawn a switch, and the flow
	 * will pass every item down the first edge without complaint.
	 *
	 * @return array<int, string> The accepted config keys — none.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return [];
	}//end configKeys()

	/**
	 * A switch takes no configuration, and says so.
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
		// The conditions live on the outgoing edges, not on the node, so there is
		// no key to describe.
		return [];
	}//end configForm()

	/**
	 * Nothing to validate on the node — the conditions live on its edges.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-logic/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) IFlowNode::validateConfig() declares the config;
	 *     this node takes no configuration to check.
	 */
	#[\Override]
	public function validateConfig(array $config): void {

	}//end validateConfig()

	/**
	 * Pass items through untouched; the engine routes them.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, unchanged.
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		return $items;
	}//end execute()

	/**
	 * What kind of step this is. Chooses which way out.
	 *
	 * @return string The BPMN kind.
	 *
	 * @spec openspec/specs/flow-node-taxonomy/spec.md#requirement-a-node-declares-a-semantic-kind-drawn-from-bpmn
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_GATEWAY;

	}//end getKind()
}//end class
