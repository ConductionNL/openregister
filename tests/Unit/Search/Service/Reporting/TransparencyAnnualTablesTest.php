<?php

/**
 * TransparencyAnnualTables: the four widgets of the Woo annual report.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\TransparencyAnnualTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The category table, timeliness groups, trend table and document list built from figures.
 */
#[CoversClass(TransparencyAnnualTables::class)]
final class TransparencyAnnualTablesTest extends TestCase {

	/**
	 * A figures row.
	 *
	 * @param string     $category   The category label.
	 * @param int        $total      The document count.
	 * @param float|null $compliance The compliance percentage.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(string $category, int $total, ?float $compliance): array {
		return [
			'category' => $category,
			'uri' => null,
			'total' => $total,
			'onTime' => 1,
			'late' => 2,
			'notPublished' => 3,
			'overdue' => 4,
			'publishedWithoutDeadline' => 5,
			'compliance' => $compliance,
		];
	}//end row()

	/**
	 * The widgets of 2025, with one category new in 2025.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function widgets(): array {
		$figures = [
			'current' => [
				'categories' => [
					self::row(category: 'adviezen', total: 4, compliance: 50.0),
					self::row(category: 'nieuw', total: 2, compliance: null),
				],
				'totals' => self::row(category: 'Totaal', total: 6, compliance: 33.3),
			],
			'previous' => [
				'categories' => [self::row(category: 'adviezen', total: 1, compliance: 100.0)],
				'totals' => self::row(category: 'Totaal', total: 1, compliance: 100.0),
			],
		];
		$documents = [
			[
				'identifier' => 'b',
				'title' => 'Beta',
				'categories' => [['label' => 'adviezen', 'uri' => null]],
				'deadline' => '2025-05-01',
				'publicationDate' => null,
				'status' => 'overdue',
			],
			[
				'identifier' => 'a',
				'title' => 'Alfa',
				'categories' => [['label' => 'adviezen', 'uri' => null], ['label' => 'nieuw', 'uri' => null]],
				'deadline' => '2025-02-01',
				'publicationDate' => '2025-01-30',
				'status' => 'onTime',
			],
			['identifier' => 'c', 'title' => 'Gamma', 'categories' => [], 'publicationDate' => '2025-03-01', 'status' => 'publishedWithoutDeadline'],
		];

		$figures['documents'] = $documents;

		return (new TransparencyAnnualTables())->widgets(year: 2025, figures: $figures);
	}//end widgets()

	/**
	 * Four table widgets, titled and subtitled by year.
	 *
	 * @return void
	 */
	public function testFourWidgetsInOrderWithTheirHeadings(): void {
		$widgets = self::widgets();

		self::assertSame(
			expected: [
				['title' => 'Documenten per informatiecategorie', 'subtitle' => '2025', 'type' => 'table'],
				['title' => 'Tijdigheid', 'subtitle' => '2025', 'type' => 'table'],
				['title' => 'Vergelijking met het vorige jaar', 'subtitle' => '2024 en 2025', 'type' => 'table'],
				['title' => 'Documenten', 'subtitle' => '2025', 'type' => 'table'],
			],
			actual: array_column($widgets, 'widget')
		);
	}//end testFourWidgetsInOrderWithTheirHeadings()

	/**
	 * The category table has one row per category and the totals last, in column order.
	 *
	 * @return void
	 */
	public function testCategoryTableListsCategoriesThenTotals(): void {
		$table = self::widgets()[0]['data']['table'];

		self::assertCount(expectedCount: 8, haystack: $table['columns']);
		self::assertSame(expected: ['adviezen', 4, 1, 2, 3, 4, 5, 50.0], actual: $table['rows'][0]);
		self::assertSame(expected: 'Totaal', actual: $table['rows'][2][0]);
	}//end testCategoryTableListsCategoriesThenTotals()

	/**
	 * Timeliness reads the totals; a missing compliance reads as a dash.
	 *
	 * @return void
	 */
	public function testTimelinessGroupsReadTheTotals(): void {
		$groups = self::widgets()[1]['data']['groups'];

		self::assertSame(expected: ['key' => 'Documenten', 'value' => 6], actual: $groups[0]);
		self::assertSame(expected: ['key' => 'Tijdig (%)', 'value' => 33.3], actual: $groups[6]);
	}//end testTimelinessGroupsReadTheTotals()

	/**
	 * The trend sets each category beside last year; a category new this year counts zero, without compliance.
	 *
	 * @return void
	 */
	public function testTrendComparesWithLastYearAndZeroesANewCategory(): void {
		$table = self::widgets()[2]['data']['table'];

		self::assertSame(
			expected: ['Informatiecategorie', 'Totaal 2024', 'Totaal 2025', 'Verschil', 'Tijdig 2024 (%)', 'Tijdig 2025 (%)'],
			actual: $table['columns']
		);
		self::assertSame(
			expected: [
				['adviezen', 1, 4, 3, 100.0, 50.0],
				['nieuw', 0, 2, 2, null, null],
				['Totaal', 1, 6, 5, 100.0, 33.3],
			],
			actual: $table['rows']
		);
	}//end testTrendComparesWithLastYearAndZeroesANewCategory()

	/**
	 * Documents are sorted by deadline (none first), then title, with their Dutch status.
	 *
	 * @return void
	 */
	public function testDocumentTableSortsByDeadlineAndWordsTheStatus(): void {
		$table = self::widgets()[3]['data']['table'];

		self::assertSame(
			expected: ['Kenmerk', 'Titel', 'Informatiecategorie', 'Wettelijke termijn', 'Publicatiedatum', 'Status'],
			actual: $table['columns']
		);
		self::assertSame(
			expected: [
				['c', 'Gamma', '', '', '2025-03-01', 'gepubliceerd zonder termijn'],
				['a', 'Alfa', 'adviezen, nieuw', '2025-02-01', '2025-01-30', 'op tijd gepubliceerd'],
				['b', 'Beta', 'adviezen', '2025-05-01', '', 'termijn verstreken'],
			],
			actual: $table['rows']
		);
	}//end testDocumentTableSortsByDeadlineAndWordsTheStatus()
}//end class
