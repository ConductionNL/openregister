<?php

/**
 * RequestedExpiry: the expiry a caller asks for in `@self.expires`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Retention
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Retention;

use DateTime;
use OCA\OpenRegister\Exception\ValidationException;

/**
 * Reads `@self.expires`: empty clears the expiry, an ISO 8601 date sets it, anything else is refused.
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */
final class RequestedExpiry {
	/**
	 * The expiry a caller asked for: null for an empty value, else the date it names.
	 *
	 * @param mixed $requested The value of `@self.expires`.
	 *
	 * @return DateTime|null The expiry, or null to clear it.
	 *
	 * @throws ValidationException When the value is not a date.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function of(mixed $requested): ?DateTime {
		if ($requested === null || $requested === '') {
			return null;
		}

		$parsed = $this->parsedDate(value: $requested);
		if ($parsed === false) {
			throw new ValidationException(message: '@self.expires must be a date and time, for example 2026-12-31T00:00:00+00:00.');
		}

		return DateTime::createFromInterface($parsed);
	}//end of()

	/**
	 * A value read as an ISO 8601 date, or false when it does not read as one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTime|false The date, or false.
	 */
	private function parsedDate(mixed $value): DateTime|false {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', trim($value)) !== 1) {
			return false;
		}

		return date_create(trim($value));
	}//end parsedDate()
}//end class
