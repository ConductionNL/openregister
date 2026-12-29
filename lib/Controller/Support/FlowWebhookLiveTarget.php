<?php

/**
 * Finds the live trigger node behind a webhook address token.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowCredentialIdentity;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use Throwable;

/**
 * The trigger a token names, while its flow can dispatch and still holds the webhook node with that token.
 *
 * Moved unchanged out of FlowWebhookAdmission, which keeps the credential checks.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookLiveTarget {

	/**
	 * Constructor.
	 *
	 * @param FlowWebhookTargets $targets The trigger lookup.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FlowWebhookTargets $targets,
	) {
	}//end __construct()

	/**
	 * The trigger stored for an address token with its live node and identity, or null when either is gone.
	 *
	 * @param string $token The address token.
	 *
	 * @return array|null The trigger, node, identity and app.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function find(string $token): ?array {
		$trigger = $this->targets->secrets->find(token: $token);
		if ($trigger === null) {
			return null;
		}

		$live = $this->liveNode(trigger: $trigger, token: $token);
		if ($live === null) {
			return null;
		}

		return ['trigger' => $trigger] + $live;
	}//end find()

	/**
	 * The live trigger node of a flow and the identity it runs as.
	 *
	 * @param array  $trigger The stored trigger.
	 * @param string $token   The address token.
	 *
	 * @return array|null The node and identity, or null when the flow cannot be dispatched.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `FlowCredentialIdentity::resolve()` is a named constructor.
	 */
	private function liveNode(array $trigger, string $token): ?array {
		$flow = $this->dispatchableFlow(flowId: $trigger['flow']);
		if ($flow === null) {
			return null;
		}

		$node = self::nodeWith(nodes: ($flow->getNodes() ?? []), want: ['id' => $trigger['node'], 'token' => $token]);
		if ($node === null) {
			return null;
		}

		return [
			'node'     => $node,
			'identity' => (string)FlowCredentialIdentity::resolve(flow: $flow, runAs: trim((string)($node['config']['runAs'] ?? ''))),
			'app'      => trim((string)$flow->getApp()),
		];
	}//end liveNode()

	/**
	 * The flow with this uuid when it exists and may be dispatched, else null.
	 *
	 * @param string $flowId The flow uuid.
	 *
	 * @return Flow|null
	 */
	private function dispatchableFlow(string $flowId): ?Flow {
		try {
			$flow = $this->targets->flows->findByUuid(uuid: $flowId);
		} catch (Throwable $e) {
			return null;
		}

		if ($flow->canDispatch() === false) {
			return null;
		}

		return $flow;
	}//end dispatchableFlow()

	/**
	 * The webhook node with this id and token.
	 *
	 * @param array $nodes The flow's nodes.
	 * @param array $want  The wanted id and token.
	 *
	 * @return array|null
	 */
	private static function nodeWith(array $nodes, array $want): ?array {
		foreach ($nodes as $node) {
			if (self::isWantedNode(node: $node, want: $want) === true) {
				return $node;
			}
		}

		return null;
	}//end nodeWith()

	/**
	 * Whether a node is the wanted webhook trigger.
	 *
	 * @param mixed $node The node.
	 * @param array $want The wanted id and token.
	 *
	 * @return boolean
	 */
	private static function isWantedNode(mixed $node, array $want): bool {
		return is_array($node) === true
			&& ($node['type'] ?? null) === TriggerWebhookNode::TYPE
			&& (string)($node['id'] ?? '') === $want['id']
			&& (string)($node['config']['token'] ?? '') === $want['token'];
	}//end isWantedNode()
}//end class
