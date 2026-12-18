<?php

/**
 * AggregateReportPeriods — the time side of a report.
 *
 * The bucket starts, labels and default range of a time-series report,
 * its zero-filled gaps, the created-date range a report filters on, and
 * the change between two periods or two buckets. Pure: no state, no reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Aggregation;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\OpenRegister\Support\NumericValue;

/**
 * Buckets, labels, ranges and changes of time in a report.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
 */
final class AggregateReportPeriods {

	/**
	 * The most buckets a gap fill writes; a wider range is left unfilled.
	 */
	public const MAX_FILLED_BUCKETS = 1000;

	/**
	 * How many buckets a time series covers when the caller sends no range.
	 */
	public const DEFAULT_BUCKETS = 12;

	/**
	 * The range a time series covers when the caller sent none: the bucket
	 * holding `$now` and the eleven before it, `to` being the start of the
	 * next bucket (exclusive, as the runner reads it).
	 *
	 * @param string            $gap The bucket width (minute ... year).
	 * @param DateTimeImmutable $now The moment the report is asked for.
	 *
	 * @return array{from: string, to: string} ISO-8601 UTC bounds.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	public static function defaultRange(string $gap, DateTimeImmutable $now): array {
		$current = self::bucketStart(moment: $now, gap: $gap);
		$from = $current;
		for ($i = 1; $i < self::DEFAULT_BUCKETS; $i++) {
			$from = self::step(start: $from, gap: $gap, direction: -1);
		}

		return [
			'from' => $from->format('Y-m-d\TH:i:s\Z'),
			'to' => self::step(start: $current, gap: $gap, direction: 1)->format('Y-m-d\TH:i:s\Z'),
		];
	}//end defaultRange()

	/**
	 * The time series with every bucket of the range present: a bucket the
	 * runner left out (no rows) gets 0 for count and sum, null otherwise.
	 *
	 * A range of more than MAX_FILLED_BUCKETS buckets is returned as given.
	 *
	 * @param array<int, array<string, mixed>> $groups The runner's `{key, value}` buckets.
	 * @param string                           $gap    The bucket width.
	 * @param array{from: string, to: string}  $range  The requested range, `to` exclusive.
	 * @param string                           $metric The metric the buckets carry.
	 *
	 * @return array<int, array<string, mixed>> The buckets in time order.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	public static function fillGaps(array $groups, string $gap, array $range, string $metric): array {
		$starts = self::bucketStarts(gap: $gap, range: $range);
		if ($starts === null) {
			return $groups;
		}

		$byKey = self::byKey(groups: $groups);
		$empty = self::emptyValue(metric: $metric);

		$filled = [];
		foreach ($starts as $start) {
			$filled[] = ($byKey[$start] ?? ['key' => $start, 'value' => $empty]);
			unset($byKey[$start]);
		}

		// A bucket the runner returned outside the computed starts (a
		// backend that labels differently) is kept, never dropped.
		return array_merge($filled, array_values($byKey));
	}//end fillGaps()

	/**
	 * The label a bucket start carries in a report: `2026-01` for a month,
	 * `2026-01-05` for a day, `2026-W02` for an ISO week, `2026-Q1` for a
	 * quarter, `2026` for a year, `2026-01-05T09:00` for an hour or minute.
	 *
	 * @param string $key The bucket start, `Y-m-d\TH:i:s\Z`.
	 * @param string $gap The bucket width.
	 *
	 * @return string The ISO 8601 label, or the key unchanged when it does not parse.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	public static function label(string $key, string $gap): string {
		$moment = self::parse(value: $key);
		if ($moment === null) {
			return $key;
		}

		return match ($gap) {
			'minute' => $moment->format('Y-m-d\TH:i'),
			'hour' => $moment->format('Y-m-d\TH:00'),
			'week' => $moment->format('o-\WW'),
			'month' => $moment->format('Y-m'),
			'quarter' => $moment->format('Y') . '-Q' . (string)(intdiv((int)$moment->format('n') - 1, 3) + 1),
			'year' => $moment->format('Y'),
			default => $moment->format('Y-m-d'),
		};
	}//end label()

	/**
	 * The `_created` operator map a report's `from`/`to` range filters on.
	 *
	 * A date-only `to` (`2026-03-31`) covers that whole day, so it becomes
	 * `lt` the next day; a moment is kept as an inclusive `lte`. A blank
	 * bound is left out; both blank gives an empty map.
	 *
	 * @param string $from The range start, inclusive.
	 * @param string $to   The range end, inclusive.
	 *
	 * @return array<string, string> The operator map.
	 *
	 * @throws InvalidArgumentException When a bound does not parse.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
	 */
	public static function createdRange(string $from, string $to): array {
		return array_merge(self::lowerBound(from: $from), self::upperBound(to: $to));
	}//end createdRange()

