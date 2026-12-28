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

/**
 * Averages a per-object date difference with the caller's rights.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportDateDifference {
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
	 * The call carries the section filter narrowed to the period (`filter`) and the
	 * DATEDIFF arguments (`args`): the two date fields and the unit.
	 *
	 * @param ReportSectionSource                                                                     $source Where the section counts.
	 * @param array{filter: array<string, mixed>, args: array{later: string, earlier: string, unit: string}} $call   The filter and the arguments.
	 *
	 * @return float|null
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a date property.
	 * @throws InvalidArgumentException When the unit is unknown, the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function average(ReportSectionSource $source, array $call): float|null {
		$dates       = $call['args'];
		$unitSeconds = self::unitSeconds(unit: $dates['unit']);

		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);

		$rows = $this->reader->rows(register: $register, schema: $schema, filter: $call['filter'], fields: [$dates['later'], $dates['earlier']]);
		$mean = self::meanSeconds(rows: $rows, dates: $dates);
		if ($mean === null) {
			return null;
		}

		return ($mean / (float) $unitSeconds);
	}//end average()

	/**
	 * The seconds in one DATEDIFF unit.
	 *
	 * @param mixed $unit The unit's name.
	 *
	 * @return int|float The seconds.
	 *
	 * @throws InvalidArgumentException When the unit is unknown.
	 */
	private static function unitSeconds(mixed $unit): int|float {
		$unitSeconds = (ReportMetricExpression::DATEDIFF_UNITS[$unit] ?? null);
		if ($unitSeconds === null) {
			throw new InvalidArgumentException('Unknown DATEDIFF unit "'.$unit.'"');
		}

		return $unitSeconds;
	}//end unitSeconds()

	/**
	 * The mean difference in seconds over the rows that have both dates, or null when none has.
	 *
	 * @param iterable<array<string, mixed>>      $rows  The rows.
	 * @param array{later: string, earlier: string} $dates The later and the earlier date property.
	 *
	 * @return float|null
	 */
	private static function meanSeconds(iterable $rows, array $dates): float|null {
		$sum   = 0.0;
		$count = 0;
		foreach ($rows as $row) {
			$seconds = self::difference(row: $row, dates: $dates);
			if ($seconds !== null) {
				$sum += $seconds;
				$count++;
			}
		}

		if ($count === 0) {
			return null;
		}

		return ($sum / (float) $count);
	}//end meanSeconds()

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
		$to   = self::moment(value: ReportRowFields::valueOf(row: $row, field: $dates['later']));
		$from = self::moment(value: ReportRowFields::valueOf(row: $row, field: $dates['earlier']));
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
