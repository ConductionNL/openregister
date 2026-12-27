<?php

/**
 * OpenRegister Token.
 *
 * One token of SPARQL text: its kind, its value and where it starts.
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
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Parser;

/**
 * A token with the line and column (both from 1) of its first character.
 *
 * The value is the token's meaning, not its spelling: an IRI without its angle
 * brackets, a variable without `?` or `$`, a string unescaped, a keyword in
 * upper case (except `a`).
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
 */
final class Token {
	/**
	 * Hold the token.
	 *
	 * @param TokenType $type   The terminal kind.
	 * @param string    $value  The token's meaning.
	 * @param int       $line   The line of its first character, from 1.
	 * @param int       $column The column of its first character, from 1.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
	 */
	public function __construct(
		public readonly TokenType $type,
		public readonly string $value,
		public readonly int $line,
		public readonly int $column,
	) {
	}//end __construct()
}//end class
