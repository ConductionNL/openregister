<?php

/**
 * OpenRegister relation graph download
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Export\SpreadsheetCell;
use OCP\AppFramework\Http\DataDownloadResponse;

/**
 * Turns the rows of a relation graph into the CSV download of the export route.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class RelationGraphDownload {
	/**
	 * The CSV download of a graph's rows.
	 *
	 * @param ObjectEntity    $object The root object of the graph.
	 * @param iterable<array> $rows   The graph's rows.
	 *
	 * @return DataDownloadResponse The download.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function of(ObjectEntity $object, iterable $rows): DataDownloadResponse {
		return new DataDownloadResponse(
			data: $this->csvOf(rows: $rows),
			filename: 'relation-graph-'.(string)$object->getUuid().'.csv',
			contentType: 'text/csv'
		);
	}//end of()

	/**
	 * The rows as CSV text.
	 *
	 * @param iterable<array> $rows The rows.
	 *
	 * @return string The CSV.
	 */
	private function csvOf(iterable $rows): string {
		$handle = fopen('php://temp', 'r+');
		foreach ($rows as $row) {
			fputcsv($handle, SpreadsheetCell::csvRow(row: $row), escape: '');
		}

		rewind($handle);
		$csv = (string)stream_get_contents($handle);
		fclose($handle);

		return $csv;
	}//end csvOf()
}//end class
