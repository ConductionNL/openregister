<?php

/**
 * When a reminder declared on a notification rule is due.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use OCA\OpenRegister\Notifications\Db\ReminderProgress;
use OCA\OpenRegister\Kernel\Contracts\BusinessCalendarInterface;
use OCA\OpenRegister\Kernel\Contracts\BusinessTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\TimerUnits;

/**
 * A reminder's schedule, from the `reminder` block {@see NotificationReminderValidator} accepted.
 *
 * The first reminder is due at the anchor plus the offset; each repeat is
 * due one interval after the one before, up to `repeat.max` reminders in
 * all (one without a repeat). Amounts are counted by the timers' calculator,
 * so business units are counted on the working calendar. The plan sends one
 * reminder per sweep: a sweep that comes late sends the next one, not every
 * one it missed.
 *
 * The anchor value the reminder is armed from is kept as the fingerprint of
 * its dedupe row. A different value re-arms the reminder from the new date
 * and starts the count over; a stopped reminder stays stopped.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class ReminderPlan {

	/**
	 * The longest stored stop reason.
	 *
	 * @var integer
	 */
	private const STOP_REASON_LENGTH = 255;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>   $reminder   The validated `reminder` block.
	 * @param BusinessTimeInterface  $time     The business-time calculator.
	 */
	public function __construct(
		private readonly array $reminder,
		private readonly BusinessTimeInterface $time,
	) {
	}//end __construct()

	/**
	 * The anchor property.
	 *
	 * @return string The property name.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function anchor(): string {
		return (string)($this->reminder['anchor'] ?? '');
	}//end anchor()

	/**
	 * How many reminders are sent in all.
	 *
	 * @return integer `repeat.max`, or 1 without a repeat.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function total(): int {
		$repeat = ($this->reminder['repeat'] ?? null);
		if (is_array($repeat) === false) {
			return 1;
		}

		return max(1, (int)($repeat['max'] ?? 1));
	}//end total()

	/**
	 * Whether an amount of the reminder is counted in working days.
	 *
	 * @return boolean True when the offset or the interval uses business days.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function needsCalendar(): bool {
		$units = [($this->reminder['offset']['unit'] ?? null), ($this->reminder['repeat']['interval']['unit'] ?? null)];

		return in_array(TimerUnits::UNIT_BUSINESS_DAYS, $units, true);
	}//end needsCalendar()

	/**
	 * The stop condition, or null when none is declared.
	 *
	 * @return array<string, mixed>|null The filter.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function stopWhen(): ?array {
		$stopWhen = ($this->reminder['stopWhen'] ?? null);
		if (is_array($stopWhen) === false || $stopWhen === []) {
			return null;
		}

		return $stopWhen;
	}//end stopWhen()

	/**
	 * The reason a stop records: the condition that ended the reminder.
	 *
	 * @return string The reason, at most 255 characters.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function stopReason(): string {
		$reason = 'stopWhen ' . (string)json_encode($this->stopWhen(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		return mb_substr($reason, 0, self::STOP_REASON_LENGTH);
	}//end stopReason()

	/**
	 * When a reminder is due.
	 *
	 * @param DateTimeImmutable    $anchor   The anchor date.
	 * @param integer              $sequence 0 for the first reminder, 1 for the first repeat, and so on.
	 * @param BusinessCalendarInterface|null $calendar The calendar business units are counted on.
	 *
	 * @return DateTimeImmutable The moment.
	 *
	 * @throws \InvalidArgumentException When a business unit has no calendar (a flow-timer validation failure).
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function moment(DateTimeImmutable $anchor, int $sequence, ?BusinessCalendarInterface $calendar): DateTimeImmutable {
		$moment = $this->add(start: $anchor, amount: (array)($this->reminder['offset'] ?? []), calendar: $calendar);
		for ($repeat = 0; $repeat < $sequence; $repeat++) {
			$moment = $this->add(start: $moment, amount: (array)($this->reminder['repeat']['interval'] ?? []), calendar: $calendar);
		}

		return $moment;
	}//end moment()

	/**
	 * What the reminder does for one object now.
	 *
	 * @param mixed                 $anchorValue The object's anchor property value.
	 * @param ReminderProgress|null $stored      The progress on the rule's dedupe row, if any.
	 * @param DateTimeImmutable     $now         The sweep's moment.
	 * @param BusinessCalendarInterface|null  $calendar    The calendar business units are counted on.
	 *
	 * @return ReminderDecision The decision.
	 *
	 * @throws \InvalidArgumentException When a business unit has no calendar (a flow-timer validation failure).
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function decide(
		mixed $anchorValue,
		?ReminderProgress $stored,
		DateTimeImmutable $now,
		?BusinessCalendarInterface $calendar
	): ReminderDecision {
		$anchor = self::date(value: $anchorValue, calendar: $calendar);
		if ($anchor === null) {
			return new ReminderDecision(kind: ReminderDecision::NO_ANCHOR, progress: $stored);
		}

		$progress = self::progressFor(stored: $stored, fingerprint: sha1(trim((string)$anchorValue)));
		$rearmed  = self::rearmed(stored: $stored, progress: $progress);

		return $this->settled(progress: $progress, rearmed: $rearmed)
			?? $this->dueDecision(progress: $progress, rearmed: $rearmed, anchor: $anchor, now: $now, calendar: $calendar);
	}//end decide()

	/**
	 * The decision for a reminder that is neither stopped nor finished: due now or still waiting.
	 *
	 * @param ReminderProgress               $progress The progress the decision starts from.
	 * @param bool                           $rearmed  Whether a changed anchor value re-armed it.
	 * @param DateTimeImmutable              $anchor   The anchor moment.
	 * @param DateTimeImmutable              $now      The sweep's moment.
	 * @param BusinessCalendarInterface|null $calendar The calendar business units are counted on.
	 *
	 * @return ReminderDecision The decision.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The re-arm flag is carried into the decision, not branched on.
	 */
	private function dueDecision(
		ReminderProgress $progress,
		bool $rearmed,
		DateTimeImmutable $anchor,
		DateTimeImmutable $now,
		?BusinessCalendarInterface $calendar
	): ReminderDecision {
		$dueAt = $this->moment(anchor: $anchor, sequence: $progress->sent, calendar: $calendar);

		return new ReminderDecision(kind: self::kindAt(now: $now, dueAt: $dueAt), progress: $progress, rearmed: $rearmed, dueAt: $dueAt);
	}//end dueDecision()

	/**
	 * The progress a decision starts from: the stored one, or a fresh one armed from this anchor value.
	 *
	 * A changed anchor value re-arms the reminder unless it was stopped; a stopped reminder stays stopped.
	 *
	 * @param ReminderProgress|null $stored      The progress on the rule's dedupe row, if any.
	 * @param string                $fingerprint The fingerprint of the current anchor value.
	 *
	 * @return ReminderProgress The progress.
	 */
	private static function progressFor(?ReminderProgress $stored, string $fingerprint): ReminderProgress {
		if ($stored !== null && ($stored->fingerprint === $fingerprint || $stored->stopped !== null)) {
			return $stored;
		}

		return new ReminderProgress(fingerprint: $fingerprint);
	}//end progressFor()

	/**
	 * Whether the decision starts the count over: a stored progress was replaced by a fresh one.
	 *
	 * @param ReminderProgress|null $stored   The progress on the rule's dedupe row, if any.
	 * @param ReminderProgress      $progress The progress the decision starts from.
	 *
	 * @return bool True when the reminder was re-armed.
	 */
	private static function rearmed(?ReminderProgress $stored, ReminderProgress $progress): bool {
		return $stored !== null && $progress !== $stored;
	}//end rearmed()

	/**
	 * The decision for a reminder that sends nothing more: stopped, or every reminder sent; null otherwise.
	 *
	 * @param ReminderProgress $progress The progress.
	 * @param bool             $rearmed  Whether the reminder was re-armed.
	 *
	 * @return ReminderDecision|null The decision.
	 */
	private function settled(ReminderProgress $progress, bool $rearmed): ?ReminderDecision {
		if ($progress->stopped !== null) {
			return new ReminderDecision(kind: ReminderDecision::STOPPED, progress: $progress);
		}

		if ($progress->sent >= $this->total()) {
			return new ReminderDecision(kind: ReminderDecision::DONE, progress: $progress, rearmed: $rearmed);
		}

		return null;
	}//end settled()

	/**
	 * Whether the next reminder is due now or still waits.
	 *
	 * @param DateTimeImmutable $now   The sweep's moment.
	 * @param DateTimeImmutable $dueAt When the next reminder is due.
	 *
	 * @return string {@see ReminderDecision::DUE} or {@see ReminderDecision::WAIT}.
	 */
	private static function kindAt(DateTimeImmutable $now, DateTimeImmutable $dueAt): string {
		if ($now >= $dueAt) {
			return ReminderDecision::DUE;
		}

		return ReminderDecision::WAIT;
	}//end kindAt()

	/**
	 * Add one `{value, unit}` amount through the timers' calculator.
	 *
	 * @param DateTimeImmutable    $start    The start.
	 * @param array<string, mixed> $amount   The amount.
	 * @param BusinessCalendarInterface|null $calendar The calendar.
	 *
	 * @return DateTimeImmutable The result.
	 */
	private function add(DateTimeImmutable $start, array $amount, ?BusinessCalendarInterface $calendar): DateTimeImmutable {
		$value = (float)($amount['value'] ?? 0);
		if ($value === 0.0) {
			return $start;
		}

		$unit = (string)($amount['unit'] ?? TimerUnits::UNIT_CALENDAR_DAYS);

		return $this->time->add(start: $start, value: $value, unit: $unit, calendar: $calendar);
	}//end add()

	/**
	 * The date an anchor value holds, or null.
	 *
	 * A date without a time is midnight in the calendar's zone, or in UTC
	 * without a calendar.
	 *
	 * @param mixed                $value    The value.
	 * @param BusinessCalendarInterface|null $calendar The calendar.
	 *
	 * @return DateTimeImmutable|null The date.
	 */
	private static function date(mixed $value, ?BusinessCalendarInterface $calendar): ?DateTimeImmutable {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return self::parsed(value: trim($value), zone: self::zoneOf(calendar: $calendar));
	}//end date()

	/**
	 * A trimmed date or date-time read in the zone, or null when it is none.
	 *
	 * @param string       $value The trimmed value.
	 * @param DateTimeZone $zone  The zone.
	 *
	 * @return DateTimeImmutable|null The date.
	 */
	private static function parsed(string $value, DateTimeZone $zone): ?DateTimeImmutable {
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
			return self::dateOnly(value: $value, zone: $zone);
		}

		try {
			return new DateTimeImmutable($value, $zone);
		} catch (Exception) {
			return null;
		}
	}//end parsed()

	/**
	 * The zone a date without a time is read in: the calendar's, or UTC without a calendar.
	 *
	 * @param BusinessCalendarInterface|null $calendar The calendar.
	 *
	 * @return DateTimeZone The zone.
	 */
	private static function zoneOf(?BusinessCalendarInterface $calendar): DateTimeZone {
		if ($calendar === null) {
			return new DateTimeZone('UTC');
		}

		return new DateTimeZone($calendar->getTimezone());
	}//end zoneOf()

	/**
	 * A `Y-m-d` date at midnight in the zone, or null when it is no real date.
	 *
	 * @param string       $value The trimmed `Y-m-d` value.
	 * @param DateTimeZone $zone  The zone.
	 *
	 * @return DateTimeImmutable|null The date.
	 */
	private static function dateOnly(string $value, DateTimeZone $zone): ?DateTimeImmutable {
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
		if ($date === false || $date->format('Y-m-d') !== $value) {
			return null;
		}

		return $date;
	}//end dateOnly()
}//end class
