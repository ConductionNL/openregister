<?php

/**
 * OpenRegister FlowWebhookAddresses
 *
 * Reads a flow's incoming-webhook address without a user session.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-an-in-process-caller-reads-a-flows-webhook-address-without-a-session
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCP\IURLGenerator;
use Throwable;

/**
 * Loads the flow unscoped, as the webhook endpoint does, and turns the trigger's token into
 * the absolute address the endpoint answers on.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-an-in-process-caller-reads-a-flows-webhook-address-without-a-session
 */
class FlowWebhookAddresses implements FlowWebhookAddressInterface {

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $flows Loads the flow without a session.
	 * @param IURLGenerator       $urls  Makes the address absolute.
	 */
	public function __construct(
		private readonly FlowMapperInterface $flows,
		private readonly IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * The absolute webhook URL of a flow's incoming-webhook trigger.
	 *
	 * @param string      $flowId The flow uuid.
	 * @param string|null $nodeId The trigger node id; null picks the first webhook trigger.
	 *
	 * @return string|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowWebhookSecrets::address() is the one place the hook path is written.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-an-in-process-caller-reads-a-flows-webhook-address-without-a-session
	 */
	#[\Override]
	public function webhookUrl(string $flowId, ?string $nodeId = null): ?string {
		foreach ($this->nodesOf(flowId: $flowId) as $node) {
			if (self::isWanted(node: $node, nodeId: $nodeId) === true) {
				return $this->urls->getAbsoluteURL(FlowWebhookSecrets::address(token: trim((string)$node['config']['token'])));
			}
		}

		return null;
	}//end webhookUrl()

	/**
	 * The flow's nodes, empty when it does not exist.
	 *
	 * @param string $flowId The flow uuid.
	 *
	 * @return array<int|string, mixed>
	 */
	private function nodesOf(string $flowId): array {
		try {
			return ($this->flows->findByUuid(uuid: $flowId)->getNodes() ?? []);
		} catch (Throwable) {
			return [];
		}
	}//end nodesOf()

	/**
	 * Whether a node is a webhook trigger with a token, and the wanted one when an id is given.
	 *
	 * @param mixed       $node   A flow node.
	 * @param string|null $nodeId The wanted node id, or null for any.
	 *
	 * @return bool
	 */
	private static function isWanted(mixed $node, string|null $nodeId): bool {
		return is_array($node) === true
			&& self::isTokenWebhook(node: $node) === true
			&& self::hasId(node: $node, nodeId: $nodeId) === true;
	}//end isWanted()

	/**
	 * Whether a node is a webhook trigger whose config carries a non-blank token.
	 *
	 * @param array<int|string, mixed> $node A flow node.
	 *
	 * @return bool
	 */
	private static function isTokenWebhook(array $node): bool {
		return ($node['type'] ?? null) === TriggerWebhookNode::TYPE
			&& trim((string)($node['config']['token'] ?? '')) !== '';
	}//end isTokenWebhook()

	/**
	 * Whether a node is the wanted one: any node when no id is given, else the one with that id.
	 *
	 * @param array<int|string, mixed> $node   A flow node.
	 * @param string|null              $nodeId The wanted node id, or null for any.
	 *
	 * @return bool
	 */
	private static function hasId(array $node, string|null $nodeId): bool {
		return $nodeId === null || (string)($node['id'] ?? '') === $nodeId;
	}//end hasId()
}//end class
