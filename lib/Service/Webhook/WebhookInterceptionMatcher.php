<?php

/**
 * OpenRegister WebhookInterceptionMatcher
 *
 * Which webhooks intercept a request for an event type.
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
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface;

/**
 * Selects the webhooks that intercept a request, and answers cheaply whether any exist.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
 */
class WebhookInterceptionMatcher {

	/**
	 * Constructor
	 *
	 * @param WebhookMapperInterface                 $webhookMapper     The webhook store
	 * @param WebhookInterceptionCacheInterface|null $interceptionCache The cached "any interception webhook" flag; null computes it every time
	 *
	 * @return void
	 */
	public function __construct(
		private readonly WebhookMapperInterface $webhookMapper,
		private readonly ?WebhookInterceptionCacheInterface $interceptionCache = null,
	) {
	}//end __construct()

	/**
	 * The enabled webhooks of the current organisation that intercept requests for an event type.
	 *
	 * @param string $eventType Event type (e.g., 'object.creating')
	 *
	 * @return list<Webhook> The matching webhooks
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
	 */
	public function find(string $eventType): array {
		$matchingWebhooks = [];
		foreach ($this->webhookMapper->findEnabled() as $webhook) {
			if ($this->matches(webhook: $webhook, eventType: $eventType) === true) {
				$matchingWebhooks[] = $webhook;
			}
		}

		return $matchingWebhooks;
	}//end find()

	/**
	 * Whether ANY interception webhook exists for an event type, across all organisations
	 *
	 * The boolean is cached so the common zero-webhook case skips the table
	 * scan on every object write. A global "true" is a superset check: the
	 * caller still runs find() to select the webhooks that apply to the
	 * organisation. A per-organisation flag is deliberately NOT cached: one
	 * tenant's "false" must never disable another tenant's interception hooks.
	 * Cache entries are invalidated on webhook CRUD (see WebhookMapper) and
	 * expire via TTL as a safety net.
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

		$hasWebhooks = false;
		foreach ($this->webhookMapper->findEnabledForInterceptionScan() as $webhook) {
			if ($this->matches(webhook: $webhook, eventType: $eventType) === true) {
				$hasWebhooks = true;
				break;
			}
		}

		$this->interceptionCache?->set(eventType: $eventType, hasWebhooks: $hasWebhooks);

		return $hasWebhooks;
	}//end any()

	/**
	 * Whether a webhook intercepts requests for an event type
	 *
	 * A webhook intercepts when its configuration opts into interception, it
	 * has no owner (blocking writes stays an administrator's), and it either
	 * listens to all events or matches the given event type.
	 *
	 * @param Webhook $webhook   Webhook to check
	 * @param string  $eventType Event type (e.g., 'object.creating')
	 *
	 * @return bool True when the webhook intercepts requests for the event type
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#request-interception-must-support-pre-event-webhooks
	 */
	public function matches(Webhook $webhook, string $eventType): bool {
		$config = $webhook->getConfigurationArray();
		if (($config['interceptRequests'] ?? false) !== true || trim((string) $webhook->getOwner()) !== '') {
			return false;
		}

		if (empty($webhook->getEventsArray()) === true) {
			return true;
		}

		return $webhook->matchesEvent($this->eventClass(eventType: $eventType));
	}//end matches()

	/**
	 * The event class name of a dot-notation event type
	 *
	 * @param string $eventType Event type (e.g., 'object.creating')
	 *
	 * @return string Event class name (e.g., 'OCA\OpenRegister\Event\ObjectCreatingEvent')
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function eventClass(string $eventType): string {
		$parts = explode('.', $eventType);
		$entity = ucfirst($parts[0]);
		$action = ucfirst($parts[1] ?? 'created');

		return 'OCA\\OpenRegister\\Event\\' . $entity . $action . 'Event';
	}//end eventClass()
}//end class
