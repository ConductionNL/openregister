<?php

/**
 * OpenRegister TermText
 *
 * The text a string constraint reads from an RDF term.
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
 * The text of a term as SPARQL's str() gives it: an IRI, or a literal's
 * lexical form. A blank node has none.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class TermText {

	/**
	 * The text of a term, or null for a blank node.
	 *
	 * @param Resource|Literal $node The term.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function of(Resource|Literal $node): ?string {
		if ($node instanceof Literal) {
			return (string)$node->toRdfPhp()['value'];
		}

		if ($node->isBNode() === true) {
			return null;
		}

		return $node->getUri();
	}//end of()

	/**
	 * The length in characters of a term's text, or null for a blank node.
	 *
	 * @param Resource|Literal $node The term.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function length(Resource|Literal $node): ?int {
		$text = $this->of(node: $node);
		if ($text === null) {
			return null;
		}

		return mb_strlen($text);
	}//end length()
}//end class