	/**
	 * A period's label: `Q1 2026` for a whole quarter, `2026-01` for a whole
	 * month, `2026` for a whole year, else the ISO 8601 interval `from/to`.
	 *
	 * @param string $from The period start, a date.
	 * @param string $to   The period end, a date, inclusive.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
	 */
	public static function periodLabel(string $from, string $to): string {
		$period = self::datePeriod(from: $from, to: $to);
		if ($period === null) {
			return $from . '/' . $to;
		}

		$gap = self::wholePeriodGap(start: $period['start'], next: $period['end']->modify('+1 day'));
		if ($gap === null) {
			return $from . '/' . $to;
		}

		return self::wholePeriodLabel(start: $period['start'], gap: $gap);
	}//end periodLabel()

	/**
	 * The change from an earlier figure to a later one: the difference, and
	 * the percentage of the earlier figure rounded to two decimals (null
	 * when the earlier figure is zero or either is missing).
	 *
	 * @param mixed $current  The later figure.
	 * @param mixed $previous The earlier figure.
	 *
	 * @return array{absolute: int|float|null, percentage: float|null}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
	 */
	public static function change(mixed $current, mixed $previous): array {
		if (is_numeric($current) === false || is_numeric($previous) === false) {
			return ['absolute' => null, 'percentage' => null];
		}

		$currentFigure  = NumericValue::of(value: $current);
		$previousFigure = NumericValue::of(value: $previous);
		$absolute       = self::difference(current: $currentFigure, previous: $previousFigure);

		return ['absolute' => $absolute, 'percentage' => self::percentageOf(absolute: $absolute, previous: $previousFigure)];
	}//end change()

	/**
	 * The difference of two figures, an integer when both are.
	 *
	 * @param int|float $current  The later figure
	 * @param int|float $previous The earlier figure
	 *
	 * @return int|float The difference
	 */
	private static function difference(int|float $current, int|float $previous): int|float {
		if (is_int($current) === true && is_int($previous) === true) {
			return ($current - $previous);
		}

		return ((float) $current - (float) $previous);
	}//end difference()

	/**
	 * The change as a percentage of the earlier figure, null when that is zero.
	 *
	 * @param int|float $absolute The difference
	 * @param int|float $previous The earlier figure
	 *
	 * @return float|null The percentage, rounded to two decimals
	 */
	private static function percentageOf(int|float $absolute, int|float $previous): ?float {
		if ((float) $previous === 0.0) {
			return null;
		}

		return round(((float) $absolute / (float) $previous) * 100.0, 2);
	}//end percentageOf()

	/**
	 * A time series with each row's previous figure and its percentage
	 * change: `previousCount` and `change` for a count series. The first row
	 * has no previous bucket, so both are null.
	 *
	 * @param array<int, array<string, mixed>> $rows   The series rows, in time order.
	 * @param string                           $column The metric column.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
	 */
	public static function withTrend(array $rows, string $column): array {
		$previousKey = 'previous' . ucfirst($column);
		$previous = null;
		foreach ($rows as $index => $row) {
			$current = ($row[$column] ?? null);
			$rows[$index][$previousKey] = $previous;
			$rows[$index]['change'] = null;
			if ($index > 0) {
				$rows[$index]['change'] = self::change(current: $current, previous: $previous)['percentage'];
			}

			$previous = $current;
		}

		return $rows;
	}//end withTrend()

