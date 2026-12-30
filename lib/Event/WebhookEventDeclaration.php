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
 * The app's event class, its catalogue entry (category, name and description), and its payload method.
 *
 * The typed form of the parameters of AppWebhookEvents::declare(). The payload method is `getPayload`
 * unless withPayload() names another, on a copy.
 *
 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-an-app-declares-its-own-event-for-webhook-delivery
 */
final class WebhookEventDeclaration {

	/**
	 * Public, argument-free method of the event returning the payload array.
	 *
	 * @var string
	 */
	private string $payload = 'getPayload';

	/**
	 * Constructor.
	 *
	 * @param string                $event The app's event class name.
	 * @param WebhookCatalogueEntry $entry Its category, name and description in the event catalogue.
	 */
	public function __construct(
		public readonly string $event,
		public readonly WebhookCatalogueEntry $entry,
	) {
	}//end __construct()

	/**
	 * A copy that reads the payload from another method of the event.
	 *
	 * @param string $payload Public, argument-free method of the event returning the payload array.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-an-app-declares-its-own-event-for-webhook-delivery
	 */
	public function withPayload(string $payload): self {
		$copy          = clone $this;
		$copy->payload = $payload;
		return $copy;
	}//end withPayload()

	/**
	 * The method of the event that returns the payload array.
	 *
	 * @return string The method name.
	 *
	 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-an-app-declares-its-own-event-for-webhook-delivery
	 */
	public function payload(): string {
		return $this->payload;
	}//end payload()
}//end class
