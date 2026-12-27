<?php

/**
 * OpenRegister webhook desks
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

/**
 * The collaborators behind the webhook routes, built from the controller's services.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookDesks {

	/**
	 * The access collaborator.
	 *
	 * @var WebhookAccess
	 */
	public readonly WebhookAccess $access;

	/**
	 * The refusals collaborator.
	 *
	 * @var WebhookRefusals
	 */
	public readonly WebhookRefusals $refusals;

	/**
	 * The failures collaborator.
	 *
	 * @var WebhookFailures
	 */
	public readonly WebhookFailures $failures;

	/**
	 * The logViews collaborator.
	 *
	 * @var WebhookLogViews
	 */
	public readonly WebhookLogViews $logViews;

	/**
	 * The owned collaborator.
	 *
	 * @var WebhookOwned
	 */
	public readonly WebhookOwned $owned;

	/**
	 * The retries collaborator.
	 *
	 * @var WebhookRetries
	 */
	public readonly WebhookRetries $retries;

	/**
	 * The testDelivery collaborator.
	 *
	 * @var WebhookTestDelivery
	 */
	public readonly WebhookTestDelivery $testDelivery;

	/**
	 * The previews collaborator.
	 *
	 * @var WebhookPreviews
	 */
	public readonly WebhookPreviews $previews;

	/**
	 * Build every collaborator over one shared access object.
	 *
	 * @param WebhooksControllerServices $services The webhooks controller services.
	 */
	public function __construct(WebhooksControllerServices $services) {
		$this->access = new WebhookAccess(services: $services);
		$this->refusals = new WebhookRefusals(access: $this->access, services: $services);
		$this->failures = new WebhookFailures(services: $services);
		$this->logViews = new WebhookLogViews(access: $this->access, services: $services);
		$this->owned = new WebhookOwned(access: $this->access, services: $services);
		$this->retries = new WebhookRetries(access: $this->access, services: $services);
		$this->testDelivery = new WebhookTestDelivery(services: $services);
		$this->previews = new WebhookPreviews(services: $services);
	}//end __construct()
}//end class
