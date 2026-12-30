<?php

/**
 * Asks the apps whether one webhook delivery may be sent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/webhook-delivery-withhold/specs/webhook-payload-mapping/spec.md#requirement-an-app-can-withhold-one-webhook-delivery-before-it-is-sent
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use OCA\OpenRegister\Event\WebhookDeliveryRequestedEvent;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Dispatches WebhookDeliveryRequestedEvent for one delivery and reads the answer.
 *
 * @spec openspec/changes/webhook-delivery-withhold/specs/webhook-payload-mapping/spec.md#requirement-an-app-can-withhold-one-webhook-delivery-before-it-is-sent
 */
class WebhookDeliveryWithhold {

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $events The event dispatcher the apps listen on.
	 */
	public function __construct(
		private readonly IEventDispatcher $events,
	) {
	}//end __construct()

	/**
	 * The log message for a withheld delivery, or null when it may be sent.
	 *
	 * @param WebhookDelivery $delivery The delivery about to be sent.
	 *
	 * @return string|null The skip message naming the listener's reason, or null.
	 *
	 * @spec openspec/changes/webhook-delivery-withhold/specs/webhook-payload-mapping/spec.md#requirement-an-app-can-withhold-one-webhook-delivery-before-it-is-sent
	 */
	public function reason(WebhookDelivery $delivery): ?string {
		$request = $this->requestFor(delivery: $delivery);
		try {
			$this->events->dispatchTyped($request);
		} catch (\Throwable $exception) {
			// Fail closed: a listener that breaks may have been about to withhold, so the delivery waits.
			return '[WebhookService] Delivery withheld because a listener failed, skipping delivery: '.$exception->getMessage();
		}

		if ($request->isWithheld() === false) {
			return null;
		}

		return '[WebhookService] Delivery withheld by a listener, skipping delivery: '.$request->withheldReason();
	}//end reason()

	/**
	 * The event that asks the listeners about one delivery.
	 *
	 * @param WebhookDelivery $delivery The delivery about to be sent.
	 *
	 * @return WebhookDeliveryRequestedEvent The event, carrying the target and the payload.
	 */
	private function requestFor(WebhookDelivery $delivery): WebhookDeliveryRequestedEvent {
		$webhook = $delivery->webhook;

		return new WebhookDeliveryRequestedEvent(
			webhookId: $webhook->getId(),
			url: (string) $webhook->getUrl(),
			configuration: $webhook->getConfigurationArray(),
			eventName: $delivery->event->name,
			payload: $delivery->event->payload
		);
	}//end requestFor()
}//end class
