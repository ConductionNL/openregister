<?php

/**
 * OpenRegister Webhook Filter
 *
 * Whether a webhook's filters and enabled flag let an event through.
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
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Webhook;

/**
 * Matches an event payload against a webhook's filters (split out of WebhookService).
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookFilter {

	/**
	 * Why a delivery of this payload is skipped, or null to deliver it.
	 *
	 * @param Webhook              $webhook The webhook.
	 * @param array<string, mixed> $payload The event payload.
	 *
	 * @return string|null The log message of the skip; null when the delivery goes ahead.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function skipReason(Webhook $webhook, array $payload): ?string {
		if ($webhook->getEnabled() === false) {
			return '[WebhookService] Webhook is disabled, skipping delivery';
		}

		if ($this->passes(webhook: $webhook, payload: $payload) === false) {
			return '[WebhookService] Webhook filters did not match, skipping delivery';
		}

		return null;
	}//end skipReason()

	/**
	 * Check if payload passes webhook filters
	 *
	 * @param Webhook $webhook Webhook
	 * @param array   $payload Payload data
	 *
	 * @return bool True when every filter matches (or there are none).
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function passes(Webhook $webhook, array $payload): bool {
		$filters = $webhook->getFiltersArray();

		if (empty($filters) === true) {
			return true;
		}

		foreach ($filters as $key => $value) {
			// Support dot notation for nested keys.
			$actualValue = $this->nestedValue(array: $payload, key: $key);
			if ($this->filterMatches(expected: $value, actual: $actualValue) === false) {
				return false;
			}
		}

		return true;
	}//end passes()

	/**
	 * Whether one filter value matches the payload's value: membership for an array, identity otherwise.
	 *
	 * @param mixed $expected The filter value.
	 * @param mixed $actual   The payload value at the filter's key.
	 *
	 * @return bool True when it matches.
	 */
	private function filterMatches(mixed $expected, mixed $actual): bool {
		// If filter value is array, check if actual value is in array.
		if (is_array($expected) === true) {
			return in_array($actual, $expected);
		}

		return $actual === $expected;
	}//end filterMatches()

	/**
	 * Get nested value from array using dot notation
	 *
	 * @param array  $array Array
	 * @param string $key   Key (supports dot notation)
	 *
	 * @return mixed The value, or null when a key on the path is missing.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function nestedValue(array $array, string $key): mixed {
		$keys = explode('.', $key);

		foreach ($keys as $k) {
			if (isset($array[$k]) === false) {
				return null;
			}

			$array = $array[$k];
		}

		return $array;
	}//end nestedValue()
}//end class
