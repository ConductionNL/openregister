<?php

/**
 * OpenRegister Schema Import — the property name an RDF IRI gives.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Rdf;
/**
 * The last segment of an IRI (after # or /), camelCased over hyphens, underscores and spaces:
 * `.../ligt-in-buurt` is `ligtInBuurt`, `...#Boom` stays `Boom`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfLocalName {

	/**
	 * The name.
	 *
	 * @param string $iri The IRI.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function of(string $iri): string {
		$segment = (string) preg_replace('~^.*[#/]~', '', rtrim($iri, '#/'));
		$parts   = (array) preg_split('~[-\s_]+~', $segment, -1, PREG_SPLIT_NO_EMPTY);
		$first   = (string) array_shift($parts);
		return $first.implode('', array_map('ucfirst', $parts));
	}//end of()

}//end class
