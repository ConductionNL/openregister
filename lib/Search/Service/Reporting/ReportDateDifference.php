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

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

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
	 * @param ReportRowReader $reader Reads the section's objects with the caller's rights.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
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
		$values = $this->values(span: new ReportValueSpan(source: $source, read: ['filter' => $filter, 'value' => ['dates' => $dates]]));
		if ($values === []) {
			return null;
		}

		return (array_sum($values) / (float) count($values));
	}//end average()

	/**
	 * One value per object of the span: a numeric field's value, or `later - earlier` in the unit.
	 *
	 * An object without the field, or without either date, gives no value. `TODAY`
	 * as a date field is the moment of the run, so `DATEDIFF(TODAY, startedAt)` is an age.
	 *
	 * @param ReportValueSpan $span The source, filter and the field or the dates.
	 *
	 * @return array<int, float> The values, in the objects' order.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a field.
	 * @throws InvalidArgumentException When the unit is unknown, the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function values(ReportValueSpan $span): array {
		$divisor = self::divisor(span: $span);
		$this->moment = $this->now();
		[$register, $schema] = $this->reader->pair(registerRef: $span->source->register, schemaRef: $span->source->schema);

		$values = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $span->filter, fields: $span->readFields()) as $row) {
			$value = $this->valueOf(span: $span, row: $row);
			if ($value !== null) {
				$values[] = ($value / $divisor);
			}
		}

		return $values;
	}//end values()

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

		$unit = $span->unit();
		return (float)(ReportMetricExpression::DATEDIFF_UNITS[$unit] ?? throw new InvalidArgumentException('Unknown DATEDIFF unit "'.$unit.'"'));
	}//end divisor()

	/**
	 * The moment of a read, taken once at its start.
	 *
	 * @return DateTimeInterface
	 */
	protected function now(): DateTimeInterface {
		return new DateTimeImmutable('now');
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
		return self::between(to: self::dateOf(row: $row, field: $later), from: self::dateOf(row: $row, field: $earlier));
	}//end difference()

	/**
	 * Seconds from one moment to another, or null when either is missing.
	 *
	 * @param DateTimeInterface|null $to   The later moment.
	 * @param DateTimeInterface|null $from The earlier moment.
	 *
	 * @return float|null
	 */
	private static function between(?DateTimeInterface $to, ?DateTimeInterface $from): ?float {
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
			return new DateTimeImmutable('now');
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
