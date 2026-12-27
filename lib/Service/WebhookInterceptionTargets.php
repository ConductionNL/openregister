<?php

/**
 * WebhookInterceptionTargets: which webhooks intercept a request.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface;

/**
 * Selects the webhooks that intercept a request for an event type, and answers
 * from a tenant-agnostic cached flag whether any exist at all.
 *
 * Split out of WebhookService, which delivers to the webhooks this selects.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#request-interception-must-support-pre-event-webhooks
 */
final class WebhookInterceptionTargets {
	/**
	 * Constructor.
	 *
	 * @param WebhookMapperInterface                 $webhookMapper     Reads the enabled webhooks.
	 * @param WebhookInterceptionCacheInterface|null $interceptionCache Caches whether any interception webhook exists.
	 */
	public function __construct(
		private readonly WebhookMapperInterface $webhookMapper,
		private readonly ?WebhookInterceptionCacheInterface $interceptionCache = null,
	) {
	}//end __construct()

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
	public function find(string $eventType): array {
		// Get all enabled webhooks (organisation-filtered).
		$allWebhooks = $this->webhookMapper->findEnabled();

		// Filter webhooks that match this event type and are configured for interception.
		$matchingWebhooks = [];

		foreach ($allWebhooks as $webhook) {
			if ($this->matchesInterception(webhook: $webhook, eventType: $eventType) === true) {
				$matchingWebhooks[] = $webhook;
			}
		}

		return $matchingWebhooks;
	}//end find()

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
	public function any(string $eventType): bool {
		$cached = $this->interceptionCache?->get(eventType: $eventType);
		if ($cached !== null) {
			return $cached;
		}

		// Cache miss (or no cache backend): compute the flag from a
		// tenant-agnostic scan so the cached answer is valid for every
		// organisation.
		$hasWebhooks = false;
		foreach ($this->webhookMapper->findEnabledForInterceptionScan() as $webhook) {
			if ($this->matchesInterception(webhook: $webhook, eventType: $eventType) === true) {
				$hasWebhooks = true;
				break;
			}
		}

		$this->interceptionCache?->set(eventType: $eventType, hasWebhooks: $hasWebhooks);

		return $hasWebhooks;
	}//end any()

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
	public function processesResponse(Webhook $webhook): bool {
		$config = $webhook->getConfigurationArray();

		// Process response if configured to do so and not async.
		return ($config['processResponse'] ?? false) === true
			&& ($config['async'] ?? false) === false;
	}//end processesResponse()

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
