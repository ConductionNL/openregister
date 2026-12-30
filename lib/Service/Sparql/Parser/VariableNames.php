<?php

/**
 * OpenRegister VariableNames.
 *
 * The variable names that occur in a SPARQL term, expression or pattern.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Parser;

/**
 * Collects the variable names under any nested value of the algebra: a term, a triple list,
 * an expression. Shared by the scope rules and the filter placement.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
 */
final class VariableNames {

	/**
	 * Every variable name under a value, each once, in order of first appearance.
	 *
	 * @param mixed $value A term, an expression, a triple list or any nested array.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.4
	 */
	public function in(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		if (($value['type'] ?? '') === 'var') {
			return [$value['value']];
		}

		$names = [];
		foreach ($value as $child) {
			$names = array_merge($names, $this->in(value: $child));
		}

		return array_values(array_unique($names));
	}//end in()
}//end class
