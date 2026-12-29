<?php

/**
 * OpenRegister Schema Import — resolves the $ref values of one document (design.md section 5).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Ref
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

namespace OCA\OpenRegister\Service\SchemaImport\Ref;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Inlines local non-object definitions, lists object and external references with a bound or
 * imported suggestion, and keeps a reference it may not fetch as a string with x-source-ref.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
class RefResolver {

	/**
	 * Constructor.
	 *
	 * @param RefUrl        $urls  The URL arithmetic.
	 * @param RefHostPolicy $hosts Which hosts references may be fetched from.
	 */
	public function __construct(
		private readonly RefUrl $urls,
		private readonly RefHostPolicy $hosts
	) {
	}//end __construct()

	/**
	 * Resolve the references of a document's properties.
	 *
	 * @param RefDocument $document The document and its fetch URL.
	 * @param RefContext  $context  Provider and bound-schema lookup.
	 *
	 * @return RefResolution The properties, the reference list and the warnings.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function resolve(RefDocument $document, RefContext $context): RefResolution {
		$pass       = new RefPass(document: $document, context: $context);
		$base       = $this->urls->base(document: $document->document, fetchUrl: $document->fetchUrl);
		$pass->base = $this->urls->rewrite(url: $base, provider: $context->provider);
		foreach ((array) ($document->document['properties'] ?? []) as $name => $property) {
			$pass->property = (string) $name;
			$pass->result->properties[$name] = $this->property(property: (array) $property, pass: $pass);
		}

		return $pass->result;
	}//end resolve()

	/**
	 * The fetchable URL of a remote `$ref`, or null when the host policy refuses it.
	 *
	 * @param RefDocument    $document The document carrying the reference, with its fetch URL.
	 * @param string         $ref      The `$ref` value.
	 * @param SchemaProvider $provider The provider the document came from.
	 *
	 * @return string|null The resolved URL, or null for a local ref or a host that may not be fetched.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function allowedUrl(RefDocument $document, string $ref, SchemaProvider $provider): ?string {
		if (str_starts_with($ref, '#') === true) {
			return null;
		}

		$base = $this->urls->rewrite(url: $this->urls->base(document: $document->document, fetchUrl: $document->fetchUrl), provider: $provider);
		$url  = $this->urls->rewrite(url: $this->urls->resolve(base: $base, ref: $ref), provider: $provider);
		if ($this->hosts->allows(url: $url, provider: $provider) === false) {
			return null;
		}

		return $url;
	}//end allowedUrl()

	/**
	 * Resolve one property, or the items of an array property.
	 *
	 * @param array<string, mixed> $property The property definition.
	 * @param RefPass              $pass     The pass.
	 *
	 * @return array<string, mixed> The property.
	 */
	private function property(array $property, RefPass $pass): array {
		$pass->inItems = false;
		if (is_string($property['$ref'] ?? null) === true) {
			return $this->node(node: $property, pass: $pass);
		}

		if (is_string($property['items']['$ref'] ?? null) === true) {
			$pass->inItems     = true;
			$property['items'] = $this->node(node: $property['items'], pass: $pass);
		}

		return $property;
	}//end property()

	/**
	 * Resolve one $ref node.
	 *
	 * @param array<string, mixed> $node The node carrying a $ref.
	 * @param RefPass              $pass The pass.
	 *
	 * @return array<string, mixed> The node.
	 */
	private function node(array $node, RefPass $pass): array {
		$ref = (string) $node['$ref'];
		if (str_starts_with($ref, '#') === true) {
			return $this->local(node: $node, pass: $pass);
		}

		$pass->url = $this->urls->rewrite(url: $this->urls->resolve(base: $pass->base, ref: $ref), provider: $pass->context->provider);
		if ($this->hosts->allows(url: $pass->url, provider: $pass->context->provider) === false) {
			return $this->unresolvable(node: $node, pass: $pass);
		}

		$pass->reference(entry: $this->entry(node: $node, pass: $pass));
		return $node;
	}//end node()

	/**
	 * Resolve a reference into the document itself.
	 *
	 * @param array<string, mixed> $node The node carrying a local $ref.
	 * @param RefPass              $pass The pass.
	 *
	 * @return array<string, mixed> The node, inlined for a non-object definition.
	 */
	private function local(array $node, RefPass $pass): array {
		$pass->url = $pass->base . $node['$ref'];
		$definition = (new RefPointer())->find(document: $pass->document->document, ref: (string) $node['$ref']);
		if ($definition === null) {
			return $this->unresolvable(node: $node, pass: $pass);
		}

		if (($definition['type'] ?? null) !== 'object' && isset($definition['properties']) === false) {
			unset($node['$ref']);
			return $node + $definition;
		}

		$node['title'] = $node['title'] ?? ($definition['title'] ?? null);
		$pass->reference(entry: $this->entry(node: $node, pass: $pass));
		return $node;
	}//end local()

	/**
	 * A reference-list entry with its bound or imported suggestion.
	 *
	 * @param array<string, mixed> $node The node carrying the reference.
	 * @param RefPass              $pass The pass, with the resolved URL set.
	 *
	 * @return array<string, mixed> ref, resolvedUrl, title, suggested, boundTo.
	 */
	private function entry(array $node, RefPass $pass): array {
		$slug  = $pass->context->bound->slugForUpstreamUrl(url: $pass->url);
		$title = $node['title'] ?? basename(str_replace('#', '/', $pass->url));
		$entry = ['ref' => $node['$ref'], 'resolvedUrl' => $pass->url, 'title' => (string) $title, 'suggested' => 'imported'];
		if ($slug !== null) {
			$entry['suggested'] = 'bound';
			$entry['boundTo']   = $slug;
		}

		return $entry;
	}//end entry()

	/**
	 * Keep a reference that may not be fetched as a plain string with x-source-ref.
	 *
	 * @param array<string, mixed> $node The node carrying the reference.
	 * @param RefPass              $pass The pass, with the resolved URL set.
	 *
	 * @return array<string, mixed> The string property.
	 */
	private function unresolvable(array $node, RefPass $pass): array {
		$pass->unresolvable(ref: (string) $node['$ref']);
		$kept = array_intersect_key($node, array_flip(['title', 'description']));
		return ['type' => 'string'] + $kept + ['x-source-ref' => $node['$ref']];
	}//end unresolvable()

}//end class
