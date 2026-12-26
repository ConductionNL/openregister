<?php

/**
 * OpenRegister Example Set Date Refusal
 *
 * Why a date field of an example set row cannot be used.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use DateTimeImmutable;
use Throwable;

/**
 * Checks a date field of a row against the install day.
 */
final class ExampleSetDateRefusal {

	/**
	 * Why a date field cannot be used, or '': not a date, or (for an end) before the install day.
	 *
	 * @param string               $field   The field name.
	 * @param mixed                $value   The filled value.
	 * @param array<string, mixed> $context The context; `today` is the install day.
	 * @param bool                 $isEnd   Whether the date is an end, which may not lie before the install day.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) An end and a start differ in one rule only; both callers name it.
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function of(string $field, mixed $value, array $context, bool $isEnd): string {
		$moment = $this->momentOf(value: $value);
		if ($moment === null) {
			return $this->notADate(field: $field, value: $value);
		}

		if ($isEnd === true && $this->beforeDay(moment: $moment, today: ($context['today'] ?? null)) === true) {
			return $field.' "'.$value.'" lies before the install day';
		}

		return '';
	}//end of()

	/**
	 * The moment a declared date names, or null when it names none.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function momentOf(mixed $value): ?DateTimeImmutable {
		if ($this->isBlank(value: $value) === true) {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable) {
			return null;
		}
	}//end momentOf()

	/**
	 * The refusal for a value that is not a date: blank, or not parseable.
	 *
	 * @param string $field The field.
	 * @param mixed  $value The declared value.
	 *
	 * @return string
	 */
	private function notADate(string $field, mixed $value): string {
		if ($this->isBlank(value: $value) === true) {
			return $field.' is not a date';
		}

		return $field.' "'.$value.'" is not a date';
	}//end notADate()

	/**
	 * Whether a filled value is no text, or only blanks.
	 *
	 * @param mixed $value The filled value.
	 *
	 * @return bool
	 */
	private function isBlank(mixed $value): bool {
		return is_string($value) === false || trim($value) === '';
	}//end isBlank()

	/**
	 * Whether a moment lies on a day before the install day, in the install day's zone; false without an install day.
	 *
	 * @param DateTimeImmutable $moment The moment.
	 * @param mixed             $today  The install day, or null.
	 *
	 * @return bool
	 */
	private function beforeDay(DateTimeImmutable $moment, mixed $today): bool {
		return $today instanceof DateTimeImmutable === true
			&& $moment->setTimezone($today->getTimezone())->format('Y-m-d') < $today->format('Y-m-d');
	}//end beforeDay()

}//end class
