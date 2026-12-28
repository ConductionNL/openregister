<?php

/**
 * OpenRegister URN relation terms
 *
 * Turns a URN relation object into the related thing IRI, or into a blank node marked unresolved.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rdf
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

namespace OCA\OpenRegister\Service\Rdf;


use OCA\OpenRegister\Service\UrnServiceInterface;

/**
 * Relation objects that are URNs, per design section 3.4.
 *
 * A URN of this instance resolves through UrnService to the related document IRI, and the quad's object
 * becomes that thing IRI (`{doc}#this`). A URN that does not resolve becomes a blank node carrying
 * `or:urn` and `or:unresolved true`, so the reference survives without inventing an IRI. Every other
 * object is left as it is.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
 */
class UrnRelationTerms {

	/**
	 * The `or:urn` predicate.
	 */
	public const URN = QuadsFromJsonLd::OR_NAMESPACE.'urn';

	/**
	 * The `or:unresolved` predicate.
	 */
	public const UNRESOLVED = QuadsFromJsonLd::OR_NAMESPACE.'unresolved';

	/**
	 * Constructor.
	 *
	 * @param UrnServiceInterface $urns Resolves this instance's URNs to object URLs.
	 */
	public function __construct(private readonly UrnServiceInterface $urns) {
	}//end __construct()

	/**
	 * The quads with every URN object replaced.
	 *
	 * @param array<int, array<string, string>> $quads The quads.
	 *
	 * @return array<int, array<string, string>> The quads, plus two per unresolved URN.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
	 */
	public function apply(array $quads): array {
		$terms = [];
		$extra = [];
		foreach ($quads as $index => $quad) {
			if (str_starts_with(strtolower($quad['object']), 'urn:') === false) {
				continue;
			}

			$urn = $quad['object'];
			if (array_key_exists($urn, $terms) === false) {
				$terms[$urn] = $this->term(urn: $urn, index: count($terms));
				$extra = array_merge($extra, $this->unresolvedQuads(urn: $urn, quad: array_merge($quad, ['object' => $terms[$urn]])));
			}

			$quads[$index]['object'] = $terms[$urn];
		}

		return array_merge($quads, $extra);
	}//end apply()

	/**
	 * The term a URN becomes: the resolved thing IRI, else a fresh blank node.
	 *
	 * @param string $urn   The URN.
	 * @param int    $index Its position among this call's URNs, for a unique blank node label.
	 *
	 * @return string The term.
	 */
	private function term(string $urn, int $index): string {
		$url = $this->urns->resolveUrl(urn: $urn);
		if ($url === null) {
			return '_:urn'.$index;
		}

		return $url.'#this';
	}//end term()

	/**
	 * The two quads that describe an unresolved URN's blank node; none for a resolved one.
	 *
	 * @param string                $urn  The URN.
	 * @param array<string, string> $quad A quad whose object is the URN's term (its graph is reused).
	 *
	 * @return array<int, array<string, string>> The quads.
	 */
	private function unresolvedQuads(string $urn, array $quad): array {
		$node = $quad['object'];
		if (str_starts_with($node, '_:') === false) {
			return [];
		}

		$graph = array_intersect_key($quad, ['graph' => true]);
		return [
			['subject' => $node, 'predicate' => self::URN, 'object' => '"'.$urn.'"'] + $graph,
			['subject' => $node, 'predicate' => self::UNRESOLVED, 'object' => '"true"^^http://www.w3.org/2001/XMLSchema#boolean'] + $graph,
		];
	}//end unresolvedQuads()
}//end class
