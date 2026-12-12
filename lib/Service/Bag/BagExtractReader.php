<?php

/**
 * OpenRegister BAG extract reader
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
use InvalidArgumentException;

/**
 * Reads the address rows of a BAG extract file as nummeraanduiding data.
 *
 * Three layouts are read: a CSV with a header row (comma or semicolon), a
 * GeoJSON FeatureCollection or JSON list as the PDOK OGC API answers it, and
 * newline-delimited JSON. Column names are the schema's own
 * (`openbareRuimteNaam`) or the PDOK spelling (`openbare_ruimte_naam`,
 * `woonplaats_naam`, `toevoeging`, `adresseerbaar_object_identificatie`).
 * A row without an `identificatie` is skipped; every other value is passed on
 * as it is and normalised by the loader.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Bag
 *
 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
 */
final class BagExtractReader {

	/**
	 * The schema property each accepted column name fills.
	 *
	 * @var array<string, string>
	 */
	private const COLUMNS = [
		'identificatie' => 'identificatie',
		'nummeraanduiding' => 'identificatie',
		'nummeraanduiding_identificatie' => 'identificatie',
		'nummeraanduidingidentificatie' => 'identificatie',
		'huisnummer' => 'huisnummer',
		'huisletter' => 'huisletter',
		'huisnummertoevoeging' => 'huisnummertoevoeging',
		'toevoeging' => 'huisnummertoevoeging',
		'postcode' => 'postcode',
		'status' => 'status',
		'typeadresseerbaarobject' => 'typeAdresseerbaarObject',
		'type_adresseerbaar_object' => 'typeAdresseerbaarObject',
		'openbareruimtenaam' => 'openbareRuimteNaam',
		'openbare_ruimte_naam' => 'openbareRuimteNaam',
		'straat' => 'openbareRuimteNaam',
		'woonplaatsnaam' => 'woonplaatsNaam',
		'woonplaats_naam' => 'woonplaatsNaam',
		'woonplaats' => 'woonplaatsNaam',
		'adresseerbaarobject' => 'adresseerbaarObject',
		'adresseerbaar_object_identificatie' => 'adresseerbaarObject',
		'adresseerbaarobjectidentificatie' => 'adresseerbaarObject',
		'verblijfsobject' => 'adresseerbaarObject',
	];

	/**
	 * The rows of an extract file.
	 *
	 * @param string $path The extract file.
	 *
	 * @return Generator<int, array<string, mixed>> The rows, keyed by schema property.
	 *
	 * @throws InvalidArgumentException When the file cannot be read or is no extract.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	public function rows(string $path): Generator {
		$handle = self::open(path: $path);

		try {
			$first = self::firstCharacter(handle: $handle);
			rewind($handle);
			if (in_array($first, ['[', '{'], true) === true) {
				yield from self::jsonRows(handle: $handle, path: $path);
				return;
			}

			yield from self::csvRows(handle: $handle);
		} finally {
			fclose($handle);
		}
	}//end rows()

	/**
	 * Open an extract file for reading.
	 *
	 * @param string $path The extract file.
	 *
	 * @return resource The open file.
	 *
	 * @throws InvalidArgumentException When the file cannot be read.
	 */
	private static function open(string $path) {
		$handle = false;
		if (is_file($path) === true && is_readable($path) === true) {
			$handle = fopen($path, 'rb');
		}

		if ($handle === false) {
			throw new InvalidArgumentException('The BAG extract cannot be read: ' . basename($path));
		}

		return $handle;
	}//end open()

	/**
	 * One record of the extract as nummeraanduiding data, or null when it has no identificatie.
	 *
	 * @param array<array-key, mixed> $record The record, by column name.
	 *
	 * @return array<string, mixed>|null The data.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	public static function mapRecord(array $record): ?array {
		$data          = self::properties(record: $record);
		$identificatie = self::identificatie(data: $data);
		if ($identificatie === null) {
			return null;
		}

		$data['identificatie'] = $identificatie;
		return $data;
	}//end mapRecord()

	/**
	 * The non-empty values of a record by schema property; the first column for a property wins.
	 *
	 * @param array<array-key, mixed> $record The record, by column name.
	 *
	 * @return array<string, mixed> The values.
	 */
	private static function properties(array $record): array {
		$data = [];
		foreach ($record as $column => $value) {
			$property = (self::COLUMNS[strtolower(trim((string) $column))] ?? null);
			$value    = self::cellValue(value: $value);
			if ($property === null || $value === null || array_key_exists($property, $data) === true) {
				continue;
			}

			$data[$property] = $value;
		}

		return $data;
	}//end properties()

	/**
	 * A cell value, trimmed when it is a string, or null when it is empty.
	 *
	 * @param mixed $value The cell value.
	 *
	 * @return mixed The value, or null for an empty cell.
	 */
	private static function cellValue(mixed $value): mixed {
		if (is_string($value) === true) {
			$value = trim($value);
		}

		if ($value === '') {
			return null;
		}

		return $value;
	}//end cellValue()

	/**
	 * The identificatie of mapped data as a string, or null when it has none.
	 *
	 * @param array<string, mixed> $data The mapped data.
	 *
	 * @return string|null The identificatie.
	 */
	private static function identificatie(array $data): ?string {
		$identificatie = ($data['identificatie'] ?? null);
		if (is_scalar($identificatie) === false || (string) $identificatie === '') {
			return null;
		}

		return (string) $identificatie;
	}//end identificatie()

