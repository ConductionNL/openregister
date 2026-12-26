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
		$values = $this->values(source: $source, filter: $filter, field: null, dates: $dates);
		if ($values === []) {
			return null;
		}

		return (array_sum($values) / (float) count($values));
	}//end average()

	/**
	 * One value per object of the section: a numeric field's value, or `later - earlier` in the unit.
	 *
	 * An object without the field, or without either date, gives no value. `TODAY`
	 * as a date field is the moment of the run, so `DATEDIFF(TODAY, startedAt)` is an age.
	 *
	 * @param ReportSectionSource                                       $source Where the section counts.
	 * @param array<string, mixed>                                      $filter The section filter, narrowed to the period.
	 * @param string|null                                               $field  The numeric field, or null for a date difference.
	 * @param array{later?: string, earlier?: string, unit?: string}    $dates  The two fields and the unit when `$field` is null.
	 *
	 * @return array<int, float> The values, in the objects' order.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a field.
	 * @throws InvalidArgumentException When the unit is unknown, the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function values(ReportSectionSource $source, array $filter, ?string $field, array $dates): array {
		$unitSeconds = 1;
		$fields = [$field];
		if ($field === null) {
			$unitSeconds = (ReportMetricExpression::DATEDIFF_UNITS[($dates['unit'] ?? 'days')] ?? null);
			if ($unitSeconds === null) {
				throw new InvalidArgumentException('Unknown DATEDIFF unit "'.(string)($dates['unit'] ?? '').'"');
			}

			$fields = [(string)($dates['later'] ?? ''), (string)($dates['earlier'] ?? '')];
		}

		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$read = array_values(array_filter($fields, static fn (?string $name): bool => $name !== null && $name !== self::TODAY));

		$values = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $filter, fields: $read) as $row) {
			$value = self::valueOf(row: $row, field: $field, dates: $dates);
			if ($value !== null) {
				$values[] = ($value / (float) $unitSeconds);
			}
		}

		return $values;
	}//end values()

	/**
	 * The `rank`th percentile of a field or a date difference over the section's objects.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $filter The section filter, narrowed to the period.
	 * @param string|null          $field  The numeric field, or null for `$dates`.
	 * @param array<string, mixed> $dates  `{later, earlier, unit}` when `$field` is null.
	 * @param float                $rank   The percentile, 0 to 100.
	 *
	 * @return float|null Null when no object has a value.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function percentile(ReportSectionSource $source, array $filter, ?string $field, array $dates, float $rank): ?float {
		$values = $this->values(source: $source, filter: $filter, field: $field, dates: $dates);
		return (new ReportDistribution())->percentile(values: $values, rank: $rank);
	}//end percentile()

	/**
	 * The count of the section's objects per bucket of a field or a date difference.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $filter  The section filter, narrowed to the period.
	 * @param string|null          $field   The numeric field, or null for `$dates`.
	 * @param array<string, mixed> $dates   `{later, earlier, unit}` when `$field` is null.
	 * @param mixed                $buckets The section's ascending upper bounds.
	 *
	 * @return array<int, array{key: string, value: int}>
	 *
	 * @throws InvalidArgumentException When the bounds are not ascending numbers.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function histogram(ReportSectionSource $source, array $filter, ?string $field, array $dates, mixed $buckets): array {
		$distribution = new ReportDistribution();
		$bounds = $distribution->bounds(bounds: $buckets);
		$values = $this->values(source: $source, filter: $filter, field: $field, dates: $dates);

		return $distribution->histogram(values: $values, bounds: $bounds);
	}//end histogram()

	/**
	 * One object's value: its numeric field, or its date difference in seconds.
	 *
	 * @param array<string, mixed>                                    $row   The rendered object.
	 * @param string|null                                             $field The numeric field, or null.
	 * @param array{later?: string, earlier?: string, unit?: string}  $dates The two date fields.
	 *
	 * @return float|null
	 */
	private static function valueOf(array $row, ?string $field, array $dates): ?float {
		if ($field === null) {
			return self::difference(row: $row, later: (string)($dates['later'] ?? ''), earlier: (string)($dates['earlier'] ?? ''));
		}

		$value = ReportRowFields::valueOf(row: $row, field: $field);
		if (is_int($value) === true || is_float($value) === true || (is_string($value) === true && is_numeric($value) === true)) {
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
		$to = self::dateOf(row: $row, field: $later);
		$from = self::dateOf(row: $row, field: $earlier);
		if ($to === null || $from === null) {
			return null;
		}

		return (float)($to->getTimestamp() - $from->getTimestamp());
	}//end difference()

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