	/**
	 * Whether the text is a bare `Y-m-d` date.
	 *
	 * @param string $value The text.
	 *
	 * @return bool
	 */
	private static function isDateOnly(string $value): bool {
		return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
	}//end isDateOnly()

	/**
	 * The runner's buckets by their key.
	 *
	 * @param array<int, array<string, mixed>> $groups The runner's `{key, value}` buckets.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function byKey(array $groups): array {
		$byKey = [];
		foreach ($groups as $group) {
			$byKey[(string)($group['key'] ?? '')] = $group;
		}

		return $byKey;
	}//end byKey()

	/**
	 * The value of a bucket without rows: 0 for count and sum, null otherwise.
	 *
	 * @param string $metric The metric the buckets carry.
	 *
	 * @return int|null
	 */
	private static function emptyValue(string $metric): ?int {
		if (in_array($metric, [AggregationQuery::METRIC_COUNT, 'sum'], true) === true) {
			return 0;
		}

		return null;
	}//end emptyValue()

	/**
	 * The `gte` bound of a `_created` range, empty when `from` is blank.
	 *
	 * @param string $from The range start, inclusive.
	 *
	 * @return array<string, string>
	 *
	 * @throws InvalidArgumentException When the bound does not parse.
	 */
	private static function lowerBound(string $from): array {
		if ($from === '') {
			return [];
		}

		if (self::parse(value: $from) === null) {
			throw new InvalidArgumentException('`from` MUST be an ISO-8601 date or datetime');
		}

		return ['gte' => $from];
	}//end lowerBound()

	/**
	 * The upper bound of a `_created` range: `lt` the next day for a date,
	 * `lte` for a moment, empty when `to` is blank.
	 *
	 * @param string $to The range end, inclusive.
	 *
	 * @return array<string, string>
	 *
	 * @throws InvalidArgumentException When the bound does not parse.
	 */
	private static function upperBound(string $to): array {
		if ($to === '') {
			return [];
		}

		$end = self::parse(value: $to);
		if ($end === null) {
			throw new InvalidArgumentException('`to` MUST be an ISO-8601 date or datetime');
		}

		if (self::isDateOnly(value: $to) === true) {
			return ['lt' => $end->modify('+1 day')->format('Y-m-d')];
		}

		return ['lte' => $to];
	}//end upperBound()

	/**
	 * The start and inclusive end of a period given as two bare dates, or null otherwise.
	 *
	 * @param string $from The period start.
	 * @param string $to   The period end, inclusive.
	 *
	 * @return array{start: DateTimeImmutable, end: DateTimeImmutable}|null
	 */
	private static function datePeriod(string $from, string $to): ?array {
		if (self::isDateOnly(value: $from) === false || self::isDateOnly(value: $to) === false) {
			return null;
		}

		$range = self::parsedRange(range: ['from' => $from, 'to' => $to]);
		if ($range === null) {
			return null;
		}

		return ['start' => $range['from'], 'end' => $range['to']];
	}//end datePeriod()

	/**
	 * The widest of year, quarter and month a period is exactly one bucket of, or null.
	 *
	 * @param DateTimeImmutable $start The period start.
	 * @param DateTimeImmutable $next  The day after the period end.
	 *
	 * @return string|null
	 */
	private static function wholePeriodGap(DateTimeImmutable $start, DateTimeImmutable $next): ?string {
		foreach (['year', 'quarter', 'month'] as $gap) {
			$isStart = (self::bucketStart(moment: $start, gap: $gap)->format('c') === $start->format('c'));
			if ($isStart === true && self::step(start: $start, gap: $gap, direction: 1)->format('c') === $next->format('c')) {
				return $gap;
			}
		}

		return null;
	}//end wholePeriodGap()

	/**
	 * The label of a whole period: `Q1 2026` for a quarter, else the bucket label.
	 *
	 * @param DateTimeImmutable $start The period start.
	 * @param string            $gap   year, quarter or month.
	 *
	 * @return string
	 */
	private static function wholePeriodLabel(DateTimeImmutable $start, string $gap): string {
		if ($gap === 'quarter') {
			return 'Q' . (string)(intdiv((int)$start->format('n') - 1, 3) + 1) . ' ' . $start->format('Y');
		}

		return self::label(key: $start->format('Y-m-d\TH:i:s\Z'), gap: $gap);
	}//end wholePeriodLabel()

