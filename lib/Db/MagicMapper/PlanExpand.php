<?php

/**
 * PlanExpand: compiles a plan's Expand to a derived table with one row per array element.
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

use Closure;
use OCA\OpenRegister\Db\MagicMapper\Plan\Expand;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;

/**
 * Compiles an Expand to `(SELECT "a".*, <element> AS "v", <index> AS "v_index"[, <field> AS "v_<field>"...]
 * FROM (<input>) AS "a" <expansion>) AS "a"`.
 *
 * The input is composed in full, with its own scans' rules, and keeps the alias of its first
 * leaf. The expansion is `JSON_TABLE` on MySQL and MariaDB (MySQL 8.0 and MariaDB 10.6 and up
 * have it, and the app already needs both), `jsonb_array_elements` on PostgreSQL and `json_each`
 * on SQLite. A column that holds no array expands to no rows.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.3
 */
final class PlanExpand {

	/**
	 * The alias of the expansion's own table, which the outer select never exposes.
	 */
	private const ELEMENTS = 'expansion_elements';

	/**
	 * Finds the alias of the input's first leaf.
	 *
	 * @var PlanUnion
	 */
	private readonly PlanUnion $unions;

	/**
	 * Build the compiler.
	 *
	 * @param Closure(PlanNode): ?CompiledScan $compose Composes the input into a full statement.
	 * @param ScanTable                        $dialect Quotes identifiers for the platform.
	 */
	public function __construct(
		private readonly Closure $compose,
		private readonly ScanTable $dialect,
	) {
		$this->unions = new PlanUnion(compose: $compose, dialect: $dialect);
	}//end __construct()

	/**
	 * Whether the node is an Expand, which this compiler turns into a derived table.
	 *
	 * @param PlanNode $node The node.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.3
	 */
	public function handles(PlanNode $node): bool {
		return $node instanceof Expand;
	}//end handles()

	/**
	 * The expanded input as a derived table.
	 *
	 * @param PlanNode $expand The Expand node.
	 *
	 * @return CompiledScan|null The derived table, or null when the input cannot be compiled.
	 *
	 * @throws InvalidPlan When the node is not an Expand, or the input has no alias to read the column from.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.3
	 */
	public function compile(PlanNode $expand): ?CompiledScan {
		if (($expand instanceof Expand) === false) {
			throw new InvalidPlan(message: 'Only an Expand node is compiled here');
		}

		$alias = $this->dialect->quoted(column: $this->unions->leftAlias(node: $expand->input));
		$input = ($this->compose)($expand->input);
		if ($input === null) {
			return null;
		}

		$column = $alias.'.'.$this->dialect->quoted(column: $expand->column);
		$parts  = $this->parts(column: $column, elements: $this->dialect->quoted(column: self::ELEMENTS));
		$sql    = '(SELECT '.$alias.'.*, '.$this->selected(expand: $expand, parts: $parts);
		$sql   .= ' FROM ('.$input->sql.') AS '.$alias.$parts['from'].') AS '.$alias;

		return new CompiledScan(sql: $sql, bindings: $input->bindings);
	}//end compile()

	/**
	 * The columns the expansion adds: the element, its position and each requested field.
	 *
	 * @param Expand                                          $expand The expand.
	 * @param array{element: string, index: string, from: string} $parts  The platform's parts.
	 *
	 * @return string The select list.
	 */
	private function selected(Expand $expand, array $parts): string {
		$columns = [
			$parts['element'].' AS '.$this->dialect->quoted(column: $expand->variable),
			$parts['index'].' AS '.$this->dialect->quoted(column: $expand->variable.'_index'),
		];
		foreach ($expand->fields as $field) {
			$columns[] = $this->field(element: $parts['element'], field: $field).' AS '.$this->dialect->quoted(column: $expand->variable.'_'.$field);
		}

		return implode(', ', $columns);
	}//end selected()

	/**
	 * The value of one field inside an element, as text, for the platform.
	 *
	 * The field is a plain identifier (Expand checks it), so it is safe inside the path literal.
	 *
	 * @param string $element The element expression.
	 * @param string $field   The field.
	 *
	 * @return string The expression.
	 */
	private function field(string $element, string $field): string {
		if ($this->dialect->isPostgres() === true) {
			return '('.$element." ->> '".$field."')";
		}

		if ($this->dialect->platform === 'mysql') {
			return 'JSON_UNQUOTE(JSON_EXTRACT('.$element.", '\$.".$field."'))";
		}

		return 'json_extract('.$element.", '\$.".$field."')";
	}//end field()

	/**
	 * The element, the index and the join of the expansion, for the platform.
	 *
	 * @param string $column   The quoted, qualified array column.
	 * @param string $elements The quoted alias of the expansion table.
	 *
	 * @return array{element: string, index: string, from: string}
	 */
	private function parts(string $column, string $elements): array {
		if ($this->dialect->isPostgres() === true) {
			return self::postgresParts(column: $column, elements: $elements);
		}

		if ($this->dialect->platform === 'mysql') {
			return self::mysqlParts(column: $column, elements: $elements);
		}

		return self::sqliteParts(column: $column, elements: $elements);
	}//end parts()

	/**
	 * The parts on PostgreSQL: `jsonb_array_elements` with its ordinality.
	 *
	 * @param string $column   The quoted, qualified array column.
	 * @param string $elements The quoted alias of the expansion table.
	 *
	 * @return array{element: string, index: string, from: string}
	 */
	private static function postgresParts(string $column, string $elements): array {
		$array = "CASE WHEN jsonb_typeof({$column}::jsonb) = 'array' THEN {$column}::jsonb ELSE '[]'::jsonb END";

		return [
			'element' => $elements.'.e',
			'index'   => '('.$elements.'.i - 1)',
			'from'    => ' CROSS JOIN LATERAL jsonb_array_elements('.$array.') WITH ORDINALITY AS '.$elements.'(e, i)',
		];
	}//end postgresParts()

	/**
	 * The parts on MySQL and MariaDB: `JSON_TABLE` with its ordinality.
	 *
	 * @param string $column   The quoted, qualified array column.
	 * @param string $elements The quoted alias of the expansion table.
	 *
	 * @return array{element: string, index: string, from: string}
	 */
	private static function mysqlParts(string $column, string $elements): array {
		$array = "CASE WHEN JSON_TYPE({$column}) = 'ARRAY' THEN {$column} ELSE '[]' END";

		return [
			'element' => $elements.'.e',
			'index'   => '('.$elements.'.i - 1)',
			'from'    => ', JSON_TABLE('.$array.", '\$[*]' COLUMNS (i FOR ORDINALITY, e JSON PATH '\$')) AS ".$elements,
		];
	}//end mysqlParts()

	/**
	 * The parts on SQLite: `json_each`, whose key is already the 0-based position.
	 *
	 * @param string $column   The quoted, qualified array column.
	 * @param string $elements The quoted alias of the expansion table.
	 *
	 * @return array{element: string, index: string, from: string}
	 */
	private static function sqliteParts(string $column, string $elements): array {
		$array = "CASE WHEN json_type({$column}) = 'array' THEN {$column} ELSE '[]' END";

		return [
			'element' => $elements.'.value',
			'index'   => $elements.'.key',
			'from'    => ', json_each('.$array.') AS '.$elements,
		];
	}//end sqliteParts()
}//end class
