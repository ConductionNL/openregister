<?php

/**
 * What a node declares beyond its metadata: config keys, config form and required right.
 *
 * Populated by dispatching {@see RegisterFlowNodesEvent}, the same way core's
 * workflow engine populates its operator list. The palette a flow author sees
 * is this catalogue; the step a run executes is resolved out of it by `type`.
 *
 * This is what makes "apps present nodes through OpenRegister" true rather than
 * aspirational: hermiq contributes an agent step, openconnector contributes a
 * synchronisation step, and neither one needs an engine change or a release of
 * OpenRegister to do it.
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
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Reads the optional config surface and required right a node declares.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final class FlowNodeConfigSurface {

	/**
	 * A palette entry with the node's config vocabulary and form, when it declares them.
	 *
	 * @param IFlowNode            $node  The node.
	 * @param array<string, mixed> $entry The entry so far.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function withConfigSurface(IFlowNode $node, array $entry): array {
		// The node's config vocabulary, when it declares one. This is
		// what stops a second, hand-maintained table of accepted keys
		// from existing somewhere else and drifting: hydra's
		// `scripts/test-flow-definitions.sh` keeps exactly such a table
		// today, and a table maintained in another repository is only
		// ever correct until the next node ships a key.
		//
		// ABSENT rather than empty when the node declares nothing, so a
		// consumer can tell "reads no config" (`[]`, which
		// openregister.switch really means) from "did not say", which
		// is every node predating IFlowNodeConfigKeys and must not be
		// read as a licence to reject its keys.
		if (($node instanceof IFlowNodeConfigKeys) === true) {
			$entry['configKeys'] = array_values($node->configKeys());
		}

		// The node's own form, when it describes one. Absent — not
		// empty — when it does not, for the same reason `configKeys`
		// is: the editor must be able to tell "this node described no
		// form, fall back to raw JSON" from "this node has no fields",
		// and an empty array would say the second while meaning the
		// first.
		if (($node instanceof IFlowNodeConfigForm) === true) {
			$entry['configForm'] = array_values($node->configForm());
		}

		return $entry;
	}//end withConfigSurface()

	/**
	 * The right a node declares for a step with no configuration, or null.
	 *
	 * @param IFlowNode $node The node.
	 *
	 * @return string|null The right.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function requiredRightOf(IFlowNode $node): ?string {
		if (($node instanceof IFlowNodeRequiresRight) === false) {
			return null;
		}

		return $node->requiredRight(config: []);
	}//end requiredRightOf()
}//end class