	/**
	 * Both ends of a range parsed, or null when either does not parse.
	 *
	 * @param array{from: string, to: string} $range The range.
	 *
	 * @return array{from: DateTimeImmutable, to: DateTimeImmutable}|null
	 */
	private static function parsedRange(array $range): ?array {
		$from = self::parse(value: $range['from']);
		$to = self::parse(value: $range['to']);
		if ($from === null || $to === null) {
			return null;
		}

		return ['from' => $from, 'to' => $to];
	}//end parsedRange()

	/**
	 * Every bucket start in the range, or null when the range does not
	 * parse or holds more than MAX_FILLED_BUCKETS buckets.
	 *
	 * @param string                          $gap   The bucket width.
	 * @param array{from: string, to: string} $range The range, `to` exclusive.
	 *
	 * @return array<int, string>|null
	 */
	private static function bucketStarts(string $gap, array $range): ?array {
		$parsed = self::parsedRange(range: $range);
		if ($parsed === null) {
			return null;
		}

		$starts = [];
		$start = self::bucketStart(moment: $parsed['from'], gap: $gap);
		while ($start < $parsed['to']) {
			if (count($starts) >= self::MAX_FILLED_BUCKETS) {
				return null;
			}

			$starts[] = $start->format('Y-m-d\TH:i:s\Z');
			$start = self::step(start: $start, gap: $gap, direction: 1);
		}

		return $starts;
	}//end bucketStarts()

	/**
	 * The start of the bucket holding a moment, in UTC, as the runner keys it.
	 *
	 * @param DateTimeImmutable $moment The moment.
	 * @param string            $gap    The bucket width.
	 *
	 * @return DateTimeImmutable
	 */
	private static function bucketStart(DateTimeImmutable $moment, string $gap): DateTimeImmutable {
		$utc = $moment->setTimezone(new DateTimeZone('UTC'));
		$year = (int)$utc->format('Y');
		$month = (int)$utc->format('n');
		$day = (int)$utc->format('j');

		return match ($gap) {
			'minute' => $utc->setTime((int)$utc->format('G'), (int)$utc->format('i')),
			'hour' => $utc->setTime((int)$utc->format('G'), 0),
			'week' => $utc->setTime(0, 0)->modify('-' . ((int)$utc->format('N') - 1) . ' days'),
			'month' => $utc->setDate($year, $month, 1)->setTime(0, 0),
			'quarter' => $utc->setDate($year, (intdiv($month - 1, 3) * 3) + 1, 1)->setTime(0, 0),
			'year' => $utc->setDate($year, 1, 1)->setTime(0, 0),
			default => $utc->setDate($year, $month, $day)->setTime(0, 0),
		};
	}//end bucketStart()

	/**
	 * The bucket start one bucket later (direction 1) or earlier (-1).
	 *
	 * @param DateTimeImmutable $start     A bucket start.
	 * @param string            $gap       The bucket width.
	 * @param int               $direction 1 or -1.
	 *
	 * @return DateTimeImmutable
	 */
	private static function step(DateTimeImmutable $start, string $gap, int $direction): DateTimeImmutable {
		$amount = match ($gap) {
			'minute' => '1 minute',
			'hour' => '1 hour',
			'week' => '7 days',
			'month' => '1 month',
			'quarter' => '3 months',
			'year' => '1 year',
			default => '1 day',
		};

		$sign = '+';
		if ($direction < 0) {
			$sign = '-';
		}

		return $start->modify($sign . $amount);
	}//end step()

	/**
	 * Parse an ISO-8601 moment, reading one without an offset as UTC.
	 *
	 * @param string $value The text.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function parse(string $value): ?DateTimeImmutable {
		if ($value === '' || strtotime($value) === false) {
			return null;
		}

		return new DateTimeImmutable($value, new DateTimeZone('UTC'));
	}//end parse()
}//end class
