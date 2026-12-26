<?php

/**
 * ReportDateDifference — the DATEDIFF of a calculated report metric.
 *
 * The average, over a section's objects, of one date minus another: the
 * average handling time `DATEDIFF(@self.updated, @self.created, 'days')`.
 * The aggregation runner answers one number per column and cannot subtract
 * two columns per object, so the objects are read with the caller's rights by
 * `ReportRowReader` and the differences are averaged here. A date property the
 * caller may not read refuses the metric, as an aggregation over it is
 * refused; an object missing either date does not count.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ReportWorkdaysInterface;

/**
 * Averages a per-object date difference with the caller's rights.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportDateDifference {
	/**
	 * Constructor.
	 *
	 * @param ReportRowReader              $reader   Reads the section's objects with the caller's rights.
	 * @param ReportWorkdaysInterface|null $workdays Counts working days, for DATEDIFF_WORKDAYS.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly ?ReportWorkdaysInterface $workdays = null,
	) {
	}//end __construct()

	/**
	 * The average of `later - earlier` over the section's objects, in the unit; null when no object has both.
	 *
	 * @param ReportSectionSource                                 $source Where the section counts.
	 * @param array<string, mixed>                                $filter The section filter, narrowed to the period.
	 * @param array{later: string, earlier: string, unit: string} $dates  The two fields and the unit.
	 *
	 * @return float|null
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a date property.
	 * @throws InvalidArgumentException When the unit is unknown, the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function average(ReportSectionSource $source, array $filter, array $dates): ?float {
		$span = new ReportDateSpan(source: $source, read: ['filter' => $filter, 'dates' => $dates]);
		if ($dates['unit'] === ReportMetricExpression::WORKDAYS) {
			return $this->averageWorkdays(span: $span);
		}

		return $this->averageSeconds(span: $span);
	}//end average()

	/**
	 * The average of `later - earlier` in a unit of time, over the span's objects.
	 *
	 * @param ReportDateSpan $span The source, filter, two fields and unit.
	 *
	 * @return float|null Null when no object has both dates.
	 *
	 * @throws InvalidArgumentException When the unit is unknown.
	 */
	private function averageSeconds(ReportDateSpan $span): ?float {
		$unitSeconds = (float)self::unitSeconds(unit: (string)$span->dates['unit']);
		$values = array_map(
			static fn (array $pair): float => (float)($pair[0]->getTimestamp() - $pair[1]->getTimestamp()) / $unitSeconds,
			$this->datePairs(span: $span)
		);

		return self::mean(values: $values);
	}//end averageSeconds()

	/**
	 * The average working days from `earlier` to `later` over the span's objects.
	 *
	 * The calendar is resolved at every render, so a holiday an administrator
	 * adds counts from the next report on.
	 *
	 * @param ReportDateSpan $span The source, filter, two fields and the calendar slug, if any.
	 *
	 * @return float|null Null when no object has both dates.
	 *
	 * @throws InvalidArgumentException When no working calendar is available here.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function averageWorkdays(ReportDateSpan $span): ?float {
		if ($this->workdays === null) {
			throw new InvalidArgumentException('DATEDIFF_WORKDAYS needs a working calendar, which is not available here');
		}

		$between = $this->workdays->counter(calendar: ($span->dates['calendar'] ?? null));
		$values = array_map(static fn (array $pair): float => (float)$between($pair[0], $pair[1]), $this->datePairs(span: $span));

		return self::mean(values: $values);
	}//end averageWorkdays()

	/**
	 * The `[later, earlier]` moments of every object in the span that has both.
	 *
	 * @param ReportDateSpan $span The source, filter and two fields.
	 *
	 * @return array<int, array{0: DateTimeInterface, 1: DateTimeInterface}>
	 */
	private function datePairs(ReportDateSpan $span): array {
		$later = (string)$span->dates['later'];
		$earlier = (string)$span->dates['earlier'];
		[$register, $schema] = $this->reader->pair(registerRef: $span->source->register, schemaRef: $span->source->schema);

		$pairs = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $span->filter, fields: [$later, $earlier]) as $row) {
			$to = self::moment(value: ReportRowFields::valueOf(row: $row, field: $later));
			$from = self::moment(value: ReportRowFields::valueOf(row: $row, field: $earlier));
			if ($to !== null && $from !== null) {
				$pairs[] = [$to, $from];
			}
		}

		return $pairs;
	}//end datePairs()

	/**
	 * Seconds in a DATEDIFF unit.
	 *
	 * @param string $unit The unit.
	 *
	 * @return int
	 *
	 * @throws InvalidArgumentException When the unit is unknown.
	 */
	private static function unitSeconds(string $unit): int {
		return (ReportMetricExpression::DATEDIFF_UNITS[$unit] ?? throw new InvalidArgumentException('Unknown DATEDIFF unit "'.$unit.'"'));
	}//end unitSeconds()

	/**
	 * The mean of the values, null when there are none.
	 *
	 * @param array<int, float> $values The values.
	 *
	 * @return float|null
	 */
	private static function mean(array $values): ?float {
		if ($values === []) {
			return null;
		}

		return (array_sum($values) / (float)count($values));
	}//end mean()

	/**
	 * Seconds from `earlier` to `later` on one object, or null when either is missing or unreadable.
	 *
	 * @param array<string, mixed> $row     The rendered object.
	 * @param string               $later   The later date's field.
	 * @param string               $earlier The earlier date's field.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function difference(array $row, string $later, string $earlier): ?float {
		$to = self::moment(value: ReportRowFields::valueOf(row: $row, field: $later));
		$from = self::moment(value: ReportRowFields::valueOf(row: $row, field: $earlier));
		if ($to === null || $from === null) {
			return null;
		}

		return (float)($to->getTimestamp() - $from->getTimestamp());
	}//end difference()

	/**
	 * A date value as a moment, or null.
	 *
	 * Delegates to {@see ReportMoment::of()}.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeInterface|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function moment(mixed $value): ?DateTimeInterface {
		return ReportMoment::of(value: $value);
	}//end moment()
}//end class
