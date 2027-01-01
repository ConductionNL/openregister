<?php

/**
 * OpenRegister TermKeys
 *
 * Keys and labels of the terms of a SPARQL update graph.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Update;

use OCA\OpenRegister\Db\MagicMapper\PredicateMap;

/**
 * Keys and labels of the terms of a SPARQL update graph.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
trait TermKeys {

	/**
	 * Whether a triple is an `rdf:type` statement.
	 *
	 * @param array<int,array<string,mixed>> $triple The triple.
	 *
	 * @return bool
	 */
	private static function isType(array $triple): bool {
		return ($triple[1]['value'] ?? null) === PredicateMap::RDF_TYPE;
	}//end isType()

	/**
	 * A term's grouping key.
	 *
	 * @param array<string,mixed> $term The term.
	 *
	 * @return string
	 */
	private static function key(array $term): string {
		return ($term['type'] ?? '') . ' ' . ($term['value'] ?? '');
	}//end key()

	/**
	 * A term as named in a refusal: the IRI, or `_:label` for a blank node.
	 *
	 * @param array<string,mixed> $term The term.
	 *
	 * @return string
	 */
	private static function label(array $term): string {
		if (($term['type'] ?? '') === 'bnode') {
			return '_:' . ($term['value'] ?? '');
		}

		return (string)($term['value'] ?? '');
	}//end label()
}//end class
