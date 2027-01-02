<?php

/**
 * ScanCompiler: compiles one plan scan to a derived table that carries every scan rule.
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

use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\QueryTooComplex;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanMode;

/**
 * Compiles one `Scan` of a query plan to a derived table.
 *
 * The table is read only through ScanRules, so the lifecycle defaults, the
 * draft and preserved lenses, the organisation boundary and the row-level read
 * rule sit inside every scan; nothing a plan joins, filters or projects above
 * it can reach a row the list would hide (REQ-SEA-003, REQ-SAC-001). Its
 * columns come from ScanColumns, so a property the caller may not read is
 * NULL before any node above the scan sees it. A scan in unpivot mode reads
 * the same rule-bearing rows and turns them into triples through ScanUnpivot
 * (REQ-SEA-004).
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanCompiler {

	/**
	 * A scan alias: a plain identifier, so it can be quoted without escaping.
	 */
	private const ALIAS = '/^[A-Za-z_][A-Za-z0-9_]{0,62}$/';

	/**
	 * Build the compiler for one caller.
	 *
	 * @param ScanRules        $rules   The caller's scan rules
	 * @param ScanColumns      $columns The columns the caller may read
	 * @param ScanUnpivot|null $unpivot The plan's unpivot, or null when this compiler cannot unpivot
	 */
	public function __construct(
		private readonly ScanRules $rules,
		private readonly ScanColumns $columns,
		private readonly ?ScanUnpivot $unpivot = null,
	) {
	}//end __construct()

	/**
	 * The scan as a derived table, or null when its organisation scope cannot be expressed in SQL
	 * or its table has no column to select. Only the columns the caller may read carry values.
	 *
	 * @param Scan         $scan     The plan's scan
	 * @param ResolvedScan $resolved Its schema, table and the caller's access
	 *
	 * @return CompiledScan|null
	 *
	 * @throws InvalidPlan     When the alias is not a plain identifier, or the scan unpivots and this compiler cannot.
	 * @throws QueryTooComplex When an unpivot passes the plan's column cap.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.2
	 */
	public function compile(Scan $scan, ResolvedScan $resolved): ?CompiledScan {
		if (preg_match(self::ALIAS, $scan->alias) !== 1) {
			throw new InvalidPlan(message: 'A scan alias must be a plain identifier: '.$scan->alias);
		}

		$rows = $this->rows(resolved: $resolved);
		if ($rows === null) {
			return null;
		}

		if ($scan->mode() === ScanMode::UNPIVOT) {
			$rows = $this->unpivotFor(scan: $scan)->triples(rows: $rows, subject: $resolved->subject);
		}

		return new CompiledScan(sql: '('.$rows->sql.') AS '.$resolved->subject->table->quoted(column: $scan->alias), bindings: $rows->bindings);
	}//end compile()

	/**
	 * The scan's rule-bearing row set, not yet aliased, or null when its organisation scope cannot
	 * be expressed in SQL or its table has no column to select.
	 *
	 * @param ResolvedScan $resolved Its schema, table and the caller's access
	 *
	 * @return CompiledScan|null
	 */
	private function rows(ResolvedScan $resolved): ?CompiledScan {
		$predicates = $this->rules->predicates(subject: $resolved->subject, access: $resolved->access);
		$select     = $this->columns->selectList(subject: $resolved->subject);
		if ($predicates === null || $select === null) {
			return null;
		}

		$table = $resolved->subject->table;
		$from  = 'SELECT '.$select.' FROM '.$table->quoted(column: '*PREFIX*'.$table->name).self::where(predicates: $predicates);

		return new CompiledScan(sql: $from, bindings: self::bindings(predicates: $predicates));
	}//end rows()

	/**
	 * The plan's unpivot, for a scan in unpivot mode.
	 *
	 * @param Scan $scan The plan's scan
	 *
	 * @return ScanUnpivot
	 *
	 * @throws InvalidPlan When this compiler cannot unpivot.
	 */
	private function unpivotFor(Scan $scan): ScanUnpivot {
		if ($this->unpivot === null) {
			throw new InvalidPlan(message: 'This plan executor cannot unpivot scan '.$scan->alias);
		}

		return $this->unpivot;
	}//end unpivotFor()

	/**
	 * The WHERE clause of the predicates, or nothing when there are none.
	 *
	 * @param array<int, ScanPredicate> $predicates The scan's predicates
	 *
	 * @return string
	 */
	private static function where(array $predicates): string {
		if ($predicates === []) {
			return '';
		}

		return ' WHERE '.implode(' AND ', array_map(static fn (ScanPredicate $predicate): string => $predicate->sql, $predicates));
	}//end where()

	/**
	 * The bindings of the predicates, in placeholder order.
	 *
	 * @param array<int, ScanPredicate> $predicates The scan's predicates
	 *
	 * @return array<int, mixed>
	 */
	private static function bindings(array $predicates): array {
		return array_merge([], ...array_map(static fn (ScanPredicate $predicate): array => $predicate->bindings, $predicates));
	}//end bindings()
}//end class
