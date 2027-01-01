<?php

/**
 * WebhookServiceInterface: what callers outside WebhookService ask of it.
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\Webhook;
use OCP\EventDispatcher\Event;
use OCP\IRequest;

/**
 * The webhook calls the controllers, the delivery and retry jobs and the event
 * listeners make. Callers type against this, so a change inside the service
 * reaches them only through these five methods.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
interface WebhookServiceInterface {

	/**
	 * Queue one delivery job per webhook subscribed to an event.
	 *
	 * @param string|Event|null $eventName         Event class name; an Event here is the release's positional `$_event`.
	 * @param array|string|null $payload           Event payload data; a string here is the release's positional `$eventName`.
	 * @param array|null        $positionalPayload The release's positional `$payload`.
	 * @param Event|null        $_event            The release's event; not read.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When no event name or payload is given.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
	 */
	public function dispatchEvent(
		string|Event|null $eventName = null,
		array|string|null $payload = null,
		?array $positionalPayload = null,
		?Event $_event = null,
	): void;

	/**
	 * Whether at least one webhook is subscribed to an event.
	 *
	 * @param string $eventName Event class name.
	 *
	 * @return bool True when at least one webhook is subscribed.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-trigger-flow-and-rule-resolution-must-filter-at-query-time
	 */
	public function hasWebhooksFor(string $eventName): bool;

	/**
	 * Send one delivery attempt.
	 *
	 * @param WebhookDelivery $delivery The webhook, event, attempt number and optional timeout cap.
	 *
	 * @return bool Success status.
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
	 * Run the interception webhooks for a request and return the request data they leave.
	 *
	 * @param IRequest $request   The HTTP request.
	 * @param string   $eventType The event type (e.g., 'object.creating').
	 *
	 * @return array Modified request data or original request data.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
	 */
	public function interceptRequest(IRequest $request, string $eventType): array;
}//end interface
