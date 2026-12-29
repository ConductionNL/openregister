<?php

/**
 * OpenRegister BAG extract CSV records
 *
 * Reads a CSV BAG extract with a header row into one record per line, keyed by
 * the header's column names. Split out of {@see BagExtractReader}, which maps
 * each record onto the schema's properties.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Bag
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Bag;

use Generator;

/**
 * The records of a CSV extract: a comma or semicolon header, then one line per record.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Bag
 *
 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
 */
final class BagCsvRecords {

	/**
	 * The records of a CSV extract, keyed by the header's column names.
	 *
	 * A byte-order mark before the header is dropped. A blank line, or a line
	 * whose width differs from the header's, is skipped.
	 *
	 * @param resource $handle The open file, at its start.
	 *
	 * @return Generator<int, array<string, string|null>> The records.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	public function records($handle): Generator {
		$header = fgets($handle);
		if ($header === false) {
			return;
		}

		$header    = str_replace("\xEF\xBB\xBF", '', rtrim($header, "\r\n"));
		$delimiter = $this->delimiter(header: $header);
		$columns   = str_getcsv($header, $delimiter, '"', '');
		while (($values = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
			if ($values === [null] || count($values) !== count($columns)) {
				continue;
			}

			yield array_combine($columns, $values);
		}
	}//end records()

	/**
	 * The delimiter a header uses: a semicolon when it has more of those than commas.
	 *
	 * @param string $header The header line.
	 *
	 * @return string The delimiter.
	 */
	private function delimiter(string $header): string {
		if (substr_count($header, ';') > substr_count($header, ',')) {
			return ';';
		}

		return ',';
	}//end delimiter()
}//end class
