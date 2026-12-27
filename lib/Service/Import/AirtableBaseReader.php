<?php

/**
 * AirtableBaseReader: an Airtable base, as its Web API describes it, read into a neutral set.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use InvalidArgumentException;

/**
 * Reads an Airtable base export: one JSON document (alone, or in a zip) with
 * the base `name` and its `tables` as the Meta API lists them (`id`, `name`,
 * `primaryFieldId`, `fields` with `id`, `name`, `type`, `options`), each table
 * carrying its `records` as the records API returns them (`id`, and `fields`
 * keyed by field name). Airtable has no one-file base download, so this is
 * the shape a script or a source adapter writes from those two API calls.
 *
 * Computed fields (formula, rollup, lookup, count, created/modified stamps,
 * autonumber, button) carry no stored value and are left out. A link field
 * (`multipleRecordLinks`) names its table by `options.linkedTableId`.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
final class AirtableBaseReader implements BaseSetReaderInterface {

	/**
	 * Airtable field types without a stored value.
	 *
	 * @var list<string>
	 */
	private const COMPUTED = [
		'formula',
		'rollup',
		'lookup',
		'multipleLookupValues',
		'count',
		'createdTime',
		'lastModifiedTime',
		'createdBy',
		'lastModifiedBy',
		'autoNumber',
		'button',
	];

	/**
	 * Airtable field types by the neutral type they read as; any other type reads as a string.
	 *
	 * @var array<string, string>
	 */
	private const TYPES = [
		'multilineText'      => BaseColumn::TYPE_TEXT,
		'richText'           => BaseColumn::TYPE_TEXT,
		'email'              => BaseColumn::TYPE_EMAIL,
		'url'                => BaseColumn::TYPE_URL,
		'checkbox'           => BaseColumn::TYPE_BOOLEAN,
		'date'               => BaseColumn::TYPE_DATE,
		'dateTime'           => BaseColumn::TYPE_DATETIME,
		'currency'           => BaseColumn::TYPE_NUMBER,
		'percent'            => BaseColumn::TYPE_NUMBER,
		'duration'           => BaseColumn::TYPE_NUMBER,
		'rating'             => BaseColumn::TYPE_INTEGER,
		'multipleSelects'    => BaseColumn::TYPE_LIST,
		'multipleAttachments' => BaseColumn::TYPE_FILE,
	];

	/**
	 * Reads the JSON documents of the export off disk.
	 *
	 * @var BaseExportDocuments
	 */
	private readonly BaseExportDocuments $documents;

	/**
	 * Constructor.
	 *
	 * @param BaseExportDocuments|null $documents Reads the export's JSON documents; a fresh one when left out.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function __construct(?BaseExportDocuments $documents=null) {
		$this->documents = ($documents ?? new BaseExportDocuments());
	}//end __construct()

	/**
	 * The product this reader reads.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	#[\Override]
	public function format(): string {
		return 'airtable';
	}//end format()

	/**
	 * Read an Airtable base export (zip or JSON) into a set of tables.
	 *
	 * @param string $filePath Path to the export on disk.
	 *
	 * @return BaseSet The base.
	 *
	 * @throws InvalidArgumentException When the file is not an Airtable base export.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	#[\Override]
	public function read(string $filePath): BaseSet {
		$base = $this->base(filePath: $filePath);

		$namesById = [];
		foreach ($base['tables'] as $table) {
			$namesById[(string) ($table['id'] ?? '')] = self::name(item: $table);
		}

		$tables = [];
		foreach ($base['tables'] as $table) {
			$tables[] = $this->table(table: $table, namesById: $namesById);
		}

		return new BaseSet(name: self::name(item: $base), source: $this->format(), tables: $tables);
	}//end read()

	/**
	 * The base document: the first one with a non-empty `tables` list of field-carrying tables.
	 *
	 * @param string $filePath Path to the export on disk.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When there is none.
	 */
	private function base(string $filePath): array {
		foreach ($this->documents->read(filePath: $filePath, product: 'Airtable') as $document) {
			if (self::hasFieldTables(tables: ($document['tables'] ?? null)) === true) {
				return $document;
			}
		}

		throw new InvalidArgumentException('The file is not an Airtable base export: no tables with fields were found in it.');
	}//end base()

	/**
	 * Whether a `tables` value is a non-empty list whose first table carries fields.
	 *
	 * @param mixed $tables The `tables` value of a document.
	 *
	 * @return bool
	 */
	private static function hasFieldTables(mixed $tables): bool {
		if (is_array($tables) === false || $tables === [] || array_is_list($tables) === false) {
			return false;
		}

		return is_array($tables[0]) === true && isset($tables[0]['fields']) === true;
	}//end hasFieldTables()

	/**
	 * One Airtable table as a BaseTable.
	 *
	 * @param array<string, mixed>  $table     The table with its fields and records.
	 * @param array<string, string> $namesById Table names by Airtable table id.
	 *
	 * @return BaseTable
	 */
	private function table(array $table, array $namesById): BaseTable {
		$fields  = $this->importableFields(table: $table);
		$primary = (string) ($table['primaryFieldId'] ?? '');
		$columns = array_map(fn (array $field): BaseColumn => $this->column(field: $field, primaryId: $primary, namesById: $namesById), $fields);

		return new BaseTable(
			name: self::name(item: $table),
			columns: $columns,
			rows: $this->rows(table: $table, fields: $fields),
			views: BaseViewNames::of(views: ($table['views'] ?? []))
		);
	}//end table()

	/**
	 * The fields of a table that become columns: every one but the computed ones.
	 *
	 * @param array<string, mixed> $table The table.
	 *
	 * @return list<array<string, mixed>> The fields.
	 */
	private function importableFields(array $table): array {
		$fields = [];
		foreach ((array) ($table['fields'] ?? []) as $field) {
			if (is_array($field) === true && in_array(($field['type'] ?? ''), self::COMPUTED, true) === false) {
				$fields[] = $field;
			}
		}

		return $fields;
	}//end importableFields()

	/**
	 * The rows of a table, keyed by record id.
	 *
	 * @param array<string, mixed>           $table  The table.
	 * @param list<array<string, mixed>>     $fields The importable fields.
	 *
	 * @return array<string, mixed> The rows.
	 */
	private function rows(array $table, array $fields): array {
		$rows = [];
		foreach ((array) ($table['records'] ?? []) as $record) {
			if (is_array($record) === true) {
				$rows[(string) ($record['id'] ?? count($rows))] = $this->row(cells: (array) ($record['fields'] ?? []), fields: $fields);
			}
		}

		return $rows;
	}//end rows()

	/**
	 * One Airtable field as a BaseColumn.
	 *
	 * @param array<string, mixed>  $field     The field.
	 * @param string                $primaryId The table's primary field id.
	 * @param array<string, string> $namesById Table names by Airtable table id.
	 *
	 * @return BaseColumn
	 */
	private function column(array $field, string $primaryId, array $namesById): BaseColumn {
		$name    = self::name(item: $field);
		$primary = ((string) ($field['id'] ?? '') === $primaryId);
		$type    = (string) ($field['type'] ?? '');
		$options = (array) ($field['options'] ?? []);

		if ($type === 'multipleRecordLinks') {
			return $this->linkColumn(name: $name, options: $options, namesById: $namesById, primary: $primary);
		}

		if ($type === 'number') {
			$numberType = BaseColumn::TYPE_NUMBER;
			if ((int) ($options['precision'] ?? 0) === 0) {
				$numberType = BaseColumn::TYPE_INTEGER;
			}

			return new BaseColumn(name: $name, type: $numberType, primary: $primary);
		}

		return new BaseColumn(name: $name, type: (self::TYPES[$type] ?? BaseColumn::TYPE_STRING), primary: $primary);
	}//end column()

	/**
	 * The column for a field that links to records of another table.
	 *
	 * @param string                $name      The column name.
	 * @param array<string, mixed>  $options   The field's options.
	 * @param array<string, string> $namesById Table names by table id.
	 * @param bool                  $primary   Whether it is the primary field.
	 *
	 * @return BaseColumn The link column.
	 */
	private function linkColumn(string $name, array $options, array $namesById, bool $primary): BaseColumn {
		return new BaseColumn(
			name: $name,
			type: BaseColumn::TYPE_LINK,
			linkTable: ($namesById[(string) ($options['linkedTableId'] ?? '')] ?? null),
			multiple: (($options['prefersSingleRecordLink'] ?? false) !== true),
			primary: $primary
		);
	}//end linkColumn()

	/**
	 * One record's values by column name; an empty cell, which Airtable leaves out, is null.
	 *
	 * @param array<string, mixed>             $cells  The record's fields by name.
	 * @param array<int, array<string, mixed>> $fields The stored fields of its table.
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $cells, array $fields): array {
		$values = [];
		foreach ($fields as $field) {
			$name = self::name(item: $field);
			$values[$name] = self::value(raw: ($cells[$name] ?? null), type: (string) ($field['type'] ?? ''));
		}

		return $values;
	}//end row()

	/**
	 * One cell as a neutral value.
	 *
	 * @param mixed  $raw  The cell as the records API gives it.
	 * @param string $type The field type.
	 *
	 * @return mixed
	 */
	private static function value(mixed $raw, string $type): mixed {
		if ($raw === null || $raw === '') {
			if ($type === 'checkbox') {
				return false;
			}

			return null;
		}

		return match ($type) {
			'multipleRecordLinks' => array_map(static fn (mixed $link): string => self::member(item: $link, key: 'id'), (array) $raw),
			'multipleAttachments' => BaseAttachments::fromCell(raw: $raw, keys: ['name' => 'filename', 'size' => 'size', 'mime' => 'type', 'url' => 'url']),
			'singleCollaborator' => self::member(item: $raw, key: 'email'),
			default => $raw,
		};
	}//end value()

	/**
	 * One member of a cell object, or the cell itself when it is a scalar.
	 *
	 * @param mixed  $item The cell or list entry.
	 * @param string $key  The member to read.
	 *
	 * @return string
	 */
	private static function member(mixed $item, string $key): string {
		if (is_array($item) === true) {
			return (string) ($item[$key] ?? '');
		}

		return (string) $item;
	}//end member()

	/**
	 * The `name` of an item.
	 *
	 * @param array<string, mixed> $item The item.
	 *
	 * @return string
	 */
	private static function name(array $item): string {
		return trim((string) ($item['name'] ?? ''));
	}//end name()
}//end class
