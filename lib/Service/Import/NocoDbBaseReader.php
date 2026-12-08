<?php

/**
 * NocoDbBaseReader: a NocoDB base, as its meta and data APIs describe it, read into a neutral set.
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
 * Reads a NocoDB base export: one JSON document (alone, or in a zip) with the
 * base `title` and its `tables` as the v2 meta API describes them (`id`,
 * `title`, `columns` with `title`, `uidt`, `pk`, `pv`, `system`, and for a link
 * `colOptions.fk_related_model_id` and `colOptions.type`), each table carrying
 * its `records` as the v2 records API lists them (keyed by column title).
 * NocoDB exports one table at a time as CSV, so this is the shape a script or
 * a source adapter writes from those API calls.
 *
 * The primary key column (`pk`) gives the row id and is not imported as a
 * column; system and computed columns (formula, rollup, lookup, count,
 * created/modified stamps, autonumber, button, foreign keys) are left out. A
 * belongs-to link (`bt`) holds one row and a many-to-many (`mm`) several; the
 * has-many side (`hm`) is the inverse NocoDB adds to every belongs-to and is
 * left out, so the relation is proposed once. A link cell must carry the
 * linked records (an object or a list of them); a bare number is the link
 * count the records API gives by default and reads as no link.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
final class NocoDbBaseReader implements BaseSetReaderInterface {

	/**
	 * NocoDB column types without a stored value of their own.
	 *
	 * @var list<string>
	 */
	private const COMPUTED = [
		'ID',
		'ForeignKey',
		'Formula',
		'Rollup',
		'Lookup',
		'Count',
		'CreatedTime',
		'LastModifiedTime',
		'CreatedBy',
		'LastModifiedBy',
		'AutoNumber',
		'Button',
	];

	/**
	 * NocoDB link column types.
	 *
	 * @var list<string>
	 */
	private const LINKS = ['LinkToAnotherRecord', 'Links'];

	/**
	 * NocoDB's view type number for a form.
	 *
	 * @var int
	 */
	private const FORM_VIEW = 1;

	/**
	 * NocoDB column types by the neutral type they read as; any other type reads as a string.
	 *
	 * @var array<string, string>
	 */
	private const TYPES = [
		'LongText'    => BaseColumn::TYPE_TEXT,
		'RichText'    => BaseColumn::TYPE_TEXT,
		'Number'      => BaseColumn::TYPE_INTEGER,
		'Rating'      => BaseColumn::TYPE_INTEGER,
		'Year'        => BaseColumn::TYPE_INTEGER,
		'Decimal'     => BaseColumn::TYPE_NUMBER,
		'Currency'    => BaseColumn::TYPE_NUMBER,
		'Percent'     => BaseColumn::TYPE_NUMBER,
		'Duration'    => BaseColumn::TYPE_NUMBER,
		'Checkbox'    => BaseColumn::TYPE_BOOLEAN,
		'Date'        => BaseColumn::TYPE_DATE,
		'DateTime'    => BaseColumn::TYPE_DATETIME,
		'Email'       => BaseColumn::TYPE_EMAIL,
		'URL'         => BaseColumn::TYPE_URL,
		'MultiSelect' => BaseColumn::TYPE_LIST,
		'Attachment'  => BaseColumn::TYPE_FILE,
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
	public function format(): string {
		return 'nocodb';
	}//end format()

	/**
	 * Read a NocoDB base export (zip or JSON) into a set of tables.
	 *
	 * @param string $filePath Path to the export on disk.
	 *
	 * @return BaseSet The base.
	 *
	 * @throws InvalidArgumentException When the file is not a NocoDB base export.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function read(string $filePath): BaseSet {
		$base = $this->base(filePath: $filePath);

		$namesById = [];
		foreach ($base['tables'] as $table) {
			$namesById[(string) ($table['id'] ?? '')] = self::title(item: $table);
		}

		$tables = [];
		foreach ($base['tables'] as $table) {
			$tables[] = $this->table(table: $table, namesById: $namesById);
		}

		return new BaseSet(name: self::title(item: $base), source: $this->format(), tables: $tables);
	}//end read()

	/**
	 * The base document: the first one with a non-empty `tables` list of column-carrying tables.
	 *
	 * @param string $filePath Path to the export on disk.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When there is none.
	 */
	private function base(string $filePath): array {
		foreach ($this->documents->read(filePath: $filePath, product: 'NocoDB') as $document) {
			$tables = ($document['tables'] ?? null);
			if (is_array($tables) === true && $tables !== [] && array_is_list($tables) === true
				&& is_array($tables[0]) === true && isset($tables[0]['columns']) === true
			) {
				return $document;
			}
		}

		throw new InvalidArgumentException('The file is not a NocoDB base export: no tables with columns were found in it.');
	}//end base()

	/**
	 * One NocoDB table as a BaseTable.
	 *
	 * @param array<string, mixed>  $table     The table with its columns and records.
	 * @param array<string, string> $namesById Table titles by NocoDB table id.
	 *
	 * @return BaseTable
	 */
	private function table(array $table, array $namesById): BaseTable {
		$columns = [];
		$stored  = [];
		$pk      = 'Id';
		foreach ((array) ($table['columns'] ?? []) as $column) {
			if (is_array($column) === false) {
				continue;
			}

			if (($column['pk'] ?? false) === true) {
				$pk = self::title(item: $column);
				continue;
			}

			if (self::stored(column: $column) === false) {
				continue;
			}

			$columns[] = $this->column(column: $column, namesById: $namesById);
			$stored[]  = $column;
		}

		$rows = [];
		foreach ((array) ($table['records'] ?? []) as $record) {
			if (is_array($record) === true) {
				$rows[(string) ($record[$pk] ?? count($rows))] = $this->row(record: $record, columns: $stored);
			}
		}

		$views = BaseViewNames::of(views: self::views(raw: ($table['views'] ?? [])));

		return new BaseTable(name: self::title(item: $table), columns: $columns, rows: $rows, views: $views);
	}//end table()

	/**
	 * NocoDB's views with the numeric view type 1 (form) named as `form`, so a form is not taken for a record view.
	 *
	 * @param mixed $raw The views as the meta API lists them.
	 *
	 * @return array<int, mixed>
	 */
	private static function views(mixed $raw): array {
		$views = [];
		if (is_array($raw) === false) {
			return $views;
		}

		foreach ($raw as $view) {
			if (is_array($view) === true && ($view['type'] ?? null) === self::FORM_VIEW) {
				$view['type'] = 'form';
			}

			$views[] = $view;
		}

		return $views;
	}//end views()

	/**
	 * Whether a column holds a value of its own to import.
	 *
	 * @param array<string, mixed> $column The column.
	 *
	 * @return bool
	 */
	private static function stored(array $column): bool {
		if (($column['system'] ?? false) === true || in_array(($column['uidt'] ?? ''), self::COMPUTED, true) === true) {
			return false;
		}

		return (in_array(($column['uidt'] ?? ''), self::LINKS, true) === false || (($column['colOptions']['type'] ?? '') !== 'hm'));
	}//end stored()

	/**
	 * One NocoDB column as a BaseColumn.
	 *
	 * @param array<string, mixed>  $column    The column.
	 * @param array<string, string> $namesById Table titles by NocoDB table id.
	 *
	 * @return BaseColumn
	 */
	private function column(array $column, array $namesById): BaseColumn {
		$name    = self::title(item: $column);
		$primary = (($column['pv'] ?? false) === true);
		$type    = (string) ($column['uidt'] ?? '');

		if (in_array($type, self::LINKS, true) === true) {
			$options = (array) ($column['colOptions'] ?? []);
			return new BaseColumn(
				name: $name,
				type: BaseColumn::TYPE_LINK,
				linkTable: ($namesById[(string) ($options['fk_related_model_id'] ?? '')] ?? null),
				multiple: (($options['type'] ?? 'mm') !== 'bt'),
				primary: $primary
			);
		}

		return new BaseColumn(name: $name, type: (self::TYPES[$type] ?? BaseColumn::TYPE_STRING), primary: $primary);
	}//end column()

	/**
	 * One record's values by column title.
	 *
	 * @param array<string, mixed>             $record  The record.
	 * @param array<int, array<string, mixed>> $columns The stored columns of its table.
	 *
	 * @return array<string, mixed>
	 */
	private function row(array $record, array $columns): array {
		$values = [];
		foreach ($columns as $column) {
			$name = self::title(item: $column);
			$values[$name] = self::value(raw: ($record[$name] ?? null), type: (string) ($column['uidt'] ?? ''));
		}

		return $values;
	}//end row()

	/**
	 * One cell as a neutral value.
	 *
	 * @param mixed  $raw  The cell as the records API gives it.
	 * @param string $type The column type.
	 *
	 * @return mixed
	 */
	private static function value(mixed $raw, string $type): mixed {
		if ($raw === null || $raw === '') {
			return null;
		}

		if (in_array($type, self::LINKS, true) === true) {
			return self::linkIds(raw: $raw);
		}

		return match ($type) {
			'MultiSelect' => self::options(raw: $raw),
			'Attachment' => BaseAttachments::fromCell(raw: $raw, keys: ['name' => 'title', 'size' => 'size', 'mime' => 'mimetype', 'url' => 'url']),
			'Checkbox' => (bool) $raw,
			'Number', 'Rating', 'Year' => self::number(raw: $raw, integer: true),
			'Decimal', 'Currency', 'Percent', 'Duration' => self::number(raw: $raw, integer: false),
			default => $raw,
		};
	}//end value()

	/**
	 * The linked row ids of a link cell: one record object or a list of them; a bare count is no link.
	 *
	 * @param mixed $raw The cell.
	 *
	 * @return list<string>
	 */
	private static function linkIds(mixed $raw): array {
		if (is_array($raw) === false) {
			return [];
		}

		if (array_is_list($raw) === false) {
			$raw = [$raw];
		}

		$ids = [];
		foreach ($raw as $link) {
			$id = $link;
			if (is_array($link) === true) {
				$id = ($link['Id'] ?? $link['id'] ?? null);
			}

			if (is_scalar($id) === true) {
				$ids[] = (string) $id;
			}
		}

		return $ids;
	}//end linkIds()

	/**
	 * The labels of a multi-select cell, which NocoDB gives comma separated.
	 *
	 * @param mixed $raw The cell.
	 *
	 * @return list<string>
	 */
	private static function options(mixed $raw): array {
		if (is_array($raw) === true) {
			return array_values(array_map('strval', $raw));
		}

		return array_values(array_filter(array_map('trim', explode(',', (string) $raw)), static fn (string $label): bool => $label !== ''));
	}//end options()

	/**
	 * A numeric cell as a number; anything else is kept as given.
	 *
	 * @param mixed $raw     The cell.
	 * @param bool  $integer Whether the column holds whole numbers.
	 *
	 * @return mixed
	 */
	private static function number(mixed $raw, bool $integer): mixed {
		if (is_numeric($raw) === false) {
			return $raw;
		}

		if ($integer === true) {
			return (int) $raw;
		}

		return (float) $raw;
	}//end number()

	/**
	 * The `title` of an item.
	 *
	 * @param array<string, mixed> $item The item.
	 *
	 * @return string
	 */
	private static function title(array $item): string {
		return trim((string) ($item['title'] ?? ''));
	}//end title()
}//end class
