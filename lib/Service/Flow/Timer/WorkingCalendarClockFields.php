<?php

/**
 * The opening time, zone and working weekdays of a working calendar, validated.
 *
 * Split out of WorkingCalendarDefinition so the definition keeps the order of
 * validation and this class owns the three clock-shaped fields.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use DateTimeZone;
use OCA\OpenRegister\Exception\FlowTimerValidationException;

/**
 * Validates the clock-shaped fields of one stored working calendar.
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
 */
final class WorkingCalendarClockFields {

	/**
	 * Hold the calendar's name and its raw declaration.
	 *
	 * @param string               $slug The calendar's name.
	 * @param array<string, mixed> $raw  The `working-calendar` object data.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function __construct(
		private readonly string $slug,
		private readonly array $raw,
	) {
	}//end __construct()

	/**
	 * Whether the declaration states a timezone of its own.
	 *
	 * @return boolean True when a timezone is declared.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function declaresTimezone(): bool {
		return self::isBlank(value: ($this->raw['timezone'] ?? null)) === false;
	}//end declaresTimezone()

	/**
	 * Validate the opening time, defaulting to 09:00.
	 *
	 * `HH:MM`, refused rather than coerced: a calendar that says `9` or
	 * `9am` and is silently read as midnight would move every elapsed
	 * business hour on the instance by nine hours, and nothing on screen
	 * would say why.
	 *
	 * @return integer Minutes past midnight.
	 *
	 * @throws FlowTimerValidationException On a malformed time.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function validDayStart(): int {
		$value = ($this->raw['dayStartsAt'] ?? null);
		if (self::isBlank(value: $value) === true) {
			// 09:00. The default is stated rather than derived, because every
			// derivation of it (midnight, noon minus half the day) is a
			// different number and none of them is what an office does.
			return (9 * 60);
		}

		$parts = self::clockParts(value: $value);
		if ($parts === null) {
			throw new FlowTimerValidationException(
				message: sprintf("Working calendar '%s' declares dayStartsAt '%s'; it must be HH:MM in 24-hour form.", $this->slug, self::shown(value: $value))
			);
		}

		return (((int)$parts[1] * 60) + (int)$parts[2]);
	}//end validDayStart()

	/**
	 * Validate the zone, defaulting to UTC.
	 *
	 * REFUSED RATHER THAN COERCED, and UTC rather than the server's. A zone
	 * PHP cannot resolve would otherwise fall back to `date_default_timezone`,
	 * which is whatever the instance happens to be set to, so the same
	 * calendar would count different days on two servers and neither would
	 * report anything. UTC as the default is the one answer that is the same
	 * everywhere, and an organisation that needs another says so.
	 *
	 * @return string The zone name.
	 *
	 * @throws FlowTimerValidationException On a zone that does not resolve.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function validTimezone(): string {
		$value = ($this->raw['timezone'] ?? null);
		if (self::isBlank(value: $value) === true) {
			return 'UTC';
		}

		if (is_string($value) === false) {
			throw new FlowTimerValidationException(message: sprintf("Working calendar '%s' declares a timezone that is not a string.", $this->slug));
		}

		return $this->knownZone(zone: trim($value));
	}//end validTimezone()

	/**
	 * A zone name that PHP resolves.
	 *
	 * @param string $zone The trimmed zone name.
	 *
	 * @return string The same zone name.
	 *
	 * @throws FlowTimerValidationException On a zone that does not resolve.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	private function knownZone(string $zone): string {
		if (in_array($zone, DateTimeZone::listIdentifiers(), true) === false) {
			throw new FlowTimerValidationException(
				message: sprintf("Working calendar '%s' declares timezone '%s', which is not an IANA zone name.", $this->slug, $zone)
			);
		}

		return $zone;
	}//end knownZone()

	/**
	 * The working weekdays a calendar declares, as ISO numbers.
	 *
	 * @return array<int, int> The weekdays, ISO 1..7, without duplicates.
	 *
	 * @throws FlowTimerValidationException When the list is empty or holds a day outside 1..7.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function validWeekdays(): array {
		$value = ($this->raw['workingWeekdays'] ?? null);
		if (is_array($value) === false || $value === []) {
			throw new FlowTimerValidationException(
				message: sprintf("Working calendar '%s' must declare its workingWeekdays (ISO 1..7).", $this->slug)
			);
		}

		$weekdays = array_map(fn (mixed $weekday): int => $this->validWeekday(weekday: $weekday), $value);

		return array_values(array_unique($weekdays));
	}//end validWeekdays()

	/**
	 * One declared working weekday.
	 *
	 * @param mixed $weekday The declared value.
	 *
	 * @return integer The ISO weekday.
	 *
	 * @throws FlowTimerValidationException When it is not an integer 1..7.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	private function validWeekday(mixed $weekday): int {
		if (is_int($weekday) === false || $weekday < 1 || $weekday > 7) {
			throw new FlowTimerValidationException(
				message: sprintf("Working calendar '%s' has an invalid weekday '%s'; use ISO 1..7.", $this->slug, var_export($weekday, true))
			);
		}

		return $weekday;
	}//end validWeekday()



	/**
	 * Whether a declared value is absent: null or a blank string.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return boolean True when absent.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	private static function isBlank(mixed $value): bool {
		return $value === null || (is_string($value) === true && trim($value) === '');
	}//end isBlank()


	/**
	 * The hour and minute of an `HH:MM` 24-hour time.
	 *
	 * @param mixed $value The declared time.
	 *
	 * @return array<int, string>|null The regex groups, or null when malformed.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	private static function clockParts(mixed $value): ?array {
		if (is_string($value) === false || preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/', trim($value), $parts) !== 1) {
			return null;
		}

		return $parts;
	}//end clockParts()

	/**
	 * A declared value as it is shown in a refusal.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return string The scalar as a string, otherwise its type.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	private static function shown(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return gettype($value);
	}//end shown()
}//end class
