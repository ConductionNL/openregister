<?php

/**
 * The period a report template is generated over.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A period of whole days, both bounds inclusive.
 */
final class ReportPeriod {
	/**
	 * The length of one bucket per interval, as an amount and a date unit.
	 */
	private const GAP_UNITS = [
		'minute' => [1, 'minutes'],
		'hour' => [1, 'hours'],
		'day' => [1, 'days'],
		'week' => [7, 'days'],
		'month' => [1, 'months'],
		'quarter' => [3, 'months'],
		'year' => [1, 'years'],
	];

	/**
	 * First day, `Y-m-d`.
	 *
	 * @var string
	 */
	public readonly string $from;

	/**
	 * Last day, `Y-m-d`.
	 *
	 * @var string
	 */
	public readonly string $to;

	/**
	 * The exact start of a period of hours (ISO 8601, UTC), or null for a period of whole days.
	 *
	 * @var string|null
	 */
	public private(set) ?string $fromMoment = null;

	/**
	 * The exact, exclusive end of a period of hours (ISO 8601, UTC), or null for a period of whole days.
	 *
	 * @var string|null
	 */
	public private(set) ?string $toMoment = null;

	/**
	 * A period from two dates, refused when one does not parse or the end precedes the start.
	 *
	 * @param string $from First day, `Y-m-d`.
	 * @param string $to   Last day, `Y-m-d`.
	 *
	 * @throws InvalidArgumentException When a bound is not a date or the range is reversed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(string $from, string $to) {
		$start = $this->date(value: $from, name: 'from');
		$end = $this->date(value: $to, name: 'to');
		if ($end < $start) {
			throw new InvalidArgumentException('`dateRange.to` MUST NOT precede `dateRange.from`');
		}

		$this->from = $start->format('Y-m-d');
		$this->to = $end->format('Y-m-d');
	}//end __construct()

	/**
	 * The hours before a moment: the days it touches as `from` and `to`, and the exact
	 * moments as the bounds the date filter uses.
	 *
	 * @param DateTimeImmutable $end   The exclusive end, normally the run's moment.
	 * @param int               $hours How many hours, 1 to 168.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When hours is outside 1 to 168.
	 *
	 * @spec openspec/changes/report-period-last-hours/specs/rapportage-bi-export/spec.md#requirement-a-scheduled-template-can-run-over-the-last-hours
	 */
	public static function lastHours(DateTimeImmutable $end, int $hours): self {
		if ($hours < 1 || $hours > 168) {
			throw new InvalidArgumentException('`hours` MUST be a whole number from 1 to 168');
		}

		$end = $end->setTimezone(new \DateTimeZone('UTC'));
		$start = $end->modify(sprintf('-%d hours', $hours));
		$period = new self(from: $start->format('Y-m-d'), to: $end->modify('-1 second')->format('Y-m-d'));
		$period->fromMoment = $start->format('Y-m-d\TH:i:s\Z');
		$period->toMoment = $end->format('Y-m-d\TH:i:s\Z');

		return $period;
	}//end lastHours()

	/**
	 * Whether this period is bounded by moments rather than whole days.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-period-last-hours/specs/rapportage-bi-export/spec.md#requirement-a-scheduled-template-can-run-over-the-last-hours
	 */
	public function isHours(): bool {
		return $this->fromMoment !== null && $this->toMoment !== null;
	}//end isHours()

