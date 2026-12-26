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
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Averages a per-object date difference with the caller's rights.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportDateDifference {
	/**
	 * Constructor.
	 *
	 * @param ReportRowReader          $reader Reads the section's objects with the caller's rights.
	 * @param ReportRelationPaths|null $paths  Fills a date read through a relation (`<relation>.<field>`); without it such a date is refused.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly ?ReportRelationPaths $paths = null,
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
		$unitSeconds = (ReportMetricExpression::DATEDIFF_UNITS[$dates['unit']] ?? null);
		if ($unitSeconds === null) {
			throw new InvalidArgumentException('Unknown DATEDIFF unit "'.$dates['unit'].'"');
		}

		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);

		$sum = 0.0;
		$count = 0;
		foreach ($this->rows(register: $register, schema: $schema, filter: $filter, fields: [$dates['later'], $dates['earlier']]) as $row) {
			$seconds = self::difference(row: $row, later: $dates['later'], earlier: $dates['earlier']);
			if ($seconds !== null) {
				$sum += $seconds;
				$count++;
			}
		}

		if ($count === 0) {
			return null;
		}

		return ($sum / (float) $count / (float) $unitSeconds);
	}//end average()

	/**
	 * The section's objects, with a date read through a relation filled in.
	 *
	 * @param Register             $register The register.
	 * @param Schema               $schema   The schema.
	 * @param array<string, mixed> $filter   The section filter, narrowed to the period.
	 * @param list<string>         $fields   The two date fields.
	 *
	 * @return iterable<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When a date is read through a relation and no relation reader is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the field name.
	 */
	private function rows(Register $register, Schema $schema, array $filter, array $fields): iterable {
		$paths = array_filter($fields, static fn (string $field): bool => ReportRelationPaths::split(field: $field) !== null);
		if ($paths === []) {
			return $this->reader->rows(register: $register, schema: $schema, filter: $filter, fields: $fields);
		}

		if ($this->paths === null) {
			throw new InvalidArgumentException('DATEDIFF over a relation is not available here');
		}

		$rows = $this->reader->rows(register: $register, schema: $schema, filter: $filter, fields: $this->paths->sourceFields(fields: $fields));
		return $this->paths->fill(register: $register, schema: $schema, rows: iterator_to_array($rows, false), fields: $fields);
	}//end rows()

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
