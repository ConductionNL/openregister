<?php

/**
 * OpenRegister FlowWebhookAddressInterface
 *
 * The public address of a flow's incoming-webhook trigger, for in-process callers.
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

/**
 * Answers the absolute URL a provider must call to start a flow, so an app that registers
 * webhooks at a provider never builds OpenRegister's hook path itself.
 *
 * In-process only (not HTTP-routed) and independent of any user session, so a background
 * job can ask. The address is a capability: callers hand it to the provider and nowhere else.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-an-in-process-caller-reads-a-flows-webhook-address-without-a-session
 */
interface FlowWebhookAddressInterface {

	/**
	 * The absolute webhook URL of a flow's incoming-webhook trigger.
	 *
	 * @param string      $flowId The flow uuid.
	 * @param string|null $nodeId The trigger node id; null picks the flow's only (or first) webhook trigger.
	 *
	 * @return string|null The URL, or null when the flow does not exist, has no such trigger, or the trigger
	 *                     has no address yet (the flow was never saved with it).
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-an-in-process-caller-reads-a-flows-webhook-address-without-a-session
	 */
	public function webhookUrl(string $flowId, ?string $nodeId = null): ?string;
}//end interface
