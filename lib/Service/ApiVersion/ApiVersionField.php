<?php

/**
 * The field rules one API version declaration must meet: a digits-only
 * identifier, a known status and ISO 8601 dates.
 *
 * Kept apart from {@see ApiVersion} so the version itself holds its lifecycle
 * and what it serves, and these rules can be read and tested on their own.
 * Every rule refuses with an InvalidArgumentException that names the field,
 * which is what makes a malformed declaration fail closed at construction.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ApiVersion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ApiVersion;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Validation and normalisation of the fields of one API version declaration.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ApiVersion
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */
final class ApiVersionField {

	/**
	 * Validate a version identifier.
	 *
	 * @param string $value The candidate identifier.
	 * @param string $field The field name, for the message.
	 *
	 * @throws InvalidArgumentException When the identifier is not digits.
	 *
	 * @return string The identifier.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public static function requireIdentifier(string $value, string $field): string {
		$trimmed = trim($value);
		if (preg_match('/^[0-9]{1,3}$/', $trimmed) !== 1) {
			throw new InvalidArgumentException(
				'API version ' . $field . ' must be one to three digits, got "' . $value . '".'
			);
		}

		return $trimmed;

	}//end requireIdentifier()

	/**
	 * Validate an identifier that may be absent.
	 *
	 * @param string|null $value The candidate identifier, or null.
	 * @param string $field The field name, for the message.
	 *
	 * @throws InvalidArgumentException When a present identifier is not digits.
	 *
	 * @return string|null The identifier, or null.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public static function optionalIdentifier(?string $value, string $field): ?string {
		if ($value === null) {
			return null;
		}

		return self::requireIdentifier(value: $value, field: $field);

	}//end optionalIdentifier()

	/**
	 * Validate a status.
	 *
	 * @param string $value The candidate status.
	 *
	 * @throws InvalidArgumentException When the status is not one of STATUSES.
	 *
	 * @return string The status.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public static function requireStatus(string $value): string {
		$trimmed = strtolower(trim($value));
		if (in_array($trimmed, ApiVersion::STATUSES, true) === false) {
			throw new InvalidArgumentException(
				'API version status must be one of ' . implode(', ', ApiVersion::STATUSES) . ', got "' . $value . '".'
			);
		}

		return $trimmed;

	}//end requireStatus()

	/**
	 * Validate and normalise a date.
	 *
	 * @param string|null $value The candidate date.
	 * @param string $field The field name, for the message.
	 *
	 * @throws InvalidArgumentException When the value is not an ISO 8601 date.
	 *
	 * @return string|null The `Y-m-d` date, or null.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public static function normaliseDate(string|null $value, string $field): string|null {
		if ($value === null || trim($value) === '') {
			return null;
		}

		$trimmed = trim($value);
		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', substr($trimmed, 0, 10), new DateTimeZone('UTC'));
		if ($parsed === false || $parsed->format('Y-m-d') !== substr($trimmed, 0, 10)) {
			throw new InvalidArgumentException(
				'API version ' . $field . ' must be an ISO 8601 date, got "' . $value . '".'
			);
		}

		return $parsed->format('Y-m-d');

	}//end normaliseDate()
}//end class
