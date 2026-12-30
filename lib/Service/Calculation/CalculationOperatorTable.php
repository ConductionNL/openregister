<?php

/**
 * OpenRegister CalculationOperatorTable
 *
 * The calculation operator catalogue, read from calculation-operators.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

/**
 * The operator vocabulary of calculations, as the shipped table describes it.
 *
 * The table used to be read through a public static on CalculationEvaluator,
 * which is a service with collaborators. Readers that only need the table
 * (the catalogue, the annotation validator, the rule dialect) read it here, so
 * none of them reaches into the evaluator by class name. It holds nothing but
 * the decoded file and has no collaborators.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class CalculationOperatorTable {

	/**
	 * The decoded operator catalogue, null until first read.
	 *
	 * @var array<string, array{category: string, arity: string, operands: array<int, string>, result: string, description: string}>|null
	 */
	private static ?array $operators = null;

	/**
	 * Every operator, keyed by name, with its category, arity, operands, result and description.
	 *
	 * Read once per process from calculation-operators.json beside this class.
	 *
	 * @return array<string, array{category: string, arity: string, operands: array<int, string>, result: string, description: string}>
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public static function all(): array {
		if (self::$operators === null) {
			self::$operators = json_decode((string) file_get_contents(__DIR__.'/calculation-operators.json'), true, 8, JSON_THROW_ON_ERROR);
		}

		return self::$operators;
	}//end all()

	/**
	 * Whether the catalogue declares this operator.
	 *
	 * @param string $op The operator name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public static function has(string $op): bool {
		return array_key_exists($op, self::all());
	}//end has()
}//end class
