<?php

/**
 * ScanUnpivot: turns the rows of a compiled scan into (subject, predicate, object, datatype, lang) triples.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\Plan\QueryTooComplex;

/**
 * Unpivots a scan's rows into triples, one `UNION ALL` branch per property the caller may read.
 *
 * Every branch reads the same rule-bearing row set, so the access rules of the scan hold for
 * every triple, and a property the caller may not read never becomes a predicate. A null value
 * yields no triple. The number of unpivoted columns is counted over the whole plan, so one
 * instance belongs to one plan; past the cap the plan fails with `query_too_complex`.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.2
 */
final class ScanUnpivot {

	/**
	 * The default cap on the number of unpivoted columns per plan.
	 */
	public const COLUMN_CAP = 2000;

	/**
	 * The XML Schema namespace the datatypes are named in.
	 */
	private const XSD = 'http://www.w3.org/2001/XMLSchema#';

	/**
	 * The datatype of a property, by its JSON Schema format, then by its type.
	 */
	private const DATATYPES = [
		'date'      => 'date',
		'date-time' => 'dateTime',
		'string'    => 'string',
		'integer'   => 'integer',
		'number'    => 'decimal',
		'boolean'   => 'boolean',
	];

	/**
	 * The columns of a triple, in order.
	 */
	private const TRIPLE = ['subject', 'predicate', 'object', 'datatype', 'lang'];

	/**
	 * The number of columns unpivoted so far in this plan.
	 *
	 * @var integer
	 */
	private int $unpivoted = 0;

	/**
	 * Build the unpivot for one plan.
	 *
	 * @param ScanColumns $columns The caller's visible columns.
	 * @param ScanTable   $dialect The database dialect, for quoting and the text cast.
	 * @param integer     $cap     The most columns the plan may unpivot.
	 */
	public function __construct(
		private readonly ScanColumns $columns,
		private readonly ScanTable $dialect,
		private readonly int $cap = self::COLUMN_CAP,
	) {
	}//end __construct()

	/**
	 * The triples of a scan's rows.
	 *
	 * @param CompiledScan $rows    The scan's row set with its rules, not yet aliased.
	 * @param ScanSubject  $subject The schema and table scanned.
	 *
	 * @return CompiledScan The triple set, not yet aliased.
	 *
	 * @throws QueryTooComplex When the plan unpivots more columns than the cap.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.2
	 */
	public function triples(CompiledScan $rows, ScanSubject $subject): CompiledScan {
		$properties = $this->columns->visibleProperties(subject: $subject);
		$this->count(columns: count($properties));
		if ($properties === []) {
			return new CompiledScan(sql: $this->noTriples());
		}

		$branches = [];
		$bindings = [];
		foreach ($this->distinctColumns(properties: $properties) as $property => $column) {
			$datatype   = $this->datatype(subject: $subject, property: $property);
			$branches[] = $this->branch(rows: $rows->sql, object: $this->objectExpression(column: $column, datatype: $datatype));
			$bindings[] = [$property, $datatype, ...$rows->bindings];
		}

		return new CompiledScan(sql: implode(' UNION ALL ', $branches), bindings: array_merge(...$bindings));
	}//end triples()

	/**
	 * Count the columns of one scan against the plan's cap.
	 *
	 * @param integer $columns The columns this scan unpivots.
	 *
	 * @return void
	 *
	 * @throws QueryTooComplex When the plan's total passes the cap.
	 */
	private function count(int $columns): void {
		$this->unpivoted += $columns;
		if ($this->unpivoted > $this->cap) {
			throw new QueryTooComplex(reason: 'the plan unpivots '.$this->unpivoted.' columns, more than the cap of '.$this->cap);
		}
	}//end count()

	/**
	 * Keep the first property of each column: two property names can sanitise to one column,
	 * and that column yields its triples once.
	 *
	 * @param array<string, string> $properties The visible properties, by name to column.
	 *
	 * @return array<string, string>
	 */
	private function distinctColumns(array $properties): array {
		return array_unique($properties);
	}//end distinctColumns()