	/**
	 * This period read on a render date.
	 *
	 * @param DateTimeImmutable $today The render date `TODAY` reads.
	 *
	 * @return ReportReadWindow
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function readWindow(DateTimeImmutable $today): ReportReadWindow {
		return new ReportReadWindow(period: $this, today: $today);
	}//end readWindow()

	/**
	 * The same days one year earlier.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function previousYear(): self {
		return new self(from: self::oneYearEarlier(date: $this->from), to: self::oneYearEarlier(date: $this->to));
	}//end previousYear()

	/**
	 * The period of the same length that ends the day before this one starts.
	 *
	 * A period of whole months (a month, a quarter, a half year) steps back by
	 * the same number of whole months, so the quarter before April to June is
	 * January to March. Any other period steps back by its number of days.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
	 */
	public function previousPeriod(): self {
		if ($this->isHours() === true) {
			$start = new DateTimeImmutable((string)$this->fromMoment);
			$hours = (int)(((new DateTimeImmutable((string)$this->toMoment))->getTimestamp() - $start->getTimestamp()) / 3600);
			return self::lastHours(end: $start, hours: $hours);
		}

		$start = new DateTimeImmutable($this->from);
		$end = new DateTimeImmutable($this->to);
		if ($start->format('d') === '01' && $this->to === $end->format('Y-m-t')) {
			$months = ((((int)$end->format('Y') - (int)$start->format('Y')) * 12) + (int)$end->format('n') - (int)$start->format('n') + 1);
			$first = $start->modify(sprintf('-%d months', $months));

			return new self(from: $first->format('Y-m-d'), to: $start->modify('-1 day')->format('Y-m-d'));
		}

		$days = ((int)$start->diff($end)->days + 1);

		return new self(
			from: $start->modify(sprintf('-%d days', $days))->format('Y-m-d'),
			to: $start->modify('-1 day')->format('Y-m-d')
		);
	}//end previousPeriod()

	/**
	 * This period and the same days in the years before it, oldest first.
	 *
	 * @param int $years How many years, this one included; at least 1.
	 *
	 * @return array<int, self>
	 *
	 * @throws InvalidArgumentException When fewer than one year is asked for.
	 *
	 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
	 */
	public function years(int $years): array {
		if ($years < 1) {
			throw new InvalidArgumentException('`years` MUST be at least 1');
		}

		$periods = [$this];
		for ($index = 1; $index < $years; $index++) {
			array_unshift($periods, $periods[0]->previousYear());
		}

		return $periods;
	}//end years()

	/**
	 * The same calendar day one year earlier; 29 February becomes 28 February.
	 *
	 * `modify('-1 year')` would roll 29 February over to 1 March, so the year
	 * before a February ending on the 29th would reach into March.
	 *
	 * @param string $date A Y-m-d date.
	 *
	 * @return string The Y-m-d date one year earlier.
	 */
	private static function oneYearEarlier(string $date): string {
		$year = ((int) substr($date, 0, 4) - 1);
		$monthDay = substr($date, 5);
		if ($monthDay === '02-29') {
			$monthDay = '02-28';
		}

		return sprintf('%04d-%s', $year, $monthDay);
	}//end oneYearEarlier()

