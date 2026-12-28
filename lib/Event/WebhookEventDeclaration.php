<?php

/**
 * WebhookEventDeclaration: an app event declared as deliverable to webhooks, with its catalogue entry.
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
 * The app's event class, the name, description and category shown in the event catalogue, and its payload method.
 *
 * The typed form of the parameters of AppWebhookEvents::declare().
 *
 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-an-app-declares-its-own-event-for-webhook-delivery
 */
final class WebhookEventDeclaration {

	/**
	 * Constructor.
	 *
	 * @param string $event       The app's event class name.
	 * @param string $name        Name shown in the event catalogue.
	 * @param string $description Description shown in the event catalogue.
	 * @param string $category    Category shown in the event catalogue.
	 * @param string $payload     Public, argument-free method of the event returning the payload array.
	 */
	public function __construct(
		public readonly string $event,
		public readonly string $name,
		public readonly string $description,
		public readonly string $category,
		public readonly string $payload='getPayload',
	) {
	}//end __construct()
}//end class
