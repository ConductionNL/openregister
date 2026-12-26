<?php

/**
 * CalendarBlackouts: the periods in which a working calendar refuses a kind of booking.
 *
 * A blackout is NOT a closure day (design D-C67-3). A closure day does not
 * count towards a term; a blackout refuses a booking in its period while every
 * term keeps running through it. So nothing here is consulted by
 * {@see WorkingCalendar::isWorkingDay()}: conflating the two would either stop
 * the clock during the zomerstop or schedule a hoorzitting in it.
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
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-calendar-declares-blackout-periods-and-its-first-week-of-the-year-req-wca-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Exception\FlowTimerValidationException;

/**
 * The validated blackout periods of one calendar.
 */
final class CalendarBlackouts {

	/**
	 * The periods, each `{name, from, to, refuses}` with inclusive Y-m-d bounds.
	 *
	 * @var array<int, array{name: string, from: string, to: string, refuses: array<int, string>}>
	 */
	private array $periods = [];

	/**
	 * Validate the declared periods.
	 *
	 * @param string $slug  The calendar slug, for messages.
	 * @param mixed  $value The declared `blackouts`, or null.
	 *
	 * @throws FlowTimerValidationException When a period is malformed.
	 */
	public function __construct(
		private readonly string $slug,
		mixed $value,
	) {
		if ($value === null) {
			return;
		}

		if (is_array($value) === false || array_is_list($value) === false) {
			throw new FlowTimerValidationException(message: sprintf("Working calendar '%s' declares blackouts that are not a list.", $this->slug));
		}

		foreach ($value as $index => $period) {
			$this->periods[] = $this->validPeriod(index: $index, period: $period);
		}
	}//end __construct()

	/**
	 * The periods as declared and validated.
	 *
	 * @return array<int, array{name: string, from: string, to: string, refuses: array<int, string>}>
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-calendar-declares-blackout-periods-and-its-first-week-of-the-year-req-wca-007
	 */
	public function all(): array {
		return $this->periods;
	}//end all()

	/**
	 * The first period that refuses this kind of booking on this day, or null.
	 *
	 * The day is read in the moment's own zone; pass a moment already in the
	 * calendar's zone.
	 *
	 * @param DateTimeInterface $moment The booking's moment.
	 * @param string            $kind   The kind of booking, e.g. `hearing`.
	 *
	 * @return array{name: string, from: string, to: string, refuses: array<int, string>}|null
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-calendar-declares-blackout-periods-and-its-first-week-of-the-year-req-wca-007
	 */
	public function refusing(DateTimeInterface $moment, string $kind): ?array {
		$day  = $moment->format('Y-m-d');
		$kind = trim($kind);
		foreach ($this->periods as $period) {
			if (self::spans(period: $period, day: $day) === true && in_array($kind, $period['refuses'], true) === true) {
				return $period;
			}
		}

		return null;
	}//end refusing()

	/**
	 * Whether a period runs over a day; both ends count.
	 *
	 * @param array{name: string, from: string, to: string, refuses: array<int, string>} $period The period.
	 * @param string                                                                     $day    The day, `Y-m-d`.
	 *
	 * @return bool
	 */
	private static function spans(array $period, string $day): bool {
		return $day >= $period['from'] && $day <= $period['to'];
	}//end spans()

	/**
	 * One validated period.
	 *
	 * @param int   $index  Its position, for messages.
	 * @param mixed $period The declared period.
	 *
	 * @return array{name: string, from: string, to: string, refuses: array<int, string>}
	 *
	 * @throws FlowTimerValidationException When it is malformed.
	 */
	private function validPeriod(int $index, mixed $period): array {
		if (is_array($period) === false) {
			throw $this->invalid(index: $index, why: 'is not an object');
		}

		$name  = $this->validName(index: $index, period: $period);
		$range = $this->validRange(index: $index, period: $period);
		$kinds = $this->validKinds(index: $index, refuses: ($period['refuses'] ?? null));

		return ['name' => $name, 'from' => $range['from'], 'to' => $range['to'], 'refuses' => $kinds];
	}//end validPeriod()

