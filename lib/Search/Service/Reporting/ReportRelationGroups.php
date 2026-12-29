<?php

/**
 * OpenRegister ReportRelationGroups
 *
 * Counts a grouped section per value of a related object's field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A grouped section whose `groupBy` is a relation path, counted over the rows.
 *
 * The related objects are read once per section (ReportRelationPaths). An
 * object without a readable related value counts under `unknown`.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportRelationGroups {

	/**
	 * The group an object without a readable related value counts under.
	 */
	public const UNKNOWN = 'unknown';

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader     $reader Reads the section's objects with the caller's rights.
	 * @param ReportRelationPaths $paths  Fills the relation path on those objects.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly ReportRelationPaths $paths,
	) {
	}//end __construct()

	/**
	 * Whether a section's `groupBy` is a relation path this class counts.
	 *
	 * A dotted field counts as a relation path only when its first segment is a relation
	 * property of the source schema, one with a `$ref`; a nested object property such as
	 * `address.city` is grouped by the aggregation runner.
	 *
	 * @param string $groupBy The field the section groups by.
	 * @param Schema $schema  The section's source schema.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the name, without state.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function groupsBy(string $groupBy, Schema $schema): bool {
		$parts = ReportRelationPaths::split(field: $groupBy);
		if ($parts === null) {
			return false;
		}

		$definition = ($schema->getProperties()[$parts['relation']] ?? null);
		$ref = null;
		if (is_array($definition) === true) {
			$ref = ($definition['$ref'] ?? null);
		}

		return is_string($ref) === true && trim($ref) !== '';
	}//end groupsBy()

	/**
	 * Whether a section's `groupBy` is a relation path of the section's own source schema.
	 *
	 * @param ReportSectionSource $source  Where the section counts.
	 * @param string              $groupBy The field the section groups by.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the name, without state.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function readsPath(ReportSectionSource $source, string $groupBy): bool {
		if (ReportRelationPaths::split(field: $groupBy) === null) {
			return false;
		}

		[, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);

		return self::groupsBy(groupBy: $groupBy, schema: $schema);
	}//end readsPath()

	/**
	 * The count per value of the section's relation path, as `[{key, value}]`, keys sorted, `unknown` last.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{section, filter}`: the section, whose `groupBy` is a relation path,
	 *                                     and the source filter narrowed to the period.
	 *
	 * @return list<array{key: string, value: int}>
	 *
	 * @throws InvalidArgumentException When the section asks for another metric than a count.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the source schema or relation.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function groups(ReportSectionSource $source, array $call): array {
		$metric = (string)($call['section']['metric'] ?? AggregationQuery::METRIC_COUNT);
		if ($metric !== AggregationQuery::METRIC_COUNT) {
			throw new InvalidArgumentException('A section grouped by a relation path counts objects; its metric must be "count"');
		}

		$path = (string)$call['section']['groupBy'];
		$counts = [];
		foreach ($this->filledRows(source: $source, read: ['path' => $path, 'filter' => $call['filter']]) as $row) {
			$key = self::groupKey(value: ($row[$path] ?? null));
			$counts[$key] = (($counts[$key] ?? 0) + 1);
		}

		return self::sorted(counts: $counts);
	}//end groups()

	/**
	 * The section's objects with the relation path filled in.
	 *
	 * @param ReportSectionSource                           $source Where the section counts.
	 * @param array{path: string, filter: array<string, mixed>} $read The relation path and the filter.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function filledRows(ReportSectionSource $source, array $read): array {
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$fields = $this->paths->sourceFields(fields: [$read['path']]);
		$rows = iterator_to_array($this->reader->rows(register: $register, schema: $schema, filter: $read['filter'], fields: $fields), false);

		return $this->paths->fill(source: (new ReportRelationSource(register: $register, schema: $schema))->reading(fields: [$read['path']]), rows: $rows);
	}//end filledRows()

	/**
	 * The counts as `[{key, value}]`, keys sorted, `unknown` last.
	 *
	 * @param array<string|int, int> $counts The count per key.
	 *
	 * @return list<array{key: string, value: int}>
	 */
	private static function sorted(array $counts): array {
		$unknown = ($counts[self::UNKNOWN] ?? null);
		unset($counts[self::UNKNOWN]);
		ksort($counts, SORT_STRING);
		if ($unknown !== null) {
			$counts[self::UNKNOWN] = $unknown;
		}

		return array_map(
			static fn (int|string $key, int $count): array => ['key' => (string)$key, 'value' => $count],
			array_keys($counts),
			array_values($counts)
		);
	}//end sorted()

	/**
	 * The group a related value counts under; empty and non-scalar values are `unknown`.
	 *
	 * @param mixed $value The related value.
	 *
	 * @return string
	 */
	private static function groupKey(mixed $value): string {
		if (is_bool($value) === true) {
			return var_export($value, true);
		}

		if (is_scalar($value) === false || (string)$value === '') {
			return self::UNKNOWN;
		}

		return (string)$value;
	}//end groupKey()
}//end class
