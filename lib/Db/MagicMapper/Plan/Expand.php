<?php

/**
 * OpenRegister Expand
 *
 * Expands an array column of objects into one row per element.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * Turns the array in one column of its input into one row per element.
 *
 * Each output row keeps the input row's columns and adds `<variable>`, the element as JSON,
 * `<variable>_index`, its position in the array counted from 0, and `<variable>_<field>` for each
 * field named, the value of that field inside the element. A filter on a nested field is then a
 * plain filter on that column. The layer above builds the skolem subject with subject(). A row whose column holds no array has no
 * element and gives no row, as a pattern into a missing array does. The read rules sit in the
 * scans under the input, so the expansion cannot show an element of a row the caller may not read.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.3
 */
final class Expand implements PlanNode {

	/**
	 * The array column of the input's first scan.
	 *
	 * @var string
	 */
	public readonly string $column;

	/**
	 * The name of the element column; the position column is `<variable>_index`.
	 *
	 * @var string
	 */
	public readonly string $variable;

	/**
	 * Fields of an element read as columns `<variable>_<field>`.
	 *
	 * @var list<string>
	 */
	public readonly array $fields;

	/**
	 * Wrap a plan.
	 *
	 * @param PlanNode     $input  The plan under this node.
	 * @param ExpandTarget $target The column, the variable and the fields.
	 */
	public function __construct(
		public readonly PlanNode $input,
		ExpandTarget $target,
	) {
		$this->column   = $target->column;
		$this->variable = $target->element->variable;
		$this->fields   = $target->element->fields;
	}//end __construct()

	/**
	 * The skolem subject of one element: `{document}#this/<column>/<index>`.
	 *
	 * @param string $document The document IRI of the object the row came from, without `#this`.
	 * @param int    $index    The element's position, as the `<variable>_index` column gives it.
	 *
	 * @return string The IRI.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.3
	 */
	public function subject(string $document, int $index): string {
		return $document.'#this/'.$this->column.'/'.$index;
	}//end subject()

	/**
	 * The plan under this node.
	 *
	 * @return list<PlanNode>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.3
	 */
	#[\Override]
	public function children(): array {
		return [$this->input];
	}//end children()
}//end class
