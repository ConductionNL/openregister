<?php

/**
 * A survey's answer table written out as CSV.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survey
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-006-answers-export-as-rows
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survey;

use OCA\OpenRegister\Kernel\Contracts\CsvCell;

/**
 * Renders a SurveyAnswerTable as CSV: the column labels as the header row, then one line per answer set.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-006-answers-export-as-rows
 */
final class SurveyAnswerCsv {

	/**
	 * A table as CSV, its column labels as the header row; every cell made CSV-safe
	 * (a value that would start a spreadsheet formula gets a leading apostrophe).
	 *
	 * @param SurveyAnswerTable $table The table.
	 *
	 * @return string The CSV.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-006-answers-export-as-rows
	 */
	public function of(SurveyAnswerTable $table): string {
		$handle = fopen('php://temp', 'r+');
		fputcsv($handle, CsvCell::row(row: $table->columns), ',', '"', '');
		foreach ($table->rows as $row) {
			$line = [];
			foreach ($table->columns as $key) {
				$line[] = self::cell(value: ($row[$key] ?? null));
			}

			fputcsv($handle, CsvCell::row(row: $line), ',', '"', '');
		}

		rewind($handle);
		$csv = (string)stream_get_contents($handle);
		fclose($handle);

		return $csv;
	}//end of()

	/**
	 * One cell as text: scalars as written, anything else as JSON.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The cell.
	 */
	private static function cell(mixed $value): string {
		if ($value === null) {
			return '';
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return (string)json_encode($value);
	}//end cell()
}//end class
