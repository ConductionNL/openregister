<?php

/**
 * Asks a stored trigger node's resolved implementation to refuse its own config.
 *
 * Split out of {@see FlowTriggerValidator}: this is the node-type side (resolve
 * the node, tell triggers from steps, run validateConfig), while the validator
 * keeps the save-time orchestration and the delegation stamp.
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

use OCA\OpenRegister\Service\Flow\Nodes\TriggerScheduleNodeInterface;
use UnexpectedValueException;

/**
 * Resolves a stored node to its trigger implementation and validates its config.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowTriggerNodeChecks {

	/**
	 * Let the trigger refuse its config; the config when it passes.
	 *
	 * A schedule trigger on a DISABLED flow is asked through
	 * {@see TriggerScheduleNodeInterface::validateConfigWhileDisabled()}, which
	 * accepts an empty `runAs`. Every other trigger, and every enabled flow,
	 * is asked through validateConfig() as before.
	 *
	 * @param object               $registry The node registry.
	 * @param array<string, mixed> $node     The stored node.
	 * @param boolean              $enabled  Whether the flow is saved switched on.
	 *
	 * @return array<string, mixed>|null The config the node accepted, or null when the node is no trigger.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function checkedConfig(object $registry, array $node, bool $enabled): ?array {
		$resolved = $this->triggerNodeFor(registry: $registry, node: $node);
		if ($resolved === null) {
			return null;
		}

		$config = $this->configOf(node: $node);

		// The node's own message goes through unchanged: it names the key and
		// says why, which is the point of asking the node rather than
		// re-implementing its rules out here.
		if ($enabled === false && $resolved instanceof TriggerScheduleNodeInterface) {
			$resolved->validateConfigWhileDisabled($config);

			return $config;
		}

		$resolved->validateConfig($config);

		return $config;
	}//end checkedConfig()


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
	public function configOf(array $node): array {
		$config = ($node['config'] ?? []);
		if (is_array($config) === false) {
			return [];
		}

		return $config;
	}//end configOf()
}//end class
