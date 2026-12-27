<?php

/**
 * Finds the published step a direct-invoke flow run names, and overlays the caller's config on it.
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
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The step a direct-invoke run targets, with only the config keys its node declares taken from the caller.
 *
 * Split from {@see FlowRunService}: picking the step and filtering the caller's
 * config is one job with its own collaborators (the node registry and the
 * node config contracts), which walking a run does not need.
 *
 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
 */
final class FlowNodeCallerConfig {

	/**
	 * Constructor.
	 *
	 * @param FlowNodeRegistryInterface $registry Resolves step types to their nodes.
	 * @param LoggerInterface           $logger   The logger.
	 */
	public function __construct(
		private readonly FlowNodeRegistryInterface $registry,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Find one step by id in a resolved graph's `nodes` list.
	 *
	 * @param array<string, mixed> $pinned The resolved (published) graph.
	 * @param string $nodeId The step id to find.
	 *
	 * @return array<string, mixed>|null The step, or null when no node carries that id.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	public function stepById(array $pinned, string $nodeId): ?array {
		foreach ((array)($pinned['nodes'] ?? []) as $candidate) {
			if ((string)($candidate['id'] ?? '') === $nodeId) {
				return $candidate;
			}
		}

		return null;
	}//end stepById()

	/**
	 * Overlay the caller's config onto the published step, when the caller sent any.
	 *
	 * @param array<string, mixed> $step   The published step.
	 * @param array<string, mixed> $config The caller's config.
	 *
	 * @return array<string, mixed> The step to dispatch.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md
	 */
	public function withCallerConfig(array $step, array $config): array {
		if ($config === []) {
			return $step;
		}

		$step['config'] = array_merge(
			(array)($step['config'] ?? []),
			$this->callerConfigFor(stepType: (string)($step['type'] ?? ''), config: $config)
		);

		return $step;
	}//end withCallerConfig()

	/**
	 * Keep only the caller's keys that the node declares it reads.
	 *
	 * The caller of a direct invocation may read the subject, which is not the
	 * same as being the flow's author: a key the node's own vocabulary
	 * ({@see IFlowNodeConfigKeys::configKeys()}, else the keys of its
	 * {@see IFlowNodeConfigForm}) does not list is one the author never meant
	 * to expose, so it never reaches the node. A node that declares neither
	 * takes nothing from the caller (fail closed): the published step's own
	 * config is all it runs with.
	 *
	 * @param string $stepType The published step's node type.
	 * @param array $config The caller's config.
	 *
	 * @return array The caller's config limited to the node's declared keys.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#scenario-the-callers-config-reaches-the-node
	 */
	private function callerConfigFor(string $stepType, array $config): array {
		$node = $this->registeredNode(stepType: $stepType);
		if ($node === null) {
			return [];
		}

		$declared = $this->declaredConfigKeys(node: $node);
		if ($declared === null) {
			$this->logger->warning(
				message: '[FlowNodeCallerConfig] A direct-invoke caller sent config to a node that declares no config keys; it was ignored.',
				context: ['file' => __FILE__, 'line' => __LINE__, 'type' => $stepType, 'keys' => array_keys($config)]
			);

			return [];
		}

		return array_intersect_key($config, array_flip($declared));
	}//end callerConfigFor()

	/**
	 * The registered node of a step type, or null for a type the registry does not
	 * know: the dispatcher refuses an unknown type itself; nothing of the caller's reaches it.
	 *
	 * @param string $stepType The published step's node type.
	 *
	 * @return mixed The node, or null.
	 */
	private function registeredNode(string $stepType): mixed {
		try {
			return $this->registry->get(type: $stepType);
		} catch (Throwable) {
			return null;
		}
	}//end registeredNode()

	/**
	 * The config keys a node declares, through either config interface.
	 *
	 * @param mixed $node The registered node.
	 *
	 * @return string[]|null The declared keys, or null when the node declares none.
	 */
	private function declaredConfigKeys(mixed $node): ?array {
		if ($node instanceof IFlowNodeConfigKeys) {
			return array_map(static fn ($key): string => (string)$key, $node->configKeys());
		}

		if ($node instanceof IFlowNodeConfigForm) {
			return array_map(
				static fn ($field): string => (string)(((array)$field)['key'] ?? ''),
				$node->configForm()
			);
		}

		return null;
	}//end declaredConfigKeys()
}//end class
