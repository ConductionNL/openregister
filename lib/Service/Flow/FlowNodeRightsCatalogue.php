<?php

/**
 * FlowNodeRightsCatalogue: every node right in use, with the node types that require it.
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

use Throwable;

/**
 * Lists the rights the registered nodes declare and the rights the administrator's map names.
 *
 * Split out of FlowNodeRightsGuard, which publishes this list as nodeRights().
 */
class FlowNodeRightsCatalogue {

	/**
	 * Constructor.
	 *
	 * @param FlowNodeRegistryInterface $nodes The registered step types.
	 */
	public function __construct(
		private readonly FlowNodeRegistryInterface $nodes,
	) {
	}//end __construct()

	/**
	 * The rights the registered nodes declare, skipping the node types the administrator's map overrides.
	 *
	 * @param array<string, string|null> $map The administrator's map.
	 *
	 * @return array<string, array{description: string, nodeTypes: array<int, string>}> Keyed by right.
	 */
	public function declaredRights(array $map): array {
		$rights = [];
		foreach ($this->nodes->palette() as $entry) {
			$type = (string) ($entry['id'] ?? '');
			$node = $this->requiringNode(type: $type, map: $map);
			if ($node === null) {
				continue;
			}

			foreach ($node->declaredRights() as $right => $description) {
				$rights = $this->withRight(rights: $rights, right: (string) $right, description: (string) $description, type: $type);
			}
		}

		return $rights;
	}//end declaredRights()

	/**
	 * The registered node of a type when it declares its own right and the map does not override it.
	 *
	 * @param string                     $type The step type.
	 * @param array<string, string|null> $map  The administrator's map.
	 *
	 * @return IFlowNodeRequiresRight|null The node, or null.
	 */
	private function requiringNode(string $type, array $map): ?IFlowNodeRequiresRight {
		if (array_key_exists($type, $map) === true) {
			return null;
		}

		$node = $this->node(type: $type);
		if (($node instanceof IFlowNodeRequiresRight) === false) {
			return null;
		}

		return $node;
	}//end requiringNode()

	/**
	 * The rights list with every right the administrator's map names.
	 *
	 * @param array<string, array{description: string, nodeTypes: array<int, string>}> $rights The list so far.
	 * @param array<string, string|null>                                               $map    The administrator's map.
	 *
	 * @return array<string, array{description: string, nodeTypes: array<int, string>}> Keyed by right.
	 */
	public function withMappedRights(array $rights, array $map): array {
		foreach ($map as $type => $right) {
			if ($right !== null) {
				$description = sprintf('Use the step "%s" in a flow (set by an administrator).', $type);
				$rights      = $this->withRight(rights: $rights, right: $right, description: $description, type: (string) $type);
			}
		}

		return $rights;
	}//end withMappedRights()

	/**
	 * The registered node of a type, or null when none is.
	 *
	 * @param string $type The step type.
	 *
	 * @return IFlowNode|null
	 */
	private function node(string $type): ?IFlowNode {
		try {
			return $this->nodes->get(type: $type);
		} catch (Throwable $e) {
			return null;
		}
	}//end node()

	/**
	 * The rights list with one more node type requiring a right.
	 *
	 * @param array<string, array{description: string, nodeTypes: array<int, string>}> $rights      The list so far.
	 * @param string                                                                   $right       The right.
	 * @param string                                                                   $description Its description.
	 * @param string                                                                   $type        The node type.
	 *
	 * @return array<string, array{description: string, nodeTypes: array<int, string>}>
	 */
	private function withRight(array $rights, string $right, string $description, string $type): array {
		$rights[$right] ??= ['description' => $description, 'nodeTypes' => []];
		if (in_array($type, $rights[$right]['nodeTypes'], true) === false) {
			$rights[$right]['nodeTypes'][] = $type;
		}

		return $rights;
	}//end withRight()
}//end class
