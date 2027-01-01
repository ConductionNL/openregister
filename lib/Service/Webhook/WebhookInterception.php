<?php

/**
 * OpenRegister WebhookInterception
 *
 * Request interception: before-event webhooks that see a request before the object write.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use Closure;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatterInterface;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookEvent;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Finds the webhooks that intercept an event type and delivers the request to each of them.
 *
 * WebhookService builds it and hands it its own delivery, so an interception
 * delivery goes through the same guards, breakers and logging as any other.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
 */
final class WebhookInterception {

	/**
	 * Connect + total timeout for request-interception deliveries, in seconds.
	 *
	 * Interception is request-blocking BY DESIGN: the object write waits for
	 * the hook's answer. A hook that cannot respond within 2 seconds must not
	 * gate writes — with the client default of 30s total / 10s connect, one
	 * slow endpoint stalled every object create for up to 30 seconds. This cap
	 * applies ONLY to the synchronous interception path; post-save deliveries
	 * run async via WebhookDeliveryJob and keep the per-webhook timeout.
	 *
	 * @var integer
	 */
	private const INTERCEPTION_TIMEOUT_SECONDS = 2;

	/**
	 * Constructor.
	 *
	 * @param WebhookInterceptionMatcher              $matcher     Selects the webhooks that intercept an event type.
	 * @param Closure(WebhookDelivery): bool          $deliver     Delivers one webhook synchronously; true when it succeeded.
	 * @param LoggerInterface                         $logger      Logger.
	 * @param CloudEventFormatterInterface|null       $cloudEvents Formats the request as a CloudEvent, when available.
	 */
	public function __construct(
		private readonly WebhookInterceptionMatcher $matcher,
		private readonly Closure $deliver,
		private readonly LoggerInterface $logger,
		private readonly ?CloudEventFormatterInterface $cloudEvents = null,
	) {
	}//end __construct()

	/**
	 * Intercept request and send to webhooks
	 *
	 * Finds webhooks configured for "before" events matching this request,
	 * sends CloudEvent-formatted payloads, and optionally processes responses
	 * to modify the request.
	 *
	 * This enables pre-request webhook notifications and request modification
	 * based on webhook responses.
	 *
	 * @param IRequest $request The HTTP request
	 * @param string $eventType The event type (e.g., 'object.creating')
	 *
	 * @return array Modified request data or original request data
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#request-interception-must-support-pre-event-webhooks
	 *   (finds before-event webhooks for the event type, formats the request as a CloudEvent, delivers to each,
	 *   and continues past per-webhook failures, returning the request data)
	 */
	public function interceptRequest(IRequest $request, string $eventType): array {
		// Fast path: a cached (or freshly computed) tenant-agnostic flag tells
		// us whether ANY interception webhook exists for this event type. On
		// installs without interception webhooks — the common case — this
		// avoids the webhook table scan on every object write.
		if ($this->matcher->any(eventType: $eventType) === false) {
			return $request->getParams();
		}

		// Find webhooks configured for this event type (organisation-filtered).
		$webhooks = $this->matcher->find(eventType: $eventType);

		if (empty($webhooks) === true) {
			// No webhooks configured for this organisation, return original request data.
			return $request->getParams();
		}

		$event = $this->interceptionEvent(request: $request, eventType: $eventType);

		// Get original request data.
		$requestData = $request->getParams();

		// Process each webhook; one failing does not stop the others.
		foreach ($webhooks as $webhook) {
			$this->interceptWith(webhook: $webhook, event: $event);
		}

		return $requestData;
	}//end interceptRequest()

	/**
	 * The event an interception webhook receives: the request as a CloudEvent, in the standard webhook payload.
	 *
	 * @param IRequest $request   The HTTP request
	 * @param string   $eventType The event type (e.g., 'object.creating')
	 *
	 * @return WebhookEvent The event.
	 */
	private function interceptionEvent(IRequest $request, string $eventType): WebhookEvent {
		// Format request as CloudEvent if formatter is available.
		// Default to basic request data, override with CloudEvent format if formatter available.
		$cloudEvent = [
			'type' => $eventType,
			'method' => $request->getMethod(),
			'path' => $request->getPathInfo(),
			'body' => $request->getParams(),
		];
		if ($this->cloudEvents !== null) {
			$cloudEvent = $this->cloudEvents->formatRequestAsCloudEvent(
				request: $request,
				eventType: $eventType
			);
		}

		// Convert CloudEvent to standard webhook payload format.
		return new WebhookEvent(name: $eventType, payload: ['objectType' => 'request', 'action' => $eventType, 'cloudEvent' => $cloudEvent]);
	}//end interceptionEvent()

	/**
	 * Deliver the interception event to one webhook, logging a failure instead of throwing it.
	 *
	 * @param Webhook      $webhook The webhook.
	 * @param WebhookEvent $event   The interception event.
	 *
	 * @return void
	 */
	private function interceptWith(Webhook $webhook, WebhookEvent $event): void {
		try {
			// Interception blocks the object write, so the delivery timeout is capped hard — see INTERCEPTION_TIMEOUT_SECONDS.
			$success = ($this->deliver)(
				new WebhookDelivery(webhook: $webhook, event: $event, timeoutCapSeconds: self::INTERCEPTION_TIMEOUT_SECONDS)
			);
			if ($success === true && $this->shouldProcessResponse(webhook: $webhook) === true) {
				$this->logResponseProcessingPending(webhook: $webhook, eventType: $event->name);
			}
		} catch (\Exception $e) {
			// Log failure but continue processing other webhooks.
			$this->logger->error(
				message: '[WebhookService] Failed to deliver webhook during request interception',
				context: $this->interceptionLogContext(webhook: $webhook, eventType: $event->name) + ['error' => $e->getMessage()]
			);
		}
	}//end interceptWith()

	/**
	 * Note that a delivered webhook wants its response processed, which is not implemented yet.
	 *
	 * Note: This is currently limited as we're using fire-and-forget delivery.
	 * TODO: Implement response handling if needed.
	 *
	 * @param Webhook $webhook   The webhook.
	 * @param string  $eventType The event type.
	 *
	 * @return void
	 */
	private function logResponseProcessingPending(Webhook $webhook, string $eventType): void {
		$this->logger->info(
			message: '[WebhookService] Webhook delivery successful but response processing not yet implemented',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'webhook_id' => $webhook->getId(),
				'event_type' => $eventType,
			]
		);
	}//end logResponseProcessingPending()

	/**
	 * The log context naming the webhook and event of a failed interception.
	 *
	 * @param Webhook $webhook   The webhook.
	 * @param string  $eventType The event type.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function interceptionLogContext(Webhook $webhook, string $eventType): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'webhook_id' => $webhook->getId(),
			'webhook_name' => $webhook->getName(),
			'event_type' => $eventType,
		];
	}//end interceptionLogContext()

	/**
	 * Check if webhook response should be processed
	 *
	 * Determines if the webhook is configured to have its response processed
	 * to modify the incoming request.
	 *
	 * @param Webhook $webhook Webhook configuration
	 *
	 * @return bool True if response should be processed
	 */
	private function shouldProcessResponse(Webhook $webhook): bool {
		$config = $webhook->getConfigurationArray();

		// Process response if configured to do so and not async.
		return ($config['processResponse'] ?? false) === true
			&& ($config['async'] ?? false) === false;
	}//end shouldProcessResponse()
}//end class
