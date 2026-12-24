<?php

/**
 * Resolves a flow node as a trigger and lets it check its own config.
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
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Service\Flow\Nodes\TriggerWhileDisabledInterface;
use UnexpectedValueException;

/**
 * Asks one trigger node whether it accepts its config.
 */
class FlowTriggerNodeCheck {

	/**
	 * The trigger node's config after the node accepted it; null when the type is not a resolvable trigger.
	 *
	 * @param object $registry The node registry.
	 * @param array  $node     The node as stored on the flow.
	 * @param bool   $enabled  Whether the flow is saved enabled.
	 *
	 * @return array|null The checked config, or null for a node this instance does not validate.
	 *
	 * @throws \InvalidArgumentException When the node rejects its config.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function checkedConfigFor(object $registry, array $node, bool $enabled): ?array {
		$resolved = $this->triggerNodeFor(registry: $registry, node: $node);
		if ($resolved === null) {
			return null;
		}

		return $this->checkedConfig(node: $node, resolved: $resolved, enabled: $enabled);
	}//end checkedConfigFor()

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
}//end class
