<?php

/**
 * OpenRegister WebhookPayloadFilter
 *
 * Decides whether an event payload passes a webhook's filters.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use OCA\OpenRegister\Db\Webhook;

/**
 * A webhook's filters: every filter key (dot notation for nested keys) must hold the filter value,
 * or one of the values when the filter value is a list. A webhook without filters passes everything.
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
