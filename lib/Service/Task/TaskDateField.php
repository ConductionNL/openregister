<?php

/**
 * A task date field read off boundary data.
 *
 * A DateTime passes, an ISO string parses, anything else is refused by field name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-due-at-advises-expires-at-enforces
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use DateTime;
use OCA\OpenRegister\Exception\TaskValidationException;
use Throwable;

/**
 * Parses one date field of a task's boundary data.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-due-at-advises-expires-at-enforces
 */
class TaskDateField {

	/**
	 * Parse a date field: DateTime passes, ISO strings parse, junk refuses.
	 *
	 * @param mixed  $value The incoming value.
	 * @param string $field The field name, for the refusal message.
	 *
	 * @return DateTime|null The parsed date, or null for absent.
	 *
	 * @throws TaskValidationException When present but unparsable.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-due-at-advises-expires-at-enforces
	 */
	public function parse(mixed $value, string $field): ?DateTime {
		if ($value === null || $value === '') {
			return null;
		}

		$date = $this->dateOf(value: $value);
		if ($date === null) {
			throw new TaskValidationException(
				message: sprintf("Field '%s' does not parse as a date.", $field)
			);
		}

		return $date;
	}//end parse()

	/**
	 * A given DateTime, or a string parsed as one; null when neither.
	 *
	 * @param mixed $value The raw value, not null or empty.
	 *
	 * @return DateTime|null The date, or null when it does not parse.
	 */
	private function dateOf(mixed $value): ?DateTime {
		if ($value instanceof DateTime === true) {
			return $value;
		}

		if (is_string($value) === false) {
			return null;
		}

		try {
			return new DateTime($value);
		} catch (Throwable) {
			return null;
		}
	}//end dateOf()
}//end class
