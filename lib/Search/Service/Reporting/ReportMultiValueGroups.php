<?php

/**
 * The note a grouped report section carries when an object can count in several groups.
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

use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;

/**
 * Says when a grouped section's totals may exceed its number of objects.
 *
 * The aggregation runner counts an object under each element of an array
 * property it groups on, so `themes: [a, b]` counts once for `a` and once for
 * `b`. Summing such a section's rows gives more than the number of objects,
 * and a reader has to be told so.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportMultiValueGroups {
	/**
	 * The note, in the report's language.
	 *
	 * @var string
	 */
	public const NOTE = 'Totals may exceed the number of objects: an object with several values counts under each of them.';

	/**
	 * Constructor.
	 *
	 * @param AggregationControllerServices $services The aggregation runner, which finds the section's schema to read its property types.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Whether a grouped section groups on an array property, in its rows or its columns.
	 *
	 * @param ReportSectionSource  $source  The section's register and schema.
	 * @param array<string, mixed> $section The section definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function applies(ReportSectionSource $source, array $section): bool {
		$fields = self::groupFields(section: $section);
		if ($fields === []) {
			return false;
		}

		$properties = $this->services->runner->findSchema(schemaRef: $source->schema, registerRef: $source->register)->getProperties();
		foreach ($fields as $field) {
			if (($properties[$field]['type'] ?? null) === 'array') {
				return true;
			}
		}

		return false;
	}//end applies()

	/**
	 * The fields a grouped section groups on, or none for another type or a section summing nested items,
	 * where every item is one input row.
	 *
	 * @param array<string, mixed> $section The section definition.
	 *
	 * @return array<int, string>
	 */
	private static function groupFields(array $section): array {
		if ((string)($section['type'] ?? 'grouped') !== 'grouped' || array_intersect_key($section, ReportNestedSums::KEYS) !== []) {
			return [];
		}

		return array_values(array_filter([($section['groupBy'] ?? null), ($section['columnBy'] ?? null)], 'is_string'));
	}//end groupFields()
}//end class
