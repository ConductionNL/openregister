<?php

/**
 * Direct test of the CSV rendering of a survey's answer table.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Survey
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Survey;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Survey\SurveyAnswerCsv;
use OCA\OpenRegister\Service\Survey\SurveyAnswerTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the header row, the cell rendering and the formula guard of SurveyAnswerCsv->of().
 */
#[CoversClass(\OCA\OpenRegister\Service\Survey\SurveyAnswerCsv::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CsvCell::class)]
#[UsesClass(\OCA\OpenRegister\Service\Survey\SurveyAnswerTable::class)]
final class SurveyAnswerCsvTest extends TestCase {

	/**
	 * The header row is the column labels, then one line per answer set in column order.
	 *
	 * @return void
	 */
	public function testHeaderThenOneLinePerAnswerSetInColumnOrder(): void {
		$table = new SurveyAnswerTable(
			title: 'Satisfaction',
			columns: ['How satisfied?', 'Why?'],
			rows: [
				['Why?' => 'Fast', 'How satisfied?' => 5],
				['How satisfied?' => 2, 'Why?' => 'Slow'],
			]
		);

		$this->assertSame("\"How satisfied?\",Why?\n5,Fast\n2,Slow\n", (new SurveyAnswerCsv())->of(table: $table));
	}//end testHeaderThenOneLinePerAnswerSetInColumnOrder()

	/**
	 * A missing or null answer is an empty cell, a list or map is JSON, a boolean is written as PHP casts it.
	 *
	 * @return void
	 */
	public function testMissingNullListAndBooleanCells(): void {
		$table = new SurveyAnswerTable(
			title: 'Mixed',
			columns: ['a', 'b', 'c', 'd'],
			rows: [['b' => null, 'c' => ['x', 'y'], 'd' => true]]
		);

		$this->assertSame("a,b,c,d\n,,\"[\"\"x\"\",\"\"y\"\"]\",1\n", (new SurveyAnswerCsv())->of(table: $table));
	}//end testMissingNullListAndBooleanCells()

	/**
	 * A text answer or a column label that would start a spreadsheet formula gets a leading apostrophe;
	 * a negative number does not.
	 *
	 * @return void
	 */
	public function testFormulaLeadsAreNeutralisedInHeaderAndCells(): void {
		$table = new SurveyAnswerTable(
			title: 'Risky',
			columns: ['=SUM(A1)', 'score'],
			rows: [['=SUM(A1)' => '=HYPERLINK("x")', 'score' => -3]]
		);

		$this->assertSame(
			"'=SUM(A1),score\n\"'=HYPERLINK(\"\"x\"\")\",-3\n",
			(new SurveyAnswerCsv())->of(table: $table)
		);
	}//end testFormulaLeadsAreNeutralisedInHeaderAndCells()
}//end class
