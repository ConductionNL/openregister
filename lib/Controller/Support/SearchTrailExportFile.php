<?php

/**
 * OpenRegister search trail export file
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTimeInterface;
use OCA\OpenRegister\Service\Export\SpreadsheetCell;

/**
 * The file a search trail export downloads: the rows as CSV or JSON, with
 * its filename, content type and size.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
 */
final class SearchTrailExportFile {
	/**
	 * Export columns and the getter of the search trail that fills each one.
	 */
	private const EXPORT_COLUMNS = [
		'id' => 'getId',
		'search_term' => 'getSearchTerm',
		'request_uri' => 'getRequestUri',
		'result_count' => 'getResultCount',
		'total_results' => 'getTotalResults',
		'response_time' => 'getResponseTime',
		'execution_type' => 'getExecutionType',
		'user_id' => 'getUser',
		'user_agent' => 'getUserAgent',
		'ip_address' => 'getIpAddress',
		'session_id' => 'getSession',
		'created' => 'getCreated',
	];

	/**
	 * Export columns added when metadata is requested.
	 */
	private const EXPORT_METADATA_COLUMNS = [
		'search_parameters' => 'getQueryParameters',
	];

	/**
	 * The export file of the rows: content, filename, content type and size.
	 *
	 * @param array<int, array<string, mixed>> $exportData The export rows.
	 * @param mixed                            $format     The requested format; `json`, otherwise CSV.
	 *
	 * @return array<string, mixed> The export file.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function of(array $exportData, mixed $format): array {
		$export = $this->exportContent(exportData: $exportData, format: $format);

		return [
			'content' => $export['content'],
			'filename' => 'search-trails-' . date('Y-m-d-H-i-s') . '.' . $export['extension'],
			'contentType' => $export['contentType'],
			'size' => strlen($export['content']),
		];
	}//end of()

	/**
	 * The export rows of the search trails.
	 *
	 * @param mixed $trails          The search trails.
	 * @param bool  $includeMetadata Whether to add the search parameters and result metadata.
	 *
	 * @return array<int, array<string, mixed>> The export rows.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function rows(mixed $trails, bool $includeMetadata): array {
		$columns = self::EXPORT_COLUMNS;
		if ($includeMetadata === true) {
			$columns += self::EXPORT_METADATA_COLUMNS;
		}

		$exportData = [];
		foreach ($trails as $trail) {
			$row = [];
			foreach ($columns as $column => $getter) {
				$row[$column] = self::cell(value: $trail->$getter());
			}

			$exportData[] = $row;
		}

		return $exportData;
	}//end rows()

	/**
	 * An export cell: a date as ISO 8601, anything else as it is.
	 *
	 * @param mixed $value The value the trail holds.
	 *
	 * @return mixed The cell.
	 */
	private static function cell(mixed $value): mixed {
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		return $value;
	}//end cell()

	/**
	 * The export content in the requested format, with its content type and filename extension.
	 *
	 * The CSV is built for either format, as it always was.
	 *
	 * @param array<int, array<string, mixed>> $exportData The export rows.
	 * @param mixed                            $format     The requested format; `json`, otherwise CSV.
	 *
	 * @return array{content: string|false, contentType: string, extension: string} The export content.
	 */
	private function exportContent(array $exportData, mixed $format): array {
		$csv = $this->csv(data: $exportData);
		if ($format === 'json') {
			return ['content' => json_encode($exportData, JSON_PRETTY_PRINT), 'contentType' => 'application/json', 'extension' => 'json'];
		}

		return ['content' => $csv, 'contentType' => 'text/csv', 'extension' => 'csv'];
	}//end exportContent()

	/**
	 * Convert array to CSV format
	 *
	 * @param array $data The data to convert
	 *
	 * @return string The CSV formatted string
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function csv(array $data): string {
		if (empty($data) === true) {
			return '';
		}

		$output = fopen('php://temp', 'r+');
		// Add headers, then the data rows.
		fputcsv($output, SpreadsheetCell::csvRow(row: array_keys($data[0])));
		foreach ($data as $row) {
			fputcsv($output, SpreadsheetCell::csvRow(row: array_map(static fn ($cell) => self::csvCell(cell: $cell), $row)));
		}

		return self::readAndClose(stream: $output);
	}//end csv()

	/**
	 * The whole content of a written stream, which is closed afterwards; empty when it cannot be read.
	 *
	 * @param resource $stream The stream.
	 *
	 * @return string The content.
	 */
	private static function readAndClose($stream): string {
		rewind($stream);
		$content = stream_get_contents($stream);
		fclose($stream);

		if ($content === false) {
			return '';
		}

		return $content;
	}//end readAndClose()

	/**
	 * A CSV cell, with an array or object flattened to a JSON string.
	 *
	 * Keeps fputcsv from emitting an "Array to string conversion" warning
	 * (and writing the literal "Array") for nested values.
	 *
	 * @param mixed $cell The cell value.
	 *
	 * @return mixed The cell value to write.
	 */
	private static function csvCell(mixed $cell): mixed {
		if (is_array($cell) === true || is_object($cell) === true) {
			return json_encode($cell);
		}

		return $cell;
	}//end csvCell()
}//end class
