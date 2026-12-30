<?php

/**
 * The rows of the `apiConformance` report data source: one row per NL GOV rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

/**
 * Turns a judged API document into the flat rows a report template counts and lists.
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */
final class ApiConformanceRows {
	/**
	 * One row per rule of a judged document.
	 *
	 * @param array<string, mixed> $report     The judged document, as `NlGovConformanceReport::build` returns it.
	 * @param string|null          $registerId The register the document was judged for, or null for the combined document.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	public static function fromReport(array $report, ?string $registerId=null): array {
		$rows = [];
		foreach (($report['rules'] ?? []) as $rule) {
			$rows[] = [
				'id'           => $rule['id'],
				'title'        => $rule['title'],
				'level'        => $rule['kind'],
				'result'       => $rule['result'],
				'findingCount' => count($rule['findings'] ?? []),
				'findings'     => self::findingsText(findings: ($rule['findings'] ?? [])),
				'deviation'    => (string)($rule['deviation'] ?? ''),
				'ruleset'      => (string)($report['ruleset'] ?? ''),
				'probedAt'     => (string)($report['probedAt'] ?? ''),
				'registerId'   => $registerId,
			];
		}

		return $rows;
	}//end fromReport()

	/**
	 * The findings of a rule as lines of `path: message`, for a report column.
	 *
	 * @param list<array{path: string, message: string}> $findings The findings.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	private static function findingsText(array $findings): string {
		return implode("\n", array_map(static fn (array $finding): string => $finding['path'].': '.$finding['message'], $findings));
	}//end findingsText()
}//end class
