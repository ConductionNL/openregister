<?php

/**
 * The two JSON-LD nodes of one rendered object: its thing and its document.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\JsonLd;

use OCP\IURLGenerator;

/**
 * Builds an object's thing node (`{doc}#this`, its type and data) and document node (`{doc}`, its record metadata).
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
final class JsonLdNodes {

	/**
	 * The fragment that turns an object's document IRI into its thing IRI.
	 *
	 * @var string
	 */
	private const THING_FRAGMENT = '#this';

	/**
	 * The types of an object's document node.
	 *
	 * @var array<int, string>
	 */
	private const DOCUMENT_TYPES = ['foaf:Document', 'or:ObjectDocument'];

	/**
	 * Constructor.
	 *
	 * @param JsonLdContextService $contextService The context-document service (the schema's type).
	 * @param IURLGenerator        $urlGenerator   The URL generator (for the document IRI fallback).
	 */
	public function __construct(
		private readonly JsonLdContextService $contextService,
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * The two nodes of one object: the thing (`{doc}#this`, its `@type` and
	 * data properties) and the document (`{doc}`, the record metadata that
	 * `@self` held as `or:` terms). Neither carries `@context`.
	 *
	 * @param array<string, mixed> $renderedObject The rendered object.
	 * @param JsonLdPage           $page           The object's register and schema, and the page's related document IRIs.
	 *
	 * @return array<int, array<string, mixed>> The thing node, then the document node.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
	 */
	public function of(array $renderedObject, JsonLdPage $page): array {
		$self     = $this->selfOf(renderedObject: $renderedObject);
		$document = $this->resolveDocumentIri(self: $self, target: $page->target);

		return [
			$this->thingNode(renderedObject: $renderedObject, page: $page),
			$this->documentNode(self: $self, document: $document),
		];
	}//end of()

	/**
	 * The thing IRI of a document IRI: the document IRI plus `#this`.
	 *
	 * @param string $documentIri The object's document IRI.
	 *
	 * @return string The thing IRI.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/linked-data-description/spec.md
	 */
	public static function thingIri(string $documentIri): string {
		return $documentIri . self::THING_FRAGMENT;
	}//end thingIri()

	/**
	 * The `@self` envelope of a rendered object; anything but an array counts as empty.
	 *
	 * @param array<string, mixed> $renderedObject The rendered object.
	 *
	 * @return array<string, mixed> The envelope.
	 */
	private function selfOf(array $renderedObject): array {
		$self = ($renderedObject['@self'] ?? []);
		if (is_array($self) === false) {
			return [];
		}

		return $self;
	}//end selfOf()

	/**
	 * The thing node: `{doc}#this`, its `@type` and its data properties.
	 *
	 * @param array<string, mixed> $renderedObject The rendered object.
	 * @param JsonLdPage           $page           The object's register and schema, and the page's related document IRIs.
	 *
	 * @return array<string, mixed> The thing node.
	 */
	private function thingNode(array $renderedObject, JsonLdPage $page): array {
		$document = $this->resolveDocumentIri(self: $this->selfOf(renderedObject: $renderedObject), target: $page->target);
		$thing    = [
			'@id' => self::thingIri(documentIri: $document),
			'@type' => $this->contextService->getTypeForSchema($page->target->schema),
			'foaf:isPrimaryTopicOf' => ['@id' => $document],
		];

		return $thing + $this->thingData(renderedObject: $renderedObject, page: $page);
	}//end thingNode()

	/**
	 * The data properties of a thing, reserved keys escaped and relations pointing at the related things.
	 *
	 * @param array<string, mixed> $renderedObject The rendered object.
	 * @param JsonLdPage           $page           The object's register and schema, and the page's related document IRIs.
	 *
	 * @return array<int|string, mixed> The properties, in order.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) JsonLdRelationProperties is a stateless reader of property definitions; there is nothing to inject.
	 */
	private function thingData(array $renderedObject, JsonLdPage $page): array {
		$relations = JsonLdRelationProperties::of(schema: $page->target->schema);
		$data      = [];
		foreach ((new JsonLdOrTerms())->data(renderedObject: $renderedObject) as $key => $value) {
			if (in_array($key, $relations, true) === true) {
				$value = $this->relationValue(value: $value, relatedIris: $page->relatedIris);
			}

			$data[$key] = $value;
		}

		return $data;
	}//end thingData()

	/**
	 * The document node: `{doc}`, typed as a document about the thing, with the lifted `@self` metadata.
	 *
	 * @param array<string, mixed> $self     The object's `@self` envelope.
	 * @param string               $document The object's document IRI.
	 *
	 * @return array<string, mixed> The document node.
	 */
	private function documentNode(array $self, string $document): array {
		$record = [
			'@id' => $document,
			'@type' => self::DOCUMENT_TYPES,
			'foaf:primaryTopic' => ['@id' => self::thingIri(documentIri: $document)],
		];

		// Lift @self metadata to or: terms (skip null/empty so the node stays lean).
		foreach ((new JsonLdOrTerms())->lifted(self: $self) as $term => $value) {
			$record[$term] = $value;
		}

		return $record;
	}//end documentNode()

	/**
	 * A relation value with every resolved UUID replaced by the related thing IRI.
	 *
	 * An absolute URL stays as the author wrote it; a UUID that resolved to no
	 * readable object stays as stored.
	 *
	 * @param mixed                 $value       The relation value.
	 * @param array<string, string> $relatedIris Document IRI by related-object UUID.
	 *
	 * @return mixed The value to emit.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
	 */
	private function relationValue(mixed $value, array $relatedIris): mixed {
		if (is_string($value) === true && isset($relatedIris[$value]) === true) {
			return self::thingIri(documentIri: $relatedIris[$value]);
		}

		if (is_array($value) === true && array_is_list($value) === true) {
			return array_map(fn (mixed $item): mixed => $this->relationValue(value: $item, relatedIris: $relatedIris), $value);
		}

		return $value;
	}//end relationValue()

	/**
	 * Resolve an object's document IRI: the canonical object URI, else the
	 * absolute `objects#show` route URL. The thing IRI is this plus `#this`.
	 *
	 * @param array<string, mixed> $self   The object's `@self` envelope.
	 * @param JsonLdTarget         $target The object's register and schema.
	 *
	 * @return string The dereferenceable document IRI.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) JsonLdRouteSlug is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function resolveDocumentIri(array $self, JsonLdTarget $target): string {
		$uri = ($self['uri'] ?? null);
		if (is_string($uri) === true && $uri !== '') {
			return $uri;
		}

		$uuid = ($self['id'] ?? '');
		return $this->urlGenerator->linkToRouteAbsolute(
			'openregister.objects.show',
			[
				'register' => JsonLdRouteSlug::of(entity: $target->register),
				'schema' => JsonLdRouteSlug::of(entity: $target->schema),
				'id' => (string)$uuid,
			]
		);
	}//end resolveDocumentIri()
}//end class
