<?php

/**
 * OpenRegister Schema Import — reads the version an RDF document declares.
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
use EasyRdf\Graph;

/**
 * The upstream version of design.md 6b: the first of `owl:versionInfo`, `pav:version`,
 * `dcterms:modified` and `schema:schemaVersion` (http or https) that any subject in the
 * document carries, preferring an `owl:Ontology` subject. Null when there is none, so the
 * caller falls back to the ETag or commit.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfDocumentVersion {

	/**
	 * The version predicates, in order.
	 *
	 * @var array<int, string>
	 */
	private const PREDICATES = [
		'http://www.w3.org/2002/07/owl#versionInfo',
		'http://purl.org/pav/version',
		'http://purl.org/dc/terms/modified',
		'http://schema.org/schemaVersion',
		'https://schema.org/schemaVersion',
	];

	/**
	 * The declared version, or null.
	 *
	 * @param Graph $graph The parsed document.
	 *
	 * @return string|null The version.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function of(Graph $graph): ?string {
		foreach (self::PREDICATES as $predicate) {
			$value = $this->firstValue(graph: $graph, predicate: $predicate);
			if ($value !== null) {
				return $value;
			}
		}

		return null;
	}//end of()

	/**
	 * The value of a predicate on the ontology subject, else on any subject.
	 *
	 * @param Graph  $graph     The graph.
	 * @param string $predicate The predicate IRI.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function firstValue(Graph $graph, string $predicate): ?string {
		$subjects = array_merge($graph->allOfType('owl:Ontology'), $graph->resources());
		foreach ($subjects as $subject) {
			$value = $subject->get('<'.$predicate.'>');
			if ($value !== null && trim((string) $value) !== '') {
				return trim((string) $value);
			}
		}

		return null;
	}//end firstValue()

}//end class
