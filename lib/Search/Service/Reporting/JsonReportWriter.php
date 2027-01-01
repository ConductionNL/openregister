<?php

/**
 * Writes a rendered report as JSON, for app screens and dashboard widgets.
 *
 * The shape is stable and documented in openspec/specs/rapportage-bi-export:
 *
 *   {
 *     "version": 1,
 *     "title": "...", "description": "...", "organisation": "...", "generated": "<ISO 8601>",
 *     "sections": [
 *       {
 *         "title": "...", "period": "<period label>", "type": "total|grouped|series|metric|audit-chain",
 *         "groups": [{"key": "...", "value": 12}],
 *         "table": {"columns": [...], "rows": [[...]]},   // only for a pivot or several metrics
 *         "metric": {"value": 1.5, "decimals": 1, "unit": "%", "level": "...", "thresholds": [...]},  // only for a metric
 *         "forecast": {"method": "linear", "periods": 3, "note": "..."},  // only for a series with a forecast;
 *                                                                         // its projected groups carry "forecast": true
 *         "auditChain": {"valid": true, "entriesVerified": 12, "brokenAt": null, "range": {"from": 1, "to": 40}}  // only for an audit-chain section
 *       }
 *     ]
 *   }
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

/**
 * Turns a report's resolved sections into the JSON document apps read.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class JsonReportWriter {
	/**
	 * The version of the document's shape; raised only when a key is removed or changes meaning.
	 *
	 * @var int
	 */
	public const VERSION = 1;

	/**
	 * Write the report.
	 *
	 * @param array<string, mixed> $dashboard The report payload: title, description, category, generated.
	 * @param array<int, array{widget: array, data: array|null}> $resolvedWidgets The sections with their data.
	 *
	 * @return string The JSON document.
	 *
	 * @throws \JsonException When a value cannot be encoded.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function write(array $dashboard, array $resolvedWidgets): string {
		$sections = [];
		foreach ($resolvedWidgets as $resolved) {
			$sections[] = $this->section(widget: $resolved['widget'], data: ($resolved['data'] ?? []));
		}

		return json_encode(
			$this->document(dashboard: $dashboard, sections: $sections),
			(JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)
		);
	}//end write()

	/**
	 * The document around the sections.
	 *
	 * @param array<string, mixed> $dashboard The report payload.
	 * @param array<int, array<string, mixed>> $sections The built sections.
	 *
	 * @return array<string, mixed>
	 */
	private function document(array $dashboard, array $sections): array {
		return [
			'version' => self::VERSION,
			'title' => (string)($dashboard['titel'] ?? $dashboard['title'] ?? ''),
			'description' => (string)($dashboard['beschrijving'] ?? ''),
			'organisation' => (string)($dashboard['category'] ?? ''),
			'generated' => (string)($dashboard['generated'] ?? ''),
			'sections' => $sections,
		];
	}//end document()

	/**
	 * One section as the document holds it.
	 *
	 * @param array<string, mixed>      $widget The section's widget: key, title, subtitle (the period), type, and comparison for a comparison block.
	 * @param array<string, mixed>|null $data   The section's data: groups, and a table or a metric when it has one.
	 *
	 * @return array<string, mixed>
	 */
	private function section(array $widget, ?array $data): array {
		$section = [
			'key'    => (string)($widget['key'] ?? ''),
			'title'  => (string)($widget['title'] ?? ''),
			'period' => (string)($widget['subtitle'] ?? ''),
			'type'   => (string)($widget['type'] ?? ''),
			'groups' => array_values((array)($data['groups'] ?? [])),
		];

		foreach (['table', 'metric', 'forecast', 'auditChain'] as $extra) {
			if (is_array($data[$extra] ?? null) === true) {
				$section[$extra] = $data[$extra];
			}
		}

		return $this->withComparison(section: $section, widget: $widget);
	}//end section()

	/**
	 * The section with the comparison its block is, so a widget can pick it by key and period.
	 *
	 * @param array<string, mixed> $section The built section.
	 * @param array<string, mixed> $widget  The section's widget.
	 *
	 * @return array<string, mixed>
	 */
	private function withComparison(array $section, array $widget): array {
		$comparison = (string)($widget['comparison'] ?? '');
		if ($comparison !== '') {
			$section['comparison'] = $comparison;
		}

		return $section;
	}//end withComparison()
}//end class