	/**
	 * The object of a triple: the column, or for a boolean the text `true` or `false`.
	 *
	 * PostgreSQL stores a boolean and SQLite and MySQL an integer, so a boolean is normalised to one lexical form.
	 *
	 * @param string      $column   The column name.
	 * @param string|null $datatype The property's XML Schema datatype.
	 *
	 * @return string The expression over the scan's row alias.
	 */
	private function objectExpression(string $column, ?string $datatype): string {
		$object = $this->dialect->quoted(column: 'u').'.'.$this->dialect->quoted(column: $column);
		if ($datatype === self::XSD.'boolean') {
			return "(CASE WHEN ".$object." THEN 'true' WHEN NOT ".$object." THEN 'false' END)";
		}

		return $object;
	}//end objectExpression()

	/**
	 * One branch: the triples of one column over the scan's rows.
	 *
	 * The predicate and datatype are bound, never written into the SQL, because a property name is user data.
	 *
	 * @param string $rows   The scan's row set.
	 * @param string $object The object expression of the column.
	 *
	 * @return string
	 */
	private function branch(string $rows, string $object): string {
		$row = $this->dialect->quoted(column: 'u');

		return 'SELECT '.$row.'.'.$this->dialect->quoted(column: '_uuid').' AS '.$this->dialect->quoted(column: 'subject')
			.', '.$this->text(expression: '?').' AS '.$this->dialect->quoted(column: 'predicate')
			.', '.$this->text(expression: $object).' AS '.$this->dialect->quoted(column: 'object')
			.', '.$this->text(expression: '?').' AS '.$this->dialect->quoted(column: 'datatype')
			.', '.$this->text(expression: 'NULL').' AS '.$this->dialect->quoted(column: 'lang')
			.' FROM ('.$rows.') AS '.$row.' WHERE '.$object.' IS NOT NULL';
	}//end branch()

	/**
	 * A triple set without rows, for a scan with no property the caller may read.
	 *
	 * @return string
	 */
	private function noTriples(): string {
		$columns = array_map(
			fn (string $name): string => $this->text(expression: 'NULL').' AS '.$this->dialect->quoted(column: $name),
			self::TRIPLE
		);

		// A derived table gives the SELECT a FROM that every dialect accepts; MySQL and MariaDB refuse a bare WHERE.
		$none = $this->dialect->quoted(column: 'u');

		return 'SELECT '.implode(', ', $columns).' FROM (SELECT 1 AS '.$this->dialect->quoted(column: 'one').') AS '.$none.' WHERE 1 = 0';
	}//end noTriples()

	/**
	 * The XML Schema datatype of a property, or null when its type names none.
	 *
	 * @param ScanSubject $subject  The schema scanned.
	 * @param string      $property The property.
	 *
	 * @return string|null
	 */
	private function datatype(ScanSubject $subject, string $property): ?string {
		$definition = $subject->schema->getProperties()[$property] ?? [];
		$name       = self::datatypeName(key: $definition['format'] ?? null) ?? self::datatypeName(key: $definition['type'] ?? null);
		if ($name === null) {
			return null;
		}

		return self::XSD.$name;
	}//end datatype()

	/**
	 * The datatype name a JSON Schema format or type maps to, or null for anything else,
	 * a list of types included.
	 *
	 * @param mixed $key The format or type as the schema declares it.
	 *
	 * @return string|null
	 */
	private static function datatypeName(mixed $key): ?string {
		if (is_string($key) === false) {
			return null;
		}

		return self::DATATYPES[$key] ?? null;
	}//end datatypeName()

	/**
	 * An expression cast to the dialect's text type.
	 *
	 * @param string $expression The expression.
	 *
	 * @return string
	 */
	private function text(string $expression): string {
		if ($this->dialect->platform === 'mysql') {
			return 'CAST('.$expression.' AS CHAR)';
		}

		return 'CAST('.$expression.' AS TEXT)';
	}//end text()
}//end class
