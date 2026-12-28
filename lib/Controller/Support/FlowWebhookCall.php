<?php

/**
 * OpenRegister FlowWebhookCall
 *
 * One admitted call on a flow webhook trigger's address.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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

use OCA\OpenRegister\Service\Flow\Nodes\WebhookTriggerOptions;

/**
 * The address token, the path after it, the parsed body and the headers of one call.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookCall {
	/**
	 * Constructor.
	 *
	 * @param string $token   The address token.
	 * @param string $path    What follows the token in the address.
	 * @param mixed  $input   The parsed body.
	 * @param array  $headers The call's headers.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function __construct(
		public readonly string $token,
		public readonly string $path,
		public readonly mixed $input,
		public readonly array $headers,
	) {
	}//end __construct()

	/**
	 * The delivery id this call carries, where the trigger's config says to read it.
	 *
	 * @param array<string, mixed> $config The trigger node's config.
	 *
	 * @return string The id, empty when the call carries none.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WebhookTriggerOptions holds the pure rules of a webhook trigger's options.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function deliveryId(array $config): string {
		return WebhookTriggerOptions::deliveryIdOf(config: $config, call: ['headers' => $this->headers, 'body' => $this->input]);
	}//end deliveryId()
}//end class
