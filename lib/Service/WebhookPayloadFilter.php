<?php

/**
 * WebhookPayloadFilter: whether an event payload passes a webhook's filters.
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

/**
 * Matches an event payload against a webhook's filters: every filter key, in dot
 * notation, must hold the filter value, or one of the values when it is a list.
 *
 * Split out of WebhookService, which skips a delivery whose payload does not pass.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookPayloadFilter {
	/**
	 * Check if payload passes webhook filters
	 *
	 * @param Webhook $webhook Webhook configuration
	 * @param array $payload Event payload
	 *
	 * @return bool
	 */
	public function passes(Webhook $webhook, array $payload): bool {
		$filters = $webhook->getFiltersArray();

		if (empty($filters) === true) {
			return true;
		}

		foreach ($filters as $key => $value) {
			// Support dot notation for nested keys.
			$actualValue = $this->getNestedValue(array: $payload, key: $key);
			if ($this->filterMatches(expected: $value, actual: $actualValue) === false) {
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
	 * @param array $array Array to search
	 * @param string $key Dot-notated key
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	private function getNestedValue(array $array, string $key) {
		$keys = explode('.', $key);

		foreach ($keys as $k) {
			if (isset($array[$k]) === false) {
				return null;
			}

			$array = $array[$k];
		}

		return $array;
	}//end getNestedValue()
}//end class
