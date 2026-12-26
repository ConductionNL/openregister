<?php

/**
 * OpenRegister Woo Annual Widgets
 *
 * The dashboard and table widgets of the Woo annual report.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Lays out the Woo annual report: its dashboard header and its four table
 * widgets (per category, timeliness, the previous year side by side, the documents).
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
final class TransparencyAnnualWidgets {
	/**
	 * The column headers of the per-category table.
	 *
	 * @var array<int, string>
	 */
	private const CATEGORY_COLUMNS = [
		'Informatiecategorie',
		'Totaal',
		'Op tijd',
		'Te laat',
		'Nog niet gepubliceerd',
		'Waarvan termijn verstreken',
		'Zonder termijn gepubliceerd',
		'Tijdig (%)',
	];

	/**
	 * The figure each per-category column shows, in column order.
	 *
	 * @var array<int, string>
	 */
	private const CATEGORY_ROW_FIELDS = [
		'category',
		'total',
		'onTime',
		'late',
		'notPublished',
		'overdue',
		'publishedWithoutDeadline',
		'compliance',
	];

	/**
	 * The dashboard header of one year's report.
	 *
	 * @param TransparencyReportRequest     $request The report request.
	 * @param array<string, mixed> $byYear  The register, the schema and the documents by year.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function header(TransparencyReportRequest $request, array $byYear): array {
		return [
			'titel' => 'Woo-jaarrapportage '.$request->year,
			'beschrijving' => sprintf('Register %s, schema %s', $byYear['register'], $byYear['schema']),
			'category' => '',
			'generated' => $request->today->format(DATE_ATOM),
		];
	}//end header()

	/**
	 * The report's four widgets, each with its data.
	 *
	 * @param int                  $year    The report year.
	 * @param array<string, mixed> $figures The `current` and `previous` year's figures and the year's `documents`.
	 *
	 * @return array<int, array{widget: array<string, string>, data: array<string, mixed>}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function widgets(int $year, array $figures): array {
		$widgets = [];
		foreach ($this->sections(year: $year, figures: $figures) as [$title, $subtitle, $data]) {
			$widgets[] = ['widget' => ['title' => $title, 'subtitle' => $subtitle, 'type' => 'table'], 'data' => $data];
		}

		return $widgets;
	}//end widgets()

	/**
	 * Each widget's title, subtitle and data, in report order.
	 *
	 * @param int                  $year    The report year.
	 * @param array<string, mixed> $figures The `current` and `previous` year's figures and the year's `documents`.
	 *
	 * @return array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private function sections(int $year, array $figures): array {
		$current = $figures['current'];
		return [
			['Documenten per informatiecategorie', (string)$year, ['table' => $this->categoryTable(figures: $current)]],
			['Tijdigheid', (string)$year, ['groups' => $this->timelinessGroups(totals: $current['totals'])]],
			['Vergelijking met het vorige jaar', ($year - 1).' en '.$year, ['table' => $this->trendTable(figures: $figures, year: $year)]],
			['Documenten', (string)$year, ['table' => $this->documentTable(documents: $figures['documents'])]],
		];
	}//end sections()

	/**
	 * The per-category table, the totals as its last row.
	 *
	 * @param array<string, mixed> $figures One year's figures.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 */
	private function categoryTable(array $figures): array {
		$rows = [];
		foreach (array_merge($figures['categories'], [$figures['totals']]) as $row) {
			$rows[] = array_map(static fn (string $field): mixed => $row[$field], self::CATEGORY_ROW_FIELDS);
		}

		return ['columns' => self::CATEGORY_COLUMNS, 'rows' => $rows];
	}//end categoryTable()

	/**
	 * The timeliness figures of the year's totals, one group per status.
	 *
	 * @param array<string, mixed> $totals The year's totals.
	 *
	 * @return array<int, array{key: string, value: mixed}>
	 */
	private function timelinessGroups(array $totals): array {
		return [
			['key' => 'Documenten', 'value' => $totals['total']],
			['key' => 'Op tijd gepubliceerd', 'value' => $totals['onTime']],
			['key' => 'Te laat gepubliceerd', 'value' => $totals['late']],
			['key' => 'Nog niet gepubliceerd', 'value' => $totals['notPublished']],
			['key' => 'Waarvan termijn verstreken', 'value' => $totals['overdue']],
			['key' => 'Zonder termijn gepubliceerd', 'value' => $totals['publishedWithoutDeadline']],
			['key' => 'Tijdig (%)', 'value' => ($totals['compliance'] ?? '-')],
		];
	}//end timelinessGroups()

	/**
	 * The year and the year before side by side, per category and in total.
	 *
	 * A category the previous year did not have counts as zero there.
	 *
	 * @param array<string, mixed> $figures The `current` and `previous` year's figures.
	 * @param int                  $year    The report year.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 */
	private function trendTable(array $figures, int $year): array {
		$before  = $this->rowsByCategory(figures: $figures['previous']);
		$current = $figures['current'];
		$rows    = [];
		foreach (array_merge($current['categories'], [$current['totals']]) as $row) {
			$was    = ($before[$row['category']] ?? ['total' => 0, 'compliance' => null]);
			$rows[] = [$row['category'], $was['total'], $row['total'], ($row['total'] - $was['total']), $was['compliance'], $row['compliance']];
		}

		return ['columns' => $this->trendColumns(year: $year), 'rows' => $rows];
	}//end trendTable()

	/**
	 * One year's category rows and totals row, by category label.
	 *
	 * @param array<string, mixed> $figures One year's figures.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function rowsByCategory(array $figures): array {
		$rows = [];
		foreach (array_merge($figures['categories'], [$figures['totals']]) as $row) {
			$rows[$row['category']] = $row;
		}

		return $rows;
	}//end rowsByCategory()

	/**
	 * The column headers of the year-on-year table.
	 *
	 * @param int $year The report year.
	 *
	 * @return array<int, string>
	 */
	private function trendColumns(int $year): array {
		return [
			'Informatiecategorie',
			'Totaal '.($year - 1),
			'Totaal '.$year,
			'Verschil',
			'Tijdig '.($year - 1).' (%)',
			'Tijdig '.$year.' (%)',
		];
	}//end trendColumns()

	/**
	 * The year's documents, by deadline then title.
	 *
	 * @param array<int, array<string, mixed>> $documents The judged documents.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, string>>}
	 */
	private function documentTable(array $documents): array {
		usort($documents, static fn (array $a, array $b): int => [($a['deadline'] ?? ''), $a['title']] <=> [($b['deadline'] ?? ''), $b['title']]);
		$rows = [];
		foreach ($documents as $document) {
			$rows[] = [
				$document['identifier'],
				$document['title'],
				implode(', ', array_column($document['categories'], 'label')),
				($document['deadline'] ?? ''),
				($document['publicationDate'] ?? ''),
				TransparencyComplianceReport::STATUSES[$document['status']],
			];
		}

		return ['columns' => ['Kenmerk', 'Titel', 'Informatiecategorie', 'Wettelijke termijn', 'Publicatiedatum', 'Status'], 'rows' => $rows];
	}//end documentTable()
}//end class
