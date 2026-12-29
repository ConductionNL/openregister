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
	 * The date field that stands for the moment of the run.
	 */
	public const TODAY = 'TODAY';

	/**
	 * The moment `TODAY` stands for in the read under way: one moment for every object of it.
	 *
	 * @var DateTimeInterface|null
	 */
	private ?DateTimeInterface $moment = null;

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader              $reader   Reads the section's objects with the caller's rights.
	 * @param ReportRelationPaths|null     $paths    Fills a date read through a relation (`<relation>.<field>`); without it such a date is refused.
	 * @param ReportWorkdaysInterface|null $workdays Counts working days, for DATEDIFF_WORKDAYS.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly ?ReportRelationPaths $paths = null,
		private readonly ?ReportWorkdaysInterface $workdays = null,
	) {
	}//end __construct()

	/**
	 * The average of `later - earlier` over the section's objects, in the unit; null when no object has both.
	 *
	 * The call carries the section filter narrowed to the period (`filter`) and the
	 * DATEDIFF arguments (`args`): the two date fields and the unit; for `workdays`,
	 * also the `calendar` slug or null.
	 *
	 * @param ReportSectionSource                                                                     $source Where the section counts.
	 * @param array{filter: array<string, mixed>, args: array{later: string, earlier: string, unit: string}} $call   The filter and the arguments.
	 *
	 * @return float|null
	 *
	 * @throws InvalidArgumentException When the unit is unknown, the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function average(ReportSectionSource $source, array $call): float|null {
		$dates = $call['args'];
		$span  = new ReportValueSpan(source: $source, read: ['filter' => $call['filter'], 'value' => ['dates' => $dates]]);
		if ($span->inWorkdays() === true) {
			return self::mean(values: $this->workdayValues(span: $span, calendar: ($dates['calendar'] ?? null)));
		}

		return self::mean(values: $this->values(span: $span));
	}//end average()

	/**
	 * The working days from `earlier` to `later` on every object of the span that has both dates.
	 *
	 * The calendar is resolved at every render, so a holiday an administrator
	 * adds counts from the next report on. `TODAY` is the read's moment, as in values().
	 *
	 * @param ReportValueSpan $span     The source, filter and the two date fields.
	 * @param string|null     $calendar The calendar's slug, or null for the default one.
	 *
	 * @return array<int, float> The counts, in the objects' order.
	 *
	 * @throws InvalidArgumentException When no working calendar is available here.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function workdayValues(ReportValueSpan $span, string|null $calendar): array {
		if ($this->workdays === null) {
			throw new InvalidArgumentException('DATEDIFF_WORKDAYS needs a working calendar, which is not available here');
		}

		$between = $this->workdays->counter(calendar: $calendar);

		$this->moment = $this->now();
		$values       = [];
		foreach ($this->objectRows(span: $span) as $row) {
			$later   = $this->dateInRead(row: $row, field: $span->later());
			$earlier = $this->dateInRead(row: $row, field: $span->earlier());
			if ($later !== null && $earlier !== null) {
				$values[] = (float) $between($later, $earlier);
			}
		}

		return $values;
	}//end workdayValues()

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

		return (array_sum($values) / (float) count($values));
	}//end mean()

	/**
	 * One value per object of the span: a numeric field's value, or `later - earlier` in the unit.
	 *
	 * The objects are read with the caller's rights: a schema or property the caller may
	 * not read is refused by the row reader. An object without the field, or without either date, gives no value. `TODAY`
	 * as a date field is the moment of the run, so `DATEDIFF(TODAY, startedAt)` is an age.
	 *
	 * @param ReportValueSpan $span The source, filter and the field or the dates.
	 *
	 * @return array<int, float> The values, in the objects' order.
	 *
	 * @throws InvalidArgumentException When the unit is unknown, the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function values(ReportValueSpan $span): array {
		$divisor = self::divisor(span: $span);
		$this->moment = $this->now();

		$values = [];
		foreach ($this->objectRows(span: $span) as $row) {
			$value = $this->valueOf(span: $span, row: $row);
			if ($value !== null) {
				$values[] = ($value / $divisor);
			}
		}

		return $values;
	}//end values()

	/**
	 * The span's objects with the fields it reads, read with the caller's rights.
	 *
	 * @param ReportValueSpan $span The source, filter and the fields to read.
	 *
	 * @return iterable<int, array<string, mixed>>
	 */
	private function objectRows(ReportValueSpan $span): iterable {
		$objects = new ReportRelationSource(...$this->reader->pair(registerRef: $span->source->register, schemaRef: $span->source->schema));
		return $this->rows(source: $objects, read: ['filter' => $span->filter, 'fields' => $span->readFields()]);
	}//end objectRows()

	/**
	 * The `rank`th percentile of a field or a date difference over the section's objects.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $read   `{filter, value: {field} or {dates}, rank}`.
	 *
	 * @return float|null Null when no object has a value.
	 *
	 * @throws InvalidArgumentException When neither a field nor two dates are named.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function percentileFor(ReportSectionSource $source, array $read): ?float {
		$values = $this->values(span: self::namedSpan(source: $source, read: $read));
		return (new ReportDistribution())->percentile(values: $values, rank: (float)($read['rank'] ?? 50));
	}//end percentileFor()

	/**
	 * The count of the section's objects per bucket of a field or a date difference.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $read   `{filter, value: the section, with its field or dates and its buckets}`.
	 *
	 * @return array<int, array{key: string, value: int}>
	 *
	 * @throws InvalidArgumentException When nothing is named, or the bounds are not ascending numbers.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function histogramFor(ReportSectionSource $source, array $read): array {
		$distribution = new ReportDistribution();
		$bounds = $distribution->bounds(bounds: ($read['value']['buckets'] ?? null));
		$span = self::namedSpan(source: $source, read: $read);

		$values = $this->values(span: $span);
		if ($span->field() === null) {
			// A date difference counts in whole units: an age of 7.2 days is 7 days old.
			return $distribution->wholeHistogram(values: $values, bounds: $bounds);
		}

		return $distribution->histogram(values: $values, bounds: $bounds);
	}//end histogramFor()

	/**
	 * The span to read, once it names a field or two dates.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $read   `{filter, value}`.
	 *
	 * @return ReportValueSpan
	 *
	 * @throws InvalidArgumentException When neither a field nor two dates are named.
	 */
	private static function namedSpan(ReportSectionSource $source, array $read): ReportValueSpan {
		$span = new ReportValueSpan(source: $source, read: $read);
		if ($span->names() === false) {
			throw new InvalidArgumentException('Name a `field`, or `dates` with `later` and `earlier`');
		}

		return $span;
	}//end namedSpan()

	/**
	 * What one value is divided by: 1 for a field, the unit's seconds for a date difference.
	 *
	 * @param ReportValueSpan $span The span.
	 *
	 * @return float
	 *
	 * @throws InvalidArgumentException When the unit is unknown.
	 */
	private static function divisor(ReportValueSpan $span): float {
		if ($span->field() !== null) {
			return 1.0;
		}

		return $span->seconds();
	}//end divisor()

	/**
	 * The moment of a read, taken once at its start.
	 *
	 * @return DateTimeInterface
	 *
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	protected function now(): DateTimeInterface {
		return ReportMoment::now();
	}//end now()

	/**
	 * One object's value: its numeric field, or its date difference in seconds.
	 *
	 * @param ReportValueSpan      $span The span.
	 * @param array<string, mixed> $row  The rendered object.
	 *
	 * @return float|null
	 */
	private function valueOf(ReportValueSpan $span, array $row): ?float {
		$field = $span->field();
		if ($field === null) {
			$later = $this->dateInRead(row: $row, field: $span->later());
			return self::between(to: $later, from: $this->dateInRead(row: $row, field: $span->earlier()));
		}

		$value = ReportRowFields::valueOf(row: $row, field: $field);
		if (is_numeric($value) === true) {
			return (float)$value;
		}

		return null;
	}//end valueOf()

	/**
	 * The section's objects, with a date read through a relation filled in.
	 *
	 * @param ReportRelationSource                                      $source The register and schema.
	 * @param array{filter: array<string, mixed>, fields: list<string>} $read   The section filter, narrowed to the
	 *                                                                         period, and the date fields.
	 *
	 * @return iterable<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When a date is read through a relation and no relation reader is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function rows(ReportRelationSource $source, array $read): iterable {
		$reading = $source->reading(fields: $read['fields']);
		if ($reading->paths() === []) {
			return $this->reader->rows(register: $reading->register, schema: $reading->schema, filter: $read['filter'], fields: $read['fields']);
		}

		if ($this->paths === null) {
			throw new InvalidArgumentException('DATEDIFF over a relation is not available here');
		}

		$fields = $this->paths->sourceFields(fields: $read['fields']);
		$rows = $this->reader->rows(register: $reading->register, schema: $reading->schema, filter: $read['filter'], fields: $fields);
		return $this->paths->fill(source: $reading, rows: iterator_to_array($rows, false));
	}//end rows()

	/**
	 * Seconds from `earlier` to `later` on one object, or null when either is missing or unreadable.
	 *
	 * @param array<string, mixed>                  $row   The rendered object.
	 * @param array{later: string, earlier: string} $dates The later and the earlier date's field.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function difference(array $row, array $dates): ?float {
		return self::between(to: self::dateOf(row: $row, field: $dates['later']), from: self::dateOf(row: $row, field: $dates['earlier']));
	}//end difference()

	/**
	 * Seconds from one moment to another, or null when either is missing.
	 *
	 * @param DateTimeInterface|null $to   The later moment.
	 * @param DateTimeInterface|null $from The earlier moment.
	 *
	 * @return float|null
	 */
	private static function between(DateTimeInterface|null $to, DateTimeInterface|null $from): float|null {
		if ($to === null || $from === null) {
			return null;
		}

		return (float)($to->getTimestamp() - $from->getTimestamp());
	}//end between()

	/**
	 * The moment a date field holds on one object in the read under way; `TODAY` is the read's moment.
	 *
	 * @param array<string, mixed> $row   The rendered object.
	 * @param string               $field The date field, or `TODAY`.
	 *
	 * @return DateTimeInterface|null
	 *
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	private function dateInRead(array $row, string $field): ?DateTimeInterface {
		if ($field === self::TODAY) {
			return ($this->moment ?? $this->now());
		}

		return self::moment(value: ReportRowFields::valueOf(row: $row, field: $field));
	}//end dateInRead()

	/**
	 * The moment a date field holds on one object; `TODAY` is now.
	 *
	 * @param array<string, mixed> $row   The rendered object.
	 * @param string               $field The date field, or `TODAY`.
	 *
	 * @return DateTimeInterface|null
	 */
	private static function dateOf(array $row, string $field): ?DateTimeInterface {
		if ($field === self::TODAY) {
			return ReportMoment::now();
		}

		return self::moment(value: ReportRowFields::valueOf(row: $row, field: $field));
	}//end dateOf()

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