	/**
	 * A period's trimmed, non-empty name.
	 *
	 * @param int                  $index  Its position, for messages.
	 * @param array<array-key, mixed> $period The declared period.
	 *
	 * @return string
	 *
	 * @throws FlowTimerValidationException When it has none.
	 */
	private function validName(int $index, array $period): string {
		$name = trim((string) ($period['name'] ?? ''));
		if ($name === '') {
			throw $this->invalid(index: $index, why: 'has no name');
		}

		return $name;
	}//end validName()

	/**
	 * A period's first and last day, the last not before the first.
	 *
	 * @param int                  $index  Its position, for messages.
	 * @param array<array-key, mixed> $period The declared period.
	 *
	 * @return array{from: string, to: string}
	 *
	 * @throws FlowTimerValidationException When a date is malformed or the period ends before it starts.
	 */
	private function validRange(int $index, array $period): array {
		['from' => $from, 'to' => $to] = $this->validDates(index: $index, period: $period);
		if ($to < $from) {
			throw $this->invalid(index: $index, why: sprintf("ends (%s) before it starts (%s)", $to, $from));
		}

		return ['from' => $from, 'to' => $to];
	}//end validRange()

	/**
	 * The distinct kinds of booking a period refuses; at least one.
	 *
	 * @param int   $index   Its position, for messages.
	 * @param mixed $refuses The declared `refuses` list.
	 *
	 * @return array<int, string>
	 *
	 * @throws FlowTimerValidationException When it names none or one is not a non-empty string.
	 */
	private function validKinds(int $index, mixed $refuses): array {
		if (is_array($refuses) === false || $refuses === []) {
			throw $this->invalid(index: $index, why: 'names no kind of booking it refuses; a blackout that refuses nothing is not a blackout');
		}

		$kinds = [];
		foreach ($refuses as $kind) {
			$kinds[] = $this->validKind(index: $index, kind: $kind);
		}

		return array_values(array_unique($kinds));
	}//end validKinds()

	/**
	 * One refused kind, trimmed.
	 *
	 * @param int   $index Its position, for messages.
	 * @param mixed $kind  The declared kind.
	 *
	 * @return string
	 *
	 * @throws FlowTimerValidationException When it is not a non-empty string.
	 */
	private function validKind(int $index, mixed $kind): string {
		if (is_string($kind) === false || trim($kind) === '') {
			throw $this->invalid(index: $index, why: 'refuses a kind that is not a non-empty string');
		}

		return trim($kind);
	}//end validKind()

	/**
	 * A period's two bounds as Y-m-d dates that exist, `from` checked first.
	 *
	 * @param int                     $index  Its position, for messages.
	 * @param array<array-key, mixed> $period The declared period.
	 *
	 * @return array{from: string, to: string} The dates.
	 *
	 * @throws FlowTimerValidationException When a bound is not a real Y-m-d date.
	 */
	private function validDates(int $index, array $period): array {
		$dates = [];
		foreach (['from', 'to'] as $field) {
			$dates[$field] = self::realDate(value: ($period[$field] ?? null))
				?? throw $this->invalid(index: $index, why: sprintf("has a '%s' that is not a Y-m-d date", $field));
		}

		return $dates;
	}//end validDates()

	/**
	 * A declared value as a Y-m-d date that exists, or null when it is none.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return string|null The date, trimmed.
	 */
	private static function realDate(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		$date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
		if ($date === false || $date->format('Y-m-d') !== trim($value)) {
			return null;
		}

		return trim($value);
	}//end realDate()

	/**
	 * The refusal for a malformed period.
	 *
	 * @param int    $index Its position.
	 * @param string $why   What is wrong.
	 *
	 * @return FlowTimerValidationException
	 */
	private function invalid(int $index, string $why): FlowTimerValidationException {
		return new FlowTimerValidationException(message: sprintf("Working calendar '%s': blackout %d %s.", $this->slug, $index, $why));
	}//end invalid()
}//end class
