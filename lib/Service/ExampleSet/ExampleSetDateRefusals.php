<?php

/**
 * OpenRegister Example Set Date Refusals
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
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use DateTimeImmutable;
use Throwable;

/**
 * Why a declared date cannot be used: not a date, or (for an end) before the install day.
 *
 * ExampleSetEngineRows::dateRefusal() builds it with new and asks the start or the end rule.
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */
final class ExampleSetDateRefusals {

	/**
	 * Constructor.
	 *
	 * @param mixed $today The install day, or null.
	 */
	public function __construct(
		private readonly mixed $today,
	) {
	}//end __construct()

	/**
	 * Why a start date cannot be used, or '': it is not a date.
	 *
	 * @param string $field The field name.
	 * @param mixed  $value The filled value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function startRefusal(string $field, mixed $value): string {
		if ($this->momentOf(value: $value) === null) {
			return $this->notADate(field: $field, value: $value);
		}

		return '';
	}//end startRefusal()

	/**
	 * Why an end date cannot be used, or '': not a date, or before the install day.
	 *
	 * @param string $field The field name.
	 * @param mixed  $value The filled value.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function endRefusal(string $field, mixed $value): string {
		$moment = $this->momentOf(value: $value);
		if ($moment === null) {
			return $this->notADate(field: $field, value: $value);
		}

		if ($this->beforeDay(moment: $moment, today: $this->today) === true) {
			return $field.' "'.$value.'" lies before the install day';
		}

		return '';
	}//end endRefusal()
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
