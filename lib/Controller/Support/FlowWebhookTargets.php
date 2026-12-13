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
 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowWebhookSecrets;

/**
 * Bundles the token-to-trigger lookup and the flow loader of the webhook endpoint.
 *
 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookTargets {

	/**
	 * Constructor.
	 *
	 * @param FlowWebhookSecrets  $secrets Finds the trigger and its secret by token.
	 * @param FlowMapperInterface $flows   Loads the addressed flow.
	 */
	public function __construct(
		public readonly FlowWebhookSecrets $secrets,
		public readonly FlowMapperInterface $flows,
	) {
	}//end __construct()
}//end class