	/**
	 * The day after the last day: the exclusive end a bucketed series takes.
	 *
	 * @return string `Y-m-d`.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function exclusiveEnd(): string {
		return (new DateTimeImmutable($this->to))->modify('+1 day')->format('Y-m-d');
	}//end exclusiveEnd()

	/**
	 * The period's label: `2026` for a whole year, `2026-01` for a whole month, else `from/to`.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function label(): string {
		$start = new DateTimeImmutable($this->from);
		if ($start->format('m-d') === '01-01' && $this->to === $start->format('Y') . '-12-31') {
			return $start->format('Y');
		}

		if ($start->format('d') === '01' && $this->to === $start->format('Y-m-t')) {
			return $start->format('Y-m');
		}

		return $this->from . '/' . $this->to;
	}//end label()

	/**
	 * A count series over this period: one bucket per interval, none missing, each keyed by its label.
	 *
	 * @param array<int, array<string, mixed>> $groups The counted buckets, as the aggregation returned them.
	 * @param string                           $gap    The interval.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function labelledSeries(array $groups, string $gap): array {
		$range = ['from' => $this->from, 'to' => $this->exclusiveEnd()];
		$groups = AggregateReportPeriods::fillGaps(groups: $groups, gap: $gap, range: $range, metric: AggregationQuery::METRIC_COUNT);
		foreach ($groups as $index => $group) {
			$groups[$index]['key'] = AggregateReportPeriods::label(key: (string)($group['key'] ?? ''), gap: $gap);
		}

		return $groups;
	}//end labelledSeries()

	/**
	 * The labels of the buckets that follow this period's last bucket, for a forecast.
	 *
	 * @param string $gap   The interval: minute, hour, day, week, month, quarter or year.
	 * @param int    $count How many following buckets.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function followingLabels(string $gap, int $count): array {
		$range = ['from' => $this->from, 'to' => $this->exclusiveEnd()];
		$starts = AggregateReportPeriods::fillGaps(groups: [], gap: $gap, range: $range, metric: AggregationQuery::METRIC_COUNT);
		$last = (string)($starts[count($starts) - 1]['key'] ?? '');
		if ($last === '' || strtotime($last) === false) {
			return [];
		}

		// The buckets from the last one on, over a range one bucket longer than asked.
		$unit = (self::GAP_UNITS[$gap] ?? [1, 'days']);
		$end = (new DateTimeImmutable($last))->modify(sprintf('+%d %s', ($count + 1) * $unit[0], $unit[1]))->format('Y-m-d\TH:i:s\Z');
		$next = AggregateReportPeriods::fillGaps(groups: [], gap: $gap, range: ['from' => $last, 'to' => $end], metric: AggregationQuery::METRIC_COUNT);

		return array_map(
			static fn (array $bucket): string => AggregateReportPeriods::label(key: (string)$bucket['key'], gap: $gap),
			array_slice($next, 1, $count)
		);
	}//end followingLabels()

	/**
	 * A filter map narrowed to this period on a date property; a condition
	 * already on that property is kept beside it.
	 *
	 * @param array<string, mixed> $filter The filter map.
	 * @param string               $field  The date property.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function narrow(array $filter, string $field): array {
		$existing = ($filter[$field] ?? []);
		if (is_array($existing) === false) {
			$existing = ['eq' => $existing];
		}

		$bounds = ['gte' => $this->from, 'lt' => $this->exclusiveEnd()];
		if ($this->isHours() === true) {
			$bounds = ['gte' => $this->fromMoment, 'lt' => $this->toMoment];
		}

		$filter[$field] = array_merge($existing, $bounds);

		return $filter;
	}//end narrow()

	/**
	 * A section source's filter narrowed to this period on its date field:
	 * capped at the period's end for a cumulative source, the whole period otherwise.
	 *
	 * @param ReportSectionSource $source The section source.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/cumulative-report-period/specs/rapportage-bi-export/spec.md
	 */
	public function narrowSource(ReportSectionSource $source): array {
		if ($source->cumulative === true) {
			return $this->cap(filter: $source->filter, field: $source->dateField);
		}

		return $this->narrow(filter: $source->filter, field: $source->dateField);
	}//end narrowSource()

	/**
	 * A filter map capped at this period's end on a date property; the
	 * filter's own bounds on that property, a lower bound included, stay, and
	 * an own exclusive end earlier than the period's end is kept.
	 *
	 * @param array<string, mixed> $filter The filter map.
	 * @param string               $field  The date property.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the filter's own `lt` is not a date.
	 *
	 * @spec openspec/changes/cumulative-report-period/specs/rapportage-bi-export/spec.md
	 */
	public function cap(array $filter, string $field): array {
		$existing = ($filter[$field] ?? []);
		if (is_array($existing) === false) {
			$existing = ['eq' => $existing];
		}

		$end = $this->exclusiveEnd();
		if ($this->isHours() === true) {
			$end = $this->toMoment;
		}

		$existing['lt'] = self::earlierEnd(own: ($existing['lt'] ?? null), end: $end);
		$filter[$field] = $existing;

		return $filter;
	}//end cap()

	/**
	 * The earlier of a filter's own exclusive end and the period's end.
	 *
	 * @param mixed  $own The filter's own `lt`, null when it has none.
	 * @param string $end The period's exclusive end.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the own `lt` is not a date.
	 *
	 * @spec openspec/changes/cumulative-report-period/specs/rapportage-bi-export/spec.md
	 */
	private static function earlierEnd(mixed $own, string $end): string {
		if ($own === null) {
			return $end;
		}

		if (is_string($own) === false || strtotime($own) === false) {
			throw new InvalidArgumentException('The `lt` of a cumulative section\'s date field MUST be a date');
		}

		return min($own, $end);
	}//end earlierEnd()

	/**
	 * Parse one bound.
	 *
	 * @param string $value The bound.
	 * @param string $name  Its name, for the message.
	 *
	 * @return DateTimeImmutable
	 *
	 * @throws InvalidArgumentException When it is not a `Y-m-d` date.
	 */
	private function date(string $value, string $name): DateTimeImmutable {
		$parts = [];
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1
			|| checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) === false
		) {
			throw new InvalidArgumentException(sprintf('`dateRange.%s` MUST be a date (Y-m-d)', $name));
		}

		return new DateTimeImmutable($value);
	}//end date()
}//end class
