<?php

/**
 * Where the flow webhook endpoint finds the trigger and the flow a call addresses.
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

use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowWebhookSecrets;
use OCA\OpenRegister\Service\Flow\WebhookProfileVerifier;

/**
 * Bundles the token-to-trigger lookup, the flow loader and the profile verifier of the webhook endpoint.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookTargets {

	/**
	 * Constructor.
	 *
	 * @param FlowWebhookSecrets          $secrets  Finds the trigger and its secret by token.
	 * @param FlowMapperInterface         $flows    Loads the addressed flow.
	 * @param WebhookProfileVerifier|null $verifier Checks a call against a trigger's verification profile; null refuses every such call.
	 */
	public function __construct(
		public readonly FlowWebhookSecrets $secrets,
		public readonly FlowMapperInterface $flows,
		public readonly ?WebhookProfileVerifier $verifier = null,
	) {
	}//end __construct()
}//end class
