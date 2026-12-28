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
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatterInterface;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface;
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
	 * @param WebhookMapperInterface                  $webhooks    The webhook store.
	 * @param Closure(WebhookDelivery): bool          $deliver     Delivers one webhook synchronously; true when it succeeded.
	 * @param LoggerInterface                         $logger      Logger.
	 * @param CloudEventFormatterInterface|null       $cloudEvents Formats the request as a CloudEvent, when available.
	 * @param WebhookInterceptionCacheInterface|null  $cache       Caches whether an event type has interception webhooks.
	 */
	public function __construct(
		private readonly WebhookMapperInterface $webhooks,
		private readonly Closure $deliver,
		private readonly LoggerInterface $logger,
		private readonly ?CloudEventFormatterInterface $cloudEvents = null,
		private readonly ?WebhookInterceptionCacheInterface $cache = null,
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
		if ($this->hasInterceptionWebhooks(eventType: $eventType) === false) {
			return $request->getParams();
		}

		// Find webhooks configured for this event type (organisation-filtered).
		$webhooks = $this->findWebhooksForInterception(eventType: $eventType);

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
	 * Find webhooks configured for request interception
	 *
	 * Finds webhooks that are configured for request interception and match
	 * the specified event type.
	 *
	 * @param string $eventType Event type (e.g., 'object.creating')
	 *
	 * @return array List of matching webhooks
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Webhook>
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Multiple webhook filtering conditions
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Multiple filter matching paths
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
	 */
	private function findWebhooksForInterception(string $eventType): array {
		// Get all enabled webhooks (organisation-filtered).
		$allWebhooks = $this->webhooks->findEnabled();

		// Filter webhooks that match this event type and are configured for interception.
		$matchingWebhooks = [];

		foreach ($allWebhooks as $webhook) {
			if ($this->matchesInterception(webhook: $webhook, eventType: $eventType) === true) {
				$matchingWebhooks[] = $webhook;
			}
		}

		return $matchingWebhooks;
	}//end findWebhooksForInterception()

	/**
	 * Check whether a webhook intercepts requests for an event type
	 *
	 * A webhook intercepts when its configuration opts into interception AND
	 * it either listens to all events or matches the given event type.
	 *
	 * @param Webhook $webhook Webhook to check
	 * @param string $eventType Event type (e.g., 'object.creating')
	 *
	 * @return bool True when the webhook intercepts requests for the event type
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#request-interception-must-support-pre-event-webhooks
	 */
	private function matchesInterception(Webhook $webhook, string $eventType): bool {
		$config = $webhook->getConfigurationArray();

		// Check if webhook is configured for request interception. An owned
		// webhook never intercepts: blocking writes stays an administrator's.
		if (($config['interceptRequests'] ?? false) !== true || trim((string)$webhook->getOwner()) !== '') {
			return false;
		}

		// Check if webhook listens to this event type (empty events = all events).
		$events = $webhook->getEventsArray();
		if (empty($events) === false) {
			$eventClass = $this->eventTypeToEventClass(eventType: $eventType);
			if ($webhook->matchesEvent($eventClass) === false) {
				return false;
			}
		}

		return true;
	}//end matchesInterception()

	/**
	 * Determine whether ANY interception webhook exists for an event type
	 *
	 * Answers the question globally (tenant-agnostic) and caches the boolean
	 * in the distributed cache so the common zero-webhook case skips the
	 * table scan on every object write. A global "true" is a superset check:
	 * the caller still runs the organisation-filtered lookup to select the
	 * webhooks that actually apply. A per-organisation flag is deliberately
	 * NOT cached — one tenant's "false" must never disable another tenant's
	 * interception hooks. Cache entries are invalidated on webhook CRUD (see
	 * WebhookMapper) and expire via TTL as a safety net.
	 *
	 * @param string $eventType Event type (e.g., 'object.creating')
	 *
	 * @return bool True when at least one enabled interception webhook exists for the event type
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#request-interception-must-support-pre-event-webhooks
	 */
	private function hasInterceptionWebhooks(string $eventType): bool {
		$cached = $this->cache?->get(eventType: $eventType);
		if ($cached !== null) {
			return $cached;
		}

		// Cache miss (or no cache backend): compute the flag from a
		// tenant-agnostic scan so the cached answer is valid for every
		// organisation.
		$hasWebhooks = false;
		foreach ($this->webhooks->findEnabledForInterceptionScan() as $webhook) {
			if ($this->matchesInterception(webhook: $webhook, eventType: $eventType) === true) {
				$hasWebhooks = true;
				break;
			}
		}

		$this->cache?->set(eventType: $eventType, hasWebhooks: $hasWebhooks);

		return $hasWebhooks;
	}//end hasInterceptionWebhooks()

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

	/**
	 * Convert event type to event class name
	 *
	 * Converts a dot-notation event type to the corresponding event class name.
	 *
	 * @param string $eventType Event type (e.g., 'object.creating')
	 *
	 * @return string Event class name (e.g., 'OCA\OpenRegister\Event\ObjectCreatingEvent')
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	private function eventTypeToEventClass(string $eventType): string {
		// Convert event type to event class name.
		// Example: 'object.creating' -> 'OCA\OpenRegister\Event\ObjectCreatingEvent'.
		$parts = explode('.', $eventType);
		$entity = ucfirst($parts[0]);
		$action = ucfirst($parts[1] ?? 'created');

		return 'OCA\\OpenRegister\\Event\\' . $entity . $action . 'Event';
	}//end eventTypeToEventClass()
}//end class
