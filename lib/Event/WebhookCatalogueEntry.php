<?php

/**
 * WebhookCatalogueEntry: where a declared app event is listed in the webhook event catalogue, and how.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-an-app-declares-its-own-event-for-webhook-delivery
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;


/**
 * The category a declared app event is listed under in the event catalogue, and its label there.
 *
 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-an-app-declares-its-own-event-for-webhook-delivery
 */
final class WebhookCatalogueEntry {

	/**
	 * Constructor.
	 *
	 * @param string            $category Category shown in the event catalogue.
	 * @param WebhookEventLabel $label    The name and description shown in the event catalogue.
	 */
	public function __construct(
		public readonly string $category,
		public readonly WebhookEventLabel $label,
	) {
	}//end __construct()
}//end class
