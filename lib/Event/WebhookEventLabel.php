<?php

/**
 * WebhookEventLabel: the name and description an app event shows in the webhook event catalogue.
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
 * The name and description shown for a declared app event in the event catalogue.
 *
 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-an-app-declares-its-own-event-for-webhook-delivery
 */
final class WebhookEventLabel {

	/**
	 * Constructor.
	 *
	 * @param string $name        Name shown in the event catalogue.
	 * @param string $description Description shown in the event catalogue.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $description,
	) {
	}//end __construct()
}//end class
