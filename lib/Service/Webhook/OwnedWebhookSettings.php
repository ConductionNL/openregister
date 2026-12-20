<?php

/**
 * OpenRegister OwnedWebhookSettings
 *
 * The events and configuration a webhook owned by a person may carry (webhooks-for-owners, D-4).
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
 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use OCA\OpenRegister\Service\OwnedWebhookView;

/**
 * Refuses an owned webhook's events outside the object events, and its administrator-only configuration keys.
 *
 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
 */
final class OwnedWebhookSettings {

	/**
	 * The configuration keys that stay an administrator's.
	 *
	 * @var array<int, string>
	 */
	private const ADMIN_ONLY_CONFIGURATION = ['interceptRequests', 'allowPrivateTargets'];

	/**
	 * The refusal of the event list, or null.
	 *
	 * @param mixed $events The `events` field, decoded.
	 *
	 * @return array{field: string, message: string}|null
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
	 */
	public function eventsRefusal(mixed $events): ?array {
		if (is_array($events) === false || $events === []) {
			return $this->refuse(field: 'events', message: 'an owned webhook must name one or more of the object created, updated and deleted events');
		}

		if ($this->onlyObjectEvents(events: $events) === false) {
			return $this->refuse(field: 'events', message: 'an owned webhook may only subscribe to the object created, updated and deleted events');
		}

		return null;
	}//end eventsRefusal()

	/**
	 * Whether every event is one of the object events an owner may subscribe to.
	 *
	 * @param array<mixed> $events The events.
	 *
	 * @return bool
	 */
	private function onlyObjectEvents(array $events): bool {
		foreach ($events as $event) {
			if (is_string($event) === false || in_array($event, OwnedWebhookView::EVENTS, true) === false) {
				return false;
			}
		}

		return true;
	}//end onlyObjectEvents()

	/**
	 * The refusal of an administrator-only configuration key, or null.
	 *
	 * @param mixed $configuration The `configuration` field, decoded.
	 *
	 * @return array{field: string, message: string}|null
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
	 */
	public function configurationRefusal(mixed $configuration): ?array {
		if ($configuration === null || $configuration === '') {
			return null;
		}

		if (is_array($configuration) === false) {
			return $this->refuse(field: 'configuration', message: 'configuration must be an object');
		}

		return $this->adminOnlyRefusal(configuration: $configuration);
	}//end configurationRefusal()

	/**
	 * The refusal of the first administrator-only key the configuration sets, or null.
	 *
	 * @param array<mixed> $configuration The decoded configuration.
	 *
	 * @return array{field: string, message: string}|null
	 */
	private function adminOnlyRefusal(array $configuration): ?array {
		foreach (self::ADMIN_ONLY_CONFIGURATION as $key) {
			$value = $configuration[$key] ?? null;
			if ($value !== null && $value !== false) {
				return $this->refuse(field: 'configuration.' . $key, message: 'an owned webhook may not set ' . $key);
			}
		}

		return null;
	}//end adminOnlyRefusal()

	/**
	 * A refusal naming its field.
	 *
	 * @param string $field   The field.
	 * @param string $message Why.
	 *
	 * @return array{field: string, message: string}
	 */
	private function refuse(string $field, string $message): array {
		return ['field' => $field, 'message' => $field . ': ' . $message];
	}//end refuse()
}//end class
