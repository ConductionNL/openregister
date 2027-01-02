<?php

/**
 * OpenRegister SameTerm
 *
 * Whether a value node is a given RDF term.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl\Constraint;

use EasyRdf\Literal;
use EasyRdf\Resource;

/**
 * RDF term equality between a value node and an RDF/PHP term.
 *
 * Two terms are the same when kind, lexical form, datatype and language tag
 * all agree; an IRI and a literal with the same text are different terms.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
 */
final class SameTerm {

	/**
	 * Whether the node is the term.
	 *
	 * @param Resource|Literal      $node The value node.
	 * @param array<string, string> $term The term as RDF/PHP.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	public function matches(Resource|Literal $node, array $term): bool {
		$nodeTerm = $node->toRdfPhp();
		ksort($nodeTerm);
		ksort($term);

		return $nodeTerm === $term;
	}//end matches()

	/**
	 * Whether the node is one of the terms.
	 *
	 * @param Resource|Literal                  $node  The value node.
	 * @param list<array<string, string>> $terms The terms as RDF/PHP.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	public function among(Resource|Literal $node, array $terms): bool {
		foreach ($terms as $term) {
			if ($this->matches(node: $node, term: $term) === true) {
				return true;
			}
		}

		return false;
	}//end among()
}//end class
