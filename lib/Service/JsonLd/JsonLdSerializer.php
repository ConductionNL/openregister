<?php

/**
 * OpenRegister JSON-LD Serializer
 *
 * Wraps an already-rendered object array (the exact array `objects#show`
 * returns today) into a JSON-LD document: injects `@context`, `@id`, `@type`,
 * lifts the `@self` metadata envelope into `or:` terms, and escapes any
 * `@`-prefixed data keys. Collections become a `@graph` with a shared
 * top-level `@context`.
 *
 * This is a pure read-side transform: it never re-renders objects and never
 * touches the data path, so RBAC, multitenancy, field-level security, and the
 * published predicate all keep applying upstream of it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\JsonLd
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

namespace OCA\OpenRegister\Service\JsonLd;

use OCA\OpenRegister\Db\RegisterSchema;
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * Serializes rendered object arrays as JSON-LD.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
class JsonLdSerializer implements JsonLdSerializerInterface {

	/**
	 * The IANA media type for JSON-LD.
	 *
	 * @var string
	 */
	public const MEDIA_TYPE = 'application/ld+json';

	/**
	 * Builds an object's thing node and document node.
	 *
	 * @var JsonLdNodes
	 */
	private readonly JsonLdNodes $nodes;

	/**
	 * Constructor.
	 *
	 * @param JsonLdContextService     $contextService The context-document service.
	 * @param IURLGenerator            $urlGenerator   The URL generator (for the document IRI fallback).
	 * @param RelatedDocumentIris|null $related        Resolves related-object UUIDs to document IRIs; without it relation values stay as stored.
	 * @param JsonLdPaginationTerms    $pagination     Adds the pagination terms and the next link to a collection.
	 */
	public function __construct(
		private readonly JsonLdContextService $contextService,
		IURLGenerator $urlGenerator,
		private readonly ?RelatedDocumentIris $related = null,
		private readonly JsonLdPaginationTerms $pagination = new JsonLdPaginationTerms(),
	) {
		$this->nodes = new JsonLdNodes(contextService: $contextService, urlGenerator: $urlGenerator);
	}//end __construct()

	/**
	 * Decide whether the client wants JSON-LD, based on the `Accept` header.
	 *
	 * True only when `application/ld+json` is the highest-weighted matching
	 * media type. Absent headers, `application/json`, and wildcard-only matches
	 * (`*` / `application/*`) resolve to plain JSON (default unchanged).
	 *
	 * @param IRequest $request The current request.
	 *
	 * @return bool True when JSON-LD output is requested.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	#[\Override]
	public function wantsJsonLd(IRequest $request): bool {
		return (new JsonLdAcceptNegotiator())->prefers(accept: $request->getHeader('Accept'), mediaType: self::MEDIA_TYPE);
	}//end wantsJsonLd()

	/**
	 * Serialize a single rendered object of one register and schema as a JSON-LD node document.
	 *
	 * @param array<string, mixed> $renderedObject The rendered object (top-level data + `@self`).
	 * @param RegisterSchema       $table          The object's register and schema.
	 *
	 * @return array<string, mixed> The JSON-LD document.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	#[\Override]
	public function serializeIn(array $renderedObject, RegisterSchema $table): array {
		$target = new JsonLdTarget(register: $table->register, schema: $table->schema);
		$page   = new JsonLdPage(target: $target, relatedIris: $this->relatedIris(renderedObjects: [$renderedObject], target: $target));
		$graph  = $this->nodes->of(renderedObject: $renderedObject, page: $page);

		// The thing and its document, under the per-schema context document URL.
		return [
			'@context' => $this->contextService->getSchemaContextUrl($table->register, $table->schema),
			'@graph' => $graph,
		];
	}//end serializeIn()

	/**
	 * Serialize a paginated collection of one register and schema as a JSON-LD `@graph` document.
	 *
	 * @param array<string, mixed> $paginatedResult The `index()` result (results/total/page/...).
	 * @param RegisterSchema       $table           The collection's register and schema.
	 *
	 * @return array<string, mixed> The JSON-LD `@graph` document.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	#[\Override]
	public function serializeCollectionIn(array $paginatedResult, RegisterSchema $table): array {
		$graph = $this->buildGraph(paginatedResult: $paginatedResult, target: new JsonLdTarget(register: $table->register, schema: $table->schema));

		$document = [
			'@context' => $this->contextService->getSchemaContextUrl($table->register, $table->schema),
			'@graph' => $graph,
		];

		return $this->pagination->applyTo(document: $document, paginatedResult: $paginatedResult);
	}//end serializeCollectionIn()

	/**
	 * Build the `@graph` nodes of a paginated result; non-array rows are skipped.
	 *
	 * @param array<string, mixed> $paginatedResult The `index()` result.
	 * @param JsonLdTarget         $target          The collection's register and schema.
	 *
	 * @return array<int, array<string, mixed>> The nodes.
	 */
	private function buildGraph(array $paginatedResult, JsonLdTarget $target): array {
		$results = ($paginatedResult['results'] ?? []);
		if (is_array($results) === false) {
			$results = [];
		}

		$results = array_filter($results, static fn (mixed $rendered): bool => is_array($rendered));
		$page    = new JsonLdPage(target: $target, relatedIris: $this->relatedIris(renderedObjects: $results, target: $target));

		$graph = [];
		foreach ($results as $rendered) {
			// Each object adds its thing and its document; no repeated @context.
			array_push($graph, ...$this->nodes->of(renderedObject: $rendered, page: $page));
		}

		return $graph;
	}//end buildGraph()

	/**
	 * The document IRIs of every related object a page names, in one batch.
	 *
	 * @param array<int|string, array<string, mixed>> $renderedObjects The rendered objects.
	 * @param JsonLdTarget                            $target          Their register and schema.
	 *
	 * @return array<string, string> Document IRI by related-object UUID.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) JsonLdRelationProperties is a stateless reader of property definitions; there is nothing to inject.
	 */
	private function relatedIris(array $renderedObjects, JsonLdTarget $target): array {
		if ($this->related === null) {
			return [];
		}

		$uuids = [];
		foreach (JsonLdRelationProperties::of(schema: $target->schema) as $property) {
			$uuids += $this->referencedUuids(renderedObjects: $renderedObjects, property: $property);
		}

		return $this->related->of(uuids: array_keys($uuids));
	}//end relatedIris()

	/**
	 * The candidate UUIDs one relation property names across the rendered objects.
	 *
	 * @param array<int|string, array<string, mixed>> $renderedObjects The rendered objects.
	 * @param string                                  $property        The relation property.
	 *
	 * @return array<string, true> The UUIDs as keys.
	 */
	private function referencedUuids(array $renderedObjects, string $property): array {
		$uuids = [];
		foreach ($renderedObjects as $rendered) {
			foreach ($this->references(value: ($rendered[$property] ?? null)) as $uuid) {
				$uuids[$uuid] = true;
			}
		}

		return $uuids;
	}//end referencedUuids()

	/**
	 * The candidate UUIDs in a relation value: its strings that are not absolute IRIs.
	 *
	 * @param mixed $value A relation value (one reference or a list of them).
	 *
	 * @return array<int, string> The candidate UUIDs.
	 */
	private function references(mixed $value): array {
		$values = [$value];
		if (is_array($value) === true) {
			$values = $value;
		}

		return array_values(
			array_filter(
				$values,
				fn (mixed $candidate): bool => is_string($candidate) === true && $candidate !== '' && $this->contextService->isAbsoluteIri($candidate) === false
			)
		);
	}//end references()

}//end class
