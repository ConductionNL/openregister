<?php

/**
 * PlanInlineRows: compiles a plan's inline rows (SPARQL VALUES) to a derived table.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\Values;

/**
 * Compiles inline rows to `(SELECT ? AS "v", ... UNION ALL SELECT ?, ...) AS "alias"`.
 *
 * Every value is a positional binding, in row order. The rows read no table, so no access
 * rule applies to them: they hold only what the plan's author wrote. Without rows the
 * derived table has the variables as columns and no row.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanInlineRows {

	private const IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]{0,62}$/';

	/**
	 * Build the compiler for one platform's quoting.
	 *
	 * @param ScanTable $dialect Quotes identifiers for the platform.
	 */
	public function __construct(
		private readonly ScanTable $dialect,
	) {
	}//end __construct()

	/**
	 * The derived table of the inline rows, with its bindings.
	 *
	 * @param Values $values The inline rows.
	 *
	 * @return CompiledScan The derived table and its bindings.
	 *
	 * @throws InvalidPlan When the alias or a variable is not a plain identifier, or there are no variables.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function compile(Values $values): CompiledScan {
		$this->assertIdentifiers(values: $values);
		$alias = ' AS '.$this->dialect->quoted(column: $values->alias);
		if ($values->rows === []) {
			return new CompiledScan(sql: '('.$this->firstRow(values: $values, placeholder: 'NULL').' WHERE 1 = 0)'.$alias);
		}

		$selects  = [$this->firstRow(values: $values, placeholder: '?')];
		$bindings = array_values($values->rows[0]);
		foreach (array_slice($values->rows, 1) as $row) {
			$selects[] = 'SELECT '.implode(', ', array_fill(0, count($row), '?'));
			$bindings  = array_merge($bindings, array_values($row));
		}

		return new CompiledScan(sql: '('.implode(' UNION ALL ', $selects).')'.$alias, bindings: $bindings);
	}//end compile()

	/**
	 * The first SELECT, which names the columns after the variables.
	 *
	 * @param Values $values      The inline rows.
	 * @param string $placeholder What each column selects.
	 *
	 * @return string The SELECT.
	 */
	private function firstRow(Values $values, string $placeholder): string {
		$columns = array_map(fn (string $variable): string => $placeholder.' AS '.$this->dialect->quoted(column: $variable), $values->variables);

		return 'SELECT '.implode(', ', $columns);
	}//end firstRow()

	/**
	 * Refuse an alias or a variable that is not a plain identifier, and rows without variables.
	 *
	 * @param Values $values The inline rows.
	 *
	 * @return void
	 *
	 * @throws InvalidPlan When one is not.
	 */
	private function assertIdentifiers(Values $values): void {
		if ($values->variables === []) {
			throw new InvalidPlan(message: 'Inline rows need at least one variable');
		}

		foreach ([$values->alias, ...$values->variables] as $identifier) {
			if (preg_match(self::IDENTIFIER, $identifier) !== 1) {
				throw new InvalidPlan(message: 'Inline rows must name plain identifiers: '.$identifier);
			}
		}
	}//end assertIdentifiers()
}//end class
