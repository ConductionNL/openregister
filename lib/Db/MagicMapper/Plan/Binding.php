<?php

/**
 * OpenRegister Binding
 *
 * A variable and the expression an extend binds to it.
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
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * A variable and the expression an extend binds to it.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class Binding {

	/**
	 * Bind an expression to a variable.
	 *
	 * @param string               $variable   The variable to bind.
	 * @param array<string, mixed> $expression The expression.
	 */
	public function __construct(
		public readonly string $variable,
		public readonly array $expression,
	) {
	}//end __construct()
}//end class
