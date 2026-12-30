<?php

/**
 * OpenRegister WebhookPayloadFilter
 *
 * Whether a webhook's filters let an event payload through.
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
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use OCA\OpenRegister\Db\Webhook;

/**
 * A webhook's filters map dot-notated payload keys to a value, or to a list of
 * accepted values; a payload passes when every filter matches.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-event-filtering-must-support-register-schema-and-property-level-conditions
 */
final class WebhookPayloadFilter {

	/**
	 * Why a delivery is skipped: the webhook is disabled or its filters do not match.
	 *
	 * @param Webhook $webhook Webhook configuration
	 * @param array   $payload Event payload
	 *
	 * @return string|null The log message for the skip, or null when the delivery goes ahead
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-event-filtering-must-support-register-schema-and-property-level-conditions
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
	 * @param Webhook $webhook Webhook configuration
	 * @param array $payload Event payload
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-event-filtering-must-support-register-schema-and-property-level-conditions
	 */
	public function passes(Webhook $webhook, array $payload): bool {
		$filters = $webhook->getFiltersArray();

		if (empty($filters) === true) {
			return true;
		}

		foreach ($filters as $key => $value) {
			// Support dot notation for nested keys.
			$actualValue = self::nestedValue(array: $payload, key: $key);
			if (self::matches(expected: $value, actual: $actualValue) === false) {
				return false;
			}
		}

		return true;
	}//end passes()

	/**
	 * Whether one payload value satisfies one filter value.
	 *
	 * @param mixed $expected The filter value; a list means "one of these" (loose comparison).
	 * @param mixed $actual   The payload value.
	 *
	 * @return bool
	 */
	private static function matches(mixed $expected, mixed $actual): bool {
		// If filter value is array, check if actual value is in array.
		if (is_array($expected) === true) {
			return in_array($actual, $expected);
		}

		return $actual === $expected;
	}//end matches()

	/**
	 * Get nested value from array using dot notation
	 *
	 * @param array $array Array to search
	 * @param string $key Dot-notated key
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	private static function nestedValue(array $array, string $key): mixed {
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
