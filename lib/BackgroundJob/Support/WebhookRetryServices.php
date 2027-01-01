<?php

/**
 * OpenRegister webhook retry services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Service\WebhookServiceInterface;

/**
 * The webhook stores and the service a webhook retry redelivers through.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookRetryServices {
	/**
	 * Bundle the services.
	 *
	 * @param WebhookDeliveryStores $stores         The webhook and webhook log mappers.
	 * @param WebhookServiceInterface $webhookService Redelivers a failed webhook.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function __construct(
		public readonly WebhookDeliveryStores $stores,
		public readonly WebhookServiceInterface $webhookService,
	) {
	}//end __construct()
}//end class
