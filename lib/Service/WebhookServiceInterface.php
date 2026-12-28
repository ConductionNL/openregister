<?php

/**
 * WebhookServiceInterface: what the webhook listeners, jobs and controller helpers use of WebhookService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Webhook;
use OCP\EventDispatcher\Event;
use OCP\IRequest;

/**
 * Dispatching, delivering, previewing and intercepting webhooks.
 *
 * Callers type against this interface and resolve it from the container; the
 * Integrations bindings bind it to WebhookService.
 */
interface WebhookServiceInterface {

	/**
	 * Dispatch an event to every webhook subscribed to it.
	 *
	 * @param string|Event|null $eventName         Event class name; an Event here is the release's positional `$_event`.
	 * @param array|string|null $payload           Event payload data; a string here is the release's positional `$eventName`.
	 * @param array|null        $positionalPayload The release's positional `$payload`.
	 * @param Event|null        $_event            The release's event; not read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function dispatchEvent(
		string|Event|null $eventName = null,
		array|string|null $payload = null,
		?array $positionalPayload = null,
		?Event $_event = null,
	): void;

	/**
	 * Whether any enabled webhook listens to an event.
	 *
	 * @param string $eventName The event class name.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-trigger-flow-and-rule-resolution-must-filter-at-query-time
	 */
	public function hasWebhooksFor(string $eventName): bool;

	/**
	 * Deliver one webhook request.
	 *
	 * @param WebhookDelivery $delivery The webhook, event, payload and attempt.
	 *
	 * @return boolean True when the receiver accepted it.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function deliverWebhook(WebhookDelivery $delivery): bool;

	/**
	 * The payload a webhook would send for an event, without sending it.
	 *
	 * @param Webhook      $webhook The webhook, saved or as the dialog holds it.
	 * @param WebhookEvent $event   The event name and payload.
	 *
	 * @return array{payload: array, mapped: bool}
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function previewPayload(Webhook $webhook, WebhookEvent $event): array;

	/**
	 * Send an incoming request to the webhooks that intercept it.
	 *
	 * @param IRequest $request   The incoming request.
	 * @param string   $eventType The event type the request stands for.
	 *
	 * @return array The modified request data, or the original when no webhook changed it.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#request-interception-must-support-pre-event-webhooks
	 */
	public function interceptRequest(IRequest $request, string $eventType): array;
}//end interface
