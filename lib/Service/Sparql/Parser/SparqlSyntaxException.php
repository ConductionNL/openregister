<?php

/**
 * OpenRegister SparqlSyntaxException.
 *
 * SPARQL text that does not follow the grammar, with the spot where it went wrong.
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

use InvalidArgumentException;

/**
 * A syntax error at a line and column, optionally naming what was expected there.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
 */
final class SparqlSyntaxException extends InvalidArgumentException {
	/**
	 * Build the error; the message names the spot.
	 *
	 * @param string $problem      What is wrong, without the position.
	 * @param int    $sparqlLine   The line in the SPARQL text, from 1.
	 * @param int    $sparqlColumn The column in the SPARQL text, from 1.
	 * @param string $expected     What the grammar expected there, or empty.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
	 */
	public function __construct(
		string $problem,
		public readonly int $sparqlLine,
		public readonly int $sparqlColumn,
		public readonly string $expected='',
	) {
		parent::__construct(message: sprintf('%s at line %d, column %d', $problem, $sparqlLine, $sparqlColumn));
	}//end __construct()
}//end class
