<?php

/**
 * BaserowBaseReader: read a Baserow database export into a neutral set of tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use InvalidArgumentException;
use ZipArchive;

/**
 * Reads Baserow's serialised application export: a list of applications, each
 * database holding tables with `fields` (id, type, name, primary, and for a
 * link `link_row_table_id`) and `rows` keyed `field_<id>`.
 *
 * The export comes as a zip archive holding that JSON, or as the JSON itself.
 * Exactly one database application is read; an archive holding several is
 * refused naming them, so the administrator exports the base they mean.
 * Computed fields (formula, lookup, rollup, count, created/modified stamps)
 * carry no stored value and are left out.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class BaserowBaseReader implements BaseSetReaderInterface {

	/**
	 * Constructor.
	 *
	 * @param BaserowCells        $cells      The cell conversion.
	 * @param BaseFieldTypeTables $fieldTypes The field-type tables read from baserow-field-types.json.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function __construct(
		private readonly BaserowCells $cells=new BaserowCells(),
		private readonly BaseFieldTypeTables $fieldTypes=new BaseFieldTypeTables(),
	) {
	}//end __construct()

	/**
	 * The product this reader reads.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	#[\Override]
	public function format(): string {
		return 'baserow';
	}//end format()

	/**
	 * Read a Baserow export (zip or JSON) into a set of tables.
	 *
	 * @param string $filePath Path to the export on disk.
	 *
	 * @return BaseSet The base.
	 *
	 * @throws InvalidArgumentException When the file is not a Baserow export of exactly one database.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	#[\Override]
	public function read(string $filePath): BaseSet {
		$database = $this->database(applications: $this->applications(filePath: $filePath));

		$tables = ($database['tables'] ?? []);
		if (is_array($tables) === false || $tables === []) {
			throw new InvalidArgumentException('The Baserow database "'.$this->name(item: $database).'" holds no tables.');
		}

		$namesById = $this->namesById(tables: $tables);
		$read      = array_map(fn (array $table): BaseTable => $this->table(table: $table, namesById: $namesById), array_values($tables));

		return new BaseSet(name: $this->name(item: $database), source: $this->format(), tables: $read);
	}//end read()

	/**
	 * Table names by Baserow table id.
	 *
	 * @param array<int|string, array<string, mixed>> $tables The serialised tables.
	 *
	 * @return array<string, string>
	 */
	private function namesById(array $tables): array {
		$namesById = [];
		foreach ($tables as $table) {
			$namesById[(string) ($table['id'] ?? '')] = $this->name(item: $table);
		}

		return $namesById;
	}//end namesById()

	/**
	 * The application list in the export, from a zip archive or a JSON file.
	 *
	 * @param string $filePath Path to the export on disk.
	 *
	 * @return array<int, array<string, mixed>> The applications.
	 *
	 * @throws InvalidArgumentException When no application list can be read.
	 */
	private function applications(string $filePath): array {
		foreach ($this->jsonDocuments(filePath: $filePath) as $document) {
			$decoded = self::unwrapped(decoded: json_decode($document, true));
			if ($this->isApplicationList(decoded: $decoded) === true) {
				return $decoded;
			}
		}

		throw new InvalidArgumentException('The file is not a Baserow export: no database application was found in it.');
	}//end applications()

	/**
	 * The application list of a decoded document: its `applications` member when it has one, else the document.
	 *
	 * @param mixed $decoded The decoded document.
	 *
	 * @return mixed
	 */
	private static function unwrapped(mixed $decoded): mixed {
		if (is_array($decoded) === true && isset($decoded['applications']) === true) {
			return $decoded['applications'];
		}

		return $decoded;
	}//end unwrapped()

	/**
	 * Whether a decoded value is a list of applications holding at least one database.
	 *
	 * @param mixed $decoded The decoded value.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true array<int, array<string, mixed>> $decoded
	 */
	private function isApplicationList(mixed $decoded): bool {
		return is_array($decoded) === true
			&& array_is_list($decoded) === true
			&& $this->databases(applications: $decoded) !== [];
	}//end isApplicationList()

	/**
	 * The JSON documents in the file: every .json entry of a zip, or the file itself.
	 *
	 * @param string $filePath Path to the export on disk.
	 *
	 * @return array<int, string> The documents.
	 *
	 * @throws InvalidArgumentException When the file cannot be read.
	 */
	private function jsonDocuments(string $filePath): array {
		self::assertReadable(filePath: $filePath);

		$zip = new ZipArchive();
		if ($zip->open($filePath, ZipArchive::RDONLY) !== true) {
			return [(string) file_get_contents($filePath)];
		}

		$documents = self::zipJsonEntries(zip: $zip);
		$zip->close();
		return $documents;
	}//end jsonDocuments()

	/**
	 * Refuse a file that is missing or cannot be read.
	 *
	 * @param string $filePath Path to the export on disk.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the file cannot be read.
	 */
	private static function assertReadable(string $filePath): void {
		if (is_file($filePath) === false || is_readable($filePath) === false) {
			throw new InvalidArgumentException('The Baserow export "'.basename($filePath).'" cannot be read.');
		}
	}//end assertReadable()

	/**
	 * The contents of every .json entry of an open zip archive.
	 *
	 * @param ZipArchive $zip The open archive.
	 *
	 * @return array<int, string> The documents.
	 */
	private static function zipJsonEntries(ZipArchive $zip): array {
		$documents = [];
		for ($index = 0; $index < $zip->numFiles; $index++) {
			$entry = (string) $zip->getNameIndex($index);
			if (str_ends_with(strtolower($entry), '.json') === true) {
				$documents[] = (string) $zip->getFromIndex($index);
			}
		}

		return $documents;
	}//end zipJsonEntries()

	/**
	 * The one database application to read.
	 *
	 * @param array<int, array<string, mixed>> $applications The applications in the export.
	 *
	 * @return array<string, mixed> The database.
	 *
	 * @throws InvalidArgumentException When the export holds more than one database.
	 */
	private function database(array $applications): array {
		$databases = $this->databases(applications: $applications);
		if (count($databases) > 1) {
			$names = array_map(fn (array $database): string => '"'.$this->name(item: $database).'"', $databases);
			throw new InvalidArgumentException(
				'The Baserow export holds '.count($databases).' databases ('.implode(', ', $names).'); export the one base to import.'
			);
		}

		return $databases[0];
	}//end database()

	/**
	 * The database applications among the applications.
	 *
	 * @param array<int, mixed> $applications The applications.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function databases(array $applications): array {
		return array_values(
			array_filter(
				$applications,
				static fn (mixed $application): bool => is_array($application) === true
					&& ($application['type'] ?? null) === 'database'
					&& isset($application['tables']) === true
			)
		);
	}//end databases()

	/**
	 * One Baserow table as a BaseTable.
	 *
	 * @param array<string, mixed>  $table     The serialised table.
	 * @param array<string, string> $namesById Table names by Baserow table id.
	 *
	 * @return BaseTable
	 */
	private function table(array $table, array $namesById): BaseTable {
		$fields  = $this->storedFields(fields: ($table['fields'] ?? []));
		$columns = array_map(fn (array $field): BaseColumn => $this->column(field: $field, namesById: $namesById), $fields);

		return new BaseTable(
			name: $this->name(item: $table),
			columns: $columns,
			rows: $this->rows(rows: ($table['rows'] ?? []), fields: $fields),
			views: BaseViewNames::of(views: ($table['views'] ?? []))
		);
	}//end table()

	/**
	 * The fields of a table that carry a stored value, in their order.
	 *
	 * @param iterable<mixed> $fields The serialised fields.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function storedFields(iterable $fields): array {
		$stored = [];
		foreach ($fields as $field) {
			if (is_array($field) === true && in_array(($field['type'] ?? ''), $this->fieldTypes->of(source: 'baserow')['computed'], true) === false) {
				$stored[] = $field;
			}
		}

		return $stored;
	}//end storedFields()

	/**
	 * A table's rows by row id (or position when a row has no id), as values by column name.
	 *
	 * @param iterable<mixed>                  $rows   The serialised rows.
	 * @param array<int, array<string, mixed>> $fields The stored fields of the table.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function rows(iterable $rows, array $fields): array {
		$read = [];
		foreach ($rows as $row) {
			if (is_array($row) === true) {
				$read[(string) ($row['id'] ?? count($read))] = $this->row(row: $row, fields: $fields);
			}
		}

		return $read;
	}//end rows()

	/**
	 * One Baserow field as a BaseColumn.
	 *
	 * @param array<string, mixed>  $field     The serialised field.
	 * @param array<string, string> $namesById Table names by Baserow table id.
	 *
	 * @return BaseColumn
	 */
	private function column(array $field, array $namesById): BaseColumn {
		$name    = $this->name(item: $field);
		$primary = (($field['primary'] ?? false) === true);
		$type    = (string) ($field['type'] ?? 'text');

		if ($type === 'link_row') {
			return new BaseColumn(
				name: $name,
				type: BaseColumn::TYPE_LINK,
				link: self::link(field: $field, namesById: $namesById),
				primary: $primary
			);
		}

		return new BaseColumn(name: $name, type: $this->neutralType(field: $field), primary: $primary);
	}//end column()

	/**
	 * Where a Baserow link_row field points, and whether it allows several rows.
	 *
	 * @param array<string, mixed>  $field     The serialised link_row field.
	 * @param array<string, string> $namesById Table names by Baserow table id.
	 *
	 * @return BaseColumnLink
	 */
	private static function link(array $field, array $namesById): BaseColumnLink {
		return new BaseColumnLink(
			table: ($namesById[(string) ($field['link_row_table_id'] ?? '')] ?? null),
			multiple: (($field['link_row_multiple_relationships'] ?? true) !== false)
		);
	}//end link()

	/**
	 * The neutral type of a non-link Baserow field.
	 *
	 * @param array<string, mixed> $field The serialised field.
	 *
	 * @return string One of the BaseColumn::TYPE_* constants.
	 */
	private function neutralType(array $field): string {
		$type = (string) ($field['type'] ?? 'text');
		if ($type === 'number') {
			return self::numberType(field: $field);
		}

		if ($type === 'date') {
			return self::dateType(field: $field);
		}

		return ($this->fieldTypes->of(source: 'baserow')['types'][$type] ?? BaseColumn::TYPE_STRING);
	}//end neutralType()

	/**
	 * A number field reads as an integer without decimal places, else as a number.
	 *
	 * @param array<string, mixed> $field The serialised field.
	 *
	 * @return string
	 */
	private static function numberType(array $field): string {
		if ((int) ($field['number_decimal_places'] ?? 0) === 0) {
			return BaseColumn::TYPE_INTEGER;
		}

		return BaseColumn::TYPE_NUMBER;
	}//end numberType()

	/**
	 * A date field reads as a datetime when it includes the time, else as a date.
	 *
	 * @param array<string, mixed> $field The serialised field.
	 *
	 * @return string
	 */
	private static function dateType(array $field): string {
		if (($field['date_include_time'] ?? false) === true) {
			return BaseColumn::TYPE_DATETIME;
		}

		return BaseColumn::TYPE_DATE;
	}//end dateType()

	/**
	 * One Baserow row's values by column name.
	 *
	 * @param array<string, mixed>             $row    The serialised row (`field_<id>` keys).
	 * @param array<int, array<string, mixed>> $fields The stored fields of its table.
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $row, array $fields): array {
		$values = [];
		foreach ($fields as $field) {
			$raw = ($row['field_'.($field['id'] ?? '')] ?? null);
			$values[$this->name(item: $field)] = $this->cells->value(raw: $raw, field: $field);
		}

		return $values;
	}//end row()

	/**
	 * The `name` of a serialised item.
	 *
	 * @param array<string, mixed> $item The item.
	 *
	 * @return string
	 */
	private function name(array $item): string {
		return trim((string) ($item['name'] ?? ''));
	}//end name()

}//end class
