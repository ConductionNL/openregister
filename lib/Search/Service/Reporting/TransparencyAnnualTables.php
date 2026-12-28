<?php

/**
 * TransparencyAnnualTables — the tables of the Woo annual report.
 *
 * Turns a year's compliance figures and judged documents into the widgets
 * the report writers read: the per-category table, the timeliness groups,
 * the year beside the one before, and the list of documents.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Builds the four resolved widgets of the Woo annual report from its figures.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
final class TransparencyAnnualTables {
	/**
	 * The category table's column headings.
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
	 * The figure of each category-table column, in column order.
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
	 * The four widgets of the annual report: categories, timeliness, the year-on-year trend and the documents.
	 *
	 * @param int                                                                  $year      The report year.
	 * @param array{current: array<string, mixed>, previous: array<string, mixed>} $figures   This year's and the previous year's figures.
	 * @param list<array<string, mixed>>                                           $documents This year's judged documents.
	 *
	 * @return array<int, array<string, mixed>> The resolved widgets.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function widgets(int $year, array $figures, array $documents): array {
		$current = $figures['current'];

		return [
			self::widget(heading: ['Documenten per informatiecategorie', (string)$year], data: ['table' => self::categoryTable(figures: $current)]),
			self::widget(heading: ['Tijdigheid', (string)$year], data: ['groups' => self::timelinessGroups(totals: $current['totals'])]),
			self::widget(
				heading: ['Vergelijking met het vorige jaar', ($year - 1).' en '.$year],
				data: ['table' => ['columns' => self::trendColumns(year: $year), 'rows' => self::trendRows(current: $current, previous: $figures['previous'])]]
			),
			self::widget(heading: ['Documenten', (string)$year], data: ['table' => self::documentTable(documents: $documents)]),
		];
	}//end widgets()

	/**
	 * One resolved widget.
	 *
	 * @param array{0: string, 1: string} $heading The title and the subtitle.
	 * @param array<string, mixed>        $data    Its data.
	 *
	 * @return array{widget: array<string, mixed>, data: array<string, mixed>}
	 */
	private static function widget(array $heading, array $data): array {
		return ['widget' => ['title' => $heading[0], 'subtitle' => $heading[1], 'type' => 'table'], 'data' => $data];
	}//end widget()

	/**
	 * The per-category table, the total last.
	 *
	 * @param array{categories: list<array<string, mixed>>, totals: array<string, mixed>} $figures The figures.
	 *
	 * @return array{columns: list<string>, rows: list<list<mixed>>}
	 */
	private static function categoryTable(array $figures): array {
		$rows = [];
		foreach (array_merge($figures['categories'], [$figures['totals']]) as $row) {
			$rows[] = array_map(static fn (string $field): mixed => $row[$field], self::CATEGORY_ROW_FIELDS);
		}

		return ['columns' => self::CATEGORY_COLUMNS, 'rows' => $rows];
	}//end categoryTable()

	/**
	 * The timeliness figures as label/value groups.
	 *
	 * @param array<string, mixed> $totals The totals.
	 *
	 * @return list<array{key: string, value: mixed}>
	 */
	private static function timelinessGroups(array $totals): array {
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
	 * This year beside the previous one, per category and in total; the columns are {@see self::trendColumns()}.
	 *
	 * A category the previous year did not have counts as zero documents, with no compliance.
	 *
	 * @param array<string, mixed> $current  This year's figures.
	 * @param array<string, mixed> $previous The previous year's figures.
	 *
	 * @return list<list<mixed>>
	 */
	private static function trendRows(array $current, array $previous): array {
		$before = self::rowsByCategory(figures: $previous);
		$rows   = [];
		foreach (array_merge($current['categories'], [$current['totals']]) as $row) {
			$was    = ($before[$row['category']] ?? ['total' => 0, 'compliance' => null]);
			$rows[] = [$row['category'], $was['total'], $row['total'], ($row['total'] - $was['total']), $was['compliance'], $row['compliance']];
		}

		return $rows;
	}//end trendRows()

	/**
	 * The category rows and the totals row of a year's figures, keyed by category.
	 *
	 * @param array<string, mixed> $figures The year's figures.
	 *
	 * @return array<string, array<string, mixed>> The rows by category.
	 */
	private static function rowsByCategory(array $figures): array {
		$rows = [];
		foreach (array_merge($figures['categories'], [$figures['totals']]) as $row) {
			$rows[$row['category']] = $row;
		}

		return $rows;
	}//end rowsByCategory()

	/**
	 * The trend table's column headings for a year and the one before.
	 *
	 * @param int $year The report year.
	 *
	 * @return array<int, string> The headings.
	 */
	private static function trendColumns(int $year): array {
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
	 * The documents of the year, one row each, by deadline and then title.
	 *
	 * @param list<array<string, mixed>> $documents The judged documents.
	 *
	 * @return array{columns: list<string>, rows: list<list<mixed>>}
	 */
	private static function documentTable(array $documents): array {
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