	/**
	 * The first non-blank character of a file, past a byte order mark.
	 *
	 * @param resource $handle The open file.
	 *
	 * @return string The character, or '' for an empty file.
	 */
	private static function firstCharacter($handle): string {
		$start = (string) fread($handle, 1024);
		$start = ltrim(str_replace("\xEF\xBB\xBF", '', $start));

		return substr($start, 0, 1);
	}//end firstCharacter()

	/**
	 * The rows of a CSV extract with a header row.
	 *
	 * @param resource $handle The open file.
	 *
	 * @return Generator<int, array<string, mixed>> The rows.
	 */
	private static function csvRows($handle): Generator {
		$header = fgets($handle);
		if ($header === false) {
			return;
		}

		$header    = str_replace("\xEF\xBB\xBF", '', rtrim($header, "\r\n"));
		$delimiter = self::delimiter(header: $header);
		$columns   = str_getcsv($header, $delimiter, '"', '');
		while (($values = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
			$row = self::csvRow(columns: $columns, values: $values);
			if ($row !== null) {
				yield $row;
			}
		}
	}//end csvRows()

	/**
	 * The delimiter of a CSV extract: a semicolon when the header has more of them than commas.
	 *
	 * @param string $header The header row.
	 *
	 * @return string The delimiter.
	 */
	private static function delimiter(string $header): string {
		if (substr_count($header, ';') > substr_count($header, ',')) {
			return ';';
		}

		return ',';
	}//end delimiter()

	/**
	 * One CSV line as a row, or null for a blank line, a line of the wrong width or one without an identificatie.
	 *
	 * @param array<int, string|null> $columns The header columns.
	 * @param array<int, string|null> $values  The line's values.
	 *
	 * @return array<string, mixed>|null The row.
	 */
	private static function csvRow(array $columns, array $values): ?array {
		if ($values === [null] || count($values) !== count($columns)) {
			return null;
		}

		return self::mapRecord(record: array_combine($columns, $values));
	}//end csvRow()

	/**
	 * The rows of a JSON extract: a FeatureCollection, a list, or one object per line.
	 *
	 * @param resource $handle The open file.
	 * @param string   $path   The file, for the error message.
	 *
	 * @return Generator<int, array<string, mixed>> The rows.
	 *
	 * @throws InvalidArgumentException When it is not JSON.
	 */
	private static function jsonRows($handle, string $path): Generator {
		$first = fgets($handle);
		$next  = fgets($handle);
		rewind($handle);
		if ($next !== false && self::isRecordLine(line: (string) $first) === true) {
			yield from self::lineRows(handle: $handle);

			return;
		}

		$document = json_decode((string) stream_get_contents($handle), true);
		if (is_array($document) === false) {
			throw new InvalidArgumentException('The BAG extract is not valid JSON: ' . basename($path));
		}

		yield from self::recordRows(records: self::documentRecords(document: $document));
	}//end jsonRows()

	/**
	 * The records of a decoded JSON document: the features of a FeatureCollection, a list as is, or one object.
	 *
	 * @param array<array-key, mixed> $document The document.
	 *
	 * @return array<array-key, mixed> The records.
	 */
	private static function documentRecords(array $document): array {
		if (self::isFeatureCollection(document: $document) === true) {
			$document = $document['features'];
		}

		if (array_is_list($document) === false) {
			return [$document];
		}

		return $document;
	}//end documentRecords()

	/**
	 * Whether a line is one JSON record on its own: an object that is no FeatureCollection.
	 *
	 * @param string $line The line.
	 *
	 * @return bool True when the file holds one object per line.
	 */
	private static function isRecordLine(string $line): bool {
		$decoded = json_decode(trim($line), true);

		return is_array($decoded) === true && array_is_list($decoded) === false && self::isFeatureCollection(document: $decoded) === false;
	}//end isRecordLine()

	/**
	 * The rows of a JSON extract with one object per line; a line that is not an object is skipped.
	 *
	 * @param resource $handle The open file, at its start.
	 *
	 * @return Generator<int, array<string, mixed>> The rows.
	 */
	private static function lineRows($handle): Generator {
		while (($text = fgets($handle)) !== false) {
			$record = json_decode(trim($text), true);
			if (is_array($record) === true) {
				yield from self::recordRows(records: [$record]);
			}
		}
	}//end lineRows()

	/**
	 * Whether a decoded document is a GeoJSON FeatureCollection.
	 *
	 * @param array<array-key, mixed> $document The document.
	 *
	 * @return bool True when it carries a feature list.
	 */
	private static function isFeatureCollection(array $document): bool {
		return is_array($document['features'] ?? null) === true;
	}//end isFeatureCollection()

	/**
	 * The rows of decoded JSON records; a GeoJSON feature contributes its properties.
	 *
	 * @param array<array-key, mixed> $records The records.
	 *
	 * @return Generator<int, array<string, mixed>> The rows.
	 */
	private static function recordRows(array $records): Generator {
		foreach ($records as $record) {
			if (is_array($record) === false) {
				continue;
			}

			if (is_array($record['properties'] ?? null) === true) {
				$record = $record['properties'];
			}

			$row = self::mapRecord(record: $record);
			if ($row !== null) {
				yield $row;
			}
		}
	}//end recordRows()
}//end class
