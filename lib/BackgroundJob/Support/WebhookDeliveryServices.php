<?php

/**
 * OpenRegister webhook delivery services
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

use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\WebhookServiceInterface;

/**
 * The webhook store and the service a queued webhook delivery goes through.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-delivery-must-support-async-processing-via-background-jobs
 */
final class WebhookDeliveryServices {
	/**
	 * Bundle the services.
	 *
	 * @param WebhookMapperInterface $webhookMapper  Reads the webhook to deliver.
	 * @param WebhookServiceInterface $webhookService Delivers the webhook.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-delivery-must-support-async-processing-via-background-jobs
	 */
	public function __construct(
		public readonly WebhookMapperInterface $webhookMapper,
		public readonly WebhookServiceInterface $webhookService,
	) {
	}//end __construct()
}//end class
