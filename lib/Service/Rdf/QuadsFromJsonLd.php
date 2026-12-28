<?php

/**
 * OpenRegister quads from JSON-LD
 *
 * Converts a rendered JSON-LD document to quads in hardf's array shape, without fetching anything.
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


use ML\JsonLD\Exception\JsonLdException;
use ML\JsonLD\JsonLD;
use ML\JsonLD\LanguageTaggedString;
use ML\JsonLD\Quad;
use ML\JsonLD\TypedValue;

/**
 * The single conversion every RDF syntax is written from (design section 4.3).
 *
 * It takes a JSON-LD array and returns quads: it knows no register, entity, mapper or request, so the
 * SPARQL adapter can call it on any rendered row. Context URLs are resolved through LocalOnlyDocumentLoader
 * from the own contexts given to withContexts(); any other URL is refused with RdfRemoteContextRefused.
 * `_meta=false` is applied with withoutMeta() on the result, which keeps the signature at two parameters.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
 */
class QuadsFromJsonLd {

	/**
	 * The OpenRegister vocabulary namespace; its predicates are the document metadata.
	 */
	public const OR_NAMESPACE = 'https://openregister.app/ns#';

	/**
	 * The default datatype JSON-LD gives a plain string, written without a datatype.
	 */
	private const XSD_STRING = 'http://www.w3.org/2001/XMLSchema#string';

	/**
	 * Own context URL to context document.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $contexts = [];

	/**
	 * A converter that resolves these own context URLs locally.
	 *
	 * @param array<string, array<string, mixed>> $contexts Own context URL to its context document.
	 *
	 * @return self The converter.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
	 */
	public function withContexts(array $contexts): self {
		$copy = clone $this;
		$copy->contexts = $contexts;
		return $copy;
	}//end withContexts()

	/**
	 * The quads of a JSON-LD document.
	 *
	 * @param array<string, mixed> $document The JSON-LD document (one node or a graph).
	 * @param string|null          $graph    The graph name (the register IRI) for N-Quads and TriG, or null.
	 *
	 * @return array<int, array<string, string>> The quads: subject, predicate, object and graph.
	 *
	 * @throws RdfRemoteContextRefused When the document names a context that is not an own one.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) sweetrdf/json-ld exposes its processor only through the static JsonLD facade.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
	 */
	public function quads(array $document, ?string $graph): array {
		$options = (object) ['documentLoader' => new LocalOnlyDocumentLoader(contexts: $this->contexts)];
		$input   = json_decode((string) json_encode($document));
		try {
			$processed = JsonLD::toRdf($input, $options);
		} catch (JsonLdException $exception) {
			throw $this->refusalIn(exception: $exception);
		}

		return array_map(fn (Quad $quad): array => $this->hardfQuad(quad: $quad, graph: $graph), $processed);
	}//end quads()

	/**
	 * The RdfRemoteContextRefused the processor wrapped in its own "loading failed" error, else the error itself.
	 *
	 * @param JsonLdException $exception The processor's error.
	 *
	 * @return JsonLdException The error to throw.
	 */
	private function refusalIn(JsonLdException $exception): JsonLdException {
		for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
			if ($cause instanceof RdfRemoteContextRefused) {
				return $cause;
			}
		}

		return $exception;
	}//end refusalIn()

	/**
	 * The quads without the document metadata (`_meta=false`): every `or:` predicate is dropped, so the
	 * data triples and the two `foaf:` links between thing and document stay.
	 *
	 * @param array<int, array<string, string>> $quads The quads.
	 *
	 * @return array<int, array<string, string>> The quads without metadata.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
	 */
	public function withoutMeta(array $quads): array {
		return array_values(
			array_filter(
				$quads,
				static fn (array $quad): bool => str_starts_with($quad['predicate'], self::OR_NAMESPACE) === false
			)
		);
	}//end withoutMeta()

	/**
	 * One processor quad in hardf's array shape.
	 *
	 * @param Quad        $quad  The processor's quad.
	 * @param string|null $graph The graph name, or null for none.
	 *
	 * @return array<string, string> The quad.
	 */
	private function hardfQuad(Quad $quad, ?string $graph): array {
		$result = [
			'subject' => (string) $quad->getSubject(),
			'predicate' => (string) $quad->getProperty(),
			'object' => $this->term(object: $quad->getObject()),
		];
		if ($graph !== null) {
			$result['graph'] = $graph;
		}

		return $result;
	}//end hardfQuad()

	/**
	 * An object term in hardf's encoding: an IRI or blank node as is, a literal as `"value"@lang` or
	 * `"value"^^datatype` (`xsd:string` left implicit).
	 *
	 * @param mixed $object The processor's object.
	 *
	 * @return string The term.
	 */
	private function term(mixed $object): string {
		if ($object instanceof LanguageTaggedString) {
			return '"'.$object->getValue().'"@'.strtolower($object->getLanguage());
		}

		if ($object instanceof TypedValue && $object->getType() !== self::XSD_STRING) {
			return '"'.$object->getValue().'"^^'.$object->getType();
		}

		if ($object instanceof TypedValue) {
			return '"'.$object->getValue().'"';
		}

		return (string) $object;
	}//end term()
}//end class
