<?php

/**
 * FlowWebhookTokens: the address tokens of a flow's webhook trigger nodes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;

/**
 * Which nodes are webhook triggers, and their tokens taken off or carried over.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
final class FlowWebhookTokens {

	/**
	 * Whether a node is a webhook trigger with an id.
	 *
	 * @param mixed $node The node.
	 *
	 * @return bool
	 */
	public static function isWebhookNode(mixed $node): bool {
		return is_array($node) === true
			&& ($node['type'] ?? null) === TriggerWebhookNode::TYPE
			&& trim((string)($node['id'] ?? '')) !== '';
	}//end isWebhookNode()

	/**
	 * The nodes with the address token taken off every webhook node.
	 *
	 * A token addresses one trigger on one instance, so a flow carried to
	 * another instance or organisation travels without it and gets its own.
	 *
	 * @param array<int, mixed> $nodes The flow's nodes.
	 *
	 * @return array<int, mixed> The nodes, webhook nodes without `config.token`.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-exports-flows-through-the-api
	 */
	public static function withoutTokens(array $nodes): array {
		foreach ($nodes as $position => $node) {
			if (self::isWebhookNode(node: $node) === true && is_array($node['config'] ?? null) === true) {
				unset($nodes[$position]['config']['token']);
			}
		}

		return $nodes;
	}//end withoutTokens()

	/**
	 * The incoming nodes with the stored token of each webhook node that has the same id.
	 *
	 * Re-importing a flow keeps the webhook addresses its callers already use.
	 *
	 * @param array<int, mixed> $nodes  The incoming nodes, without tokens.
	 * @param array<int, mixed> $stored The stored nodes.
	 *
	 * @return array<int, mixed> The incoming nodes, tokens carried over where the node is the same.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-exports-flows-through-the-api
	 */
	public static function carryTokens(array $nodes, array $stored): array {
		$tokens = self::storedTokens(stored: $stored);
		foreach ($nodes as $position => $node) {
			if (self::isWebhookNode(node: $node) === true && isset($tokens[(string)$node['id']]) === true) {
				$config = (array)($node['config'] ?? []);
				$config['token'] = $tokens[(string)$node['id']];
				$nodes[$position]['config'] = $config;
			}
		}

		return $nodes;
	}//end carryTokens()

	/**
	 * The tokens of the stored webhook nodes, by node id.
	 *
	 * @param array<int, mixed> $stored The stored nodes.
	 *
	 * @return array<string, string>
	 */
	private static function storedTokens(array $stored): array {
		$tokens = [];
		foreach ($stored as $node) {
			if (self::isWebhookNode(node: $node) === true && trim((string)($node['config']['token'] ?? '')) !== '') {
				$tokens[(string)$node['id']] = (string)$node['config']['token'];
			}
		}

		return $tokens;
	}//end storedTokens()
}//end class
