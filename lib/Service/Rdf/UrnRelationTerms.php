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
	 * URN to its term, for the apply() call in progress.
	 *
	 * @var array<string, string>
	 */
	private array $terms = [];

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
		$this->terms = [];
		$extra       = [];
		foreach ($quads as $index => $quad) {
			$urn = $quad['object'];
			if (str_starts_with(strtolower($urn), 'urn:') === true) {
				$extra = array_merge($extra, $this->remember(urn: $urn, quad: $quad));
				$quads[$index]['object'] = $this->terms[$urn];
			}
		}

		return array_merge($quads, $extra);
	}//end apply()

	/**
	 * Resolve a URN once: store its term and return the quads an unresolved one adds.
	 *
	 * @param string                $urn  The URN.
	 * @param array<string, string> $quad The quad holding it (its graph is reused).
	 *
	 * @return array<int, array<string, string>> The quads to add; none for a URN seen before or resolved.
	 */
	private function remember(string $urn, array $quad): array {
		if (array_key_exists($urn, $this->terms) === true) {
			return [];
		}

		$this->terms[$urn] = $this->term(urn: $urn, index: count($this->terms));
		return $this->unresolvedQuads(urn: $urn, quad: array_merge($quad, ['object' => $this->terms[$urn]]));
	}//end remember()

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
