<?php

/**
 * OpenRegister IriResolver
 *
 * Turns object, nested-node and register IRIs into rows and back.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql;

use OCP\IURLGenerator;

/**
 * The only class that builds or parses the IRIs of this instance (REQ-SEA-002).
 *
 * The document IRI of an object is its `objects.show` URL,
 * `{base}/api/objects/{register}/{schema}/{uuid}`. The thing IRI follows the
 * `json-ld-output` `@id` rule until rdf-serialisation lane L0 lands: it is the
 * document IRI itself, and THING_FRAGMENT flips it to `{doc}#this`. Both forms
 * resolve already. A nested node is the skolem IRI `{doc}#this/{pointer}`: one
 * `#`, the JSON pointer without its leading slash, each segment percent-encoded.
 * A register is `{base}/api/ld/{register}`. Nothing is stored, so changing the
 * rule changes this class only.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
 */
final class IriResolver {

	/**
	 * Appended to the document IRI to make the thing IRI. Empty under the
	 * json-ld-output rule; `#this` once rdf-serialisation lane L0 lands.
	 */
	public const THING_FRAGMENT = '';

	private const OBJECTS_PATH = '/api/objects/';

	private const REGISTER_PATH = '/api/ld/';

	private const SKOLEM_PREFIX = 'this/';

	/**
	 * The app's absolute base URL, read once from the router.
	 *
	 * @var string|null
	 */
	private ?string $base = null;

	/**
	 * Build the resolver.
	 *
	 * @param IURLGenerator $urlGenerator Builds the absolute `objects.show` URL.
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * The document IRI of an object.
	 *
	 * @param ObjectRef $object The object.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
	 */
	public function documentIri(ObjectRef $object): string {
		$path = [$object->table->register, $object->table->schema, $object->uuid];
		return $this->base() . self::OBJECTS_PATH . implode('/', array_map('rawurlencode', $path));
	}//end documentIri()

	/**
	 * The thing IRI of an object: the subject of its triples.
	 *
	 * @param ObjectRef $object The object.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
	 */
	public function thingIri(ObjectRef $object): string {
		return $this->documentIri(object: $object) . self::THING_FRAGMENT;
	}//end thingIri()

	/**
	 * The skolem IRI of a node inside an object, `{doc}#this/adres` for pointer `/adres`.
	 *
	 * @param ObjectRef $object  The object.
	 * @param string    $pointer The JSON pointer of the node (`/adres`, `/contacten/0`).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
	 */
	public function skolemIri(ObjectRef $object, string $pointer): string {
		$segments = array_map('rawurlencode', explode('/', ltrim($pointer, '/')));
		return $this->documentIri(object: $object) . '#' . self::SKOLEM_PREFIX . implode('/', $segments);
	}//end skolemIri()

	/**
	 * The IRI of a register.
	 *
	 * @param string $register The register slug or uuid.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
	 */
	public function registerIri(string $register): string {
		return $this->base() . self::REGISTER_PATH . rawurlencode($register);
	}//end registerIri()

	/**
	 * The register a register IRI names, or null for any other IRI.
	 *
	 * @param string $iri The IRI.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
	 */
	public function resolveRegister(string $iri): ?string {
		$rest = $this->after(iri: $iri, path: self::REGISTER_PATH);
		if ($rest === null || $rest === '' || strpbrk($rest, '/#?') !== false) {
			return null;
		}

		return rawurldecode($rest);
	}//end resolveRegister()

	/**
	 * The object or nested node an object IRI names, or null for any other IRI.
	 *
	 * Accepts `{doc}`, `{doc}#this` and `{doc}#this/{pointer}`; refuses another host or
	 * path, a versioned document (`?`) and any other fragment.
	 *
	 * @param string $iri The IRI.
	 *
	 * @return IriTarget|null
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
	 */
	public function resolveObject(string $iri): ?IriTarget {
		$rest = $this->after(iri: $iri, path: self::OBJECTS_PATH);
		if ($rest === null) {
			return null;
		}

		$parts = explode('#', $rest, 2);
		$object = self::objectOf(path: $parts[0]);
		$pointer = self::pointerOf(fragment: ($parts[1] ?? null));
		if ($object === null || $pointer === null) {
			return null;
		}

		return new IriTarget(object: $object, pointer: $pointer);
	}//end resolveObject()

	/**
	 * The object a `{register}/{schema}/{uuid}` path names, or null when it has another shape.
	 *
	 * @param string $path The path after `/api/objects/`.
	 *
	 * @return ObjectRef|null
	 */
	private static function objectOf(string $path): ?ObjectRef {
		$segments = explode('/', $path);
		if (count($segments) !== 3 || in_array('', $segments, true) === true || str_contains($path, '?') === true) {
			return null;
		}

		[$register, $schema, $uuid] = array_map('rawurldecode', $segments);
		return new ObjectRef(table: new SchemaRef(register: $register, schema: $schema), uuid: $uuid);
	}//end objectOf()

	/**
	 * The JSON pointer a fragment names: empty for none or `this`, `/{path}` for `this/{path}`, null otherwise.
	 *
	 * @param string|null $fragment The fragment, without its `#`.
	 *
	 * @return string|null
	 */
	private static function pointerOf(?string $fragment): ?string {
		if (in_array($fragment, [null, 'this'], true) === true) {
			return '';
		}

		if (preg_match('#^' . self::SKOLEM_PREFIX . '(.+)$#', (string)$fragment, $match) !== 1) {
			return null;
		}

		return '/' . implode('/', array_map('rawurldecode', explode('/', $match[1])));
	}//end pointerOf()

	/**
	 * The part of an IRI after the base and a path, or null when the IRI does not start with them.
	 *
	 * @param string $iri  The IRI.
	 * @param string $path The path after the base (`/api/objects/`, `/api/ld/`).
	 *
	 * @return string|null
	 */
	private function after(string $iri, string $path): ?string {
		$prefix = $this->base() . $path;
		if (str_starts_with($iri, $prefix) === false) {
			return null;
		}

		return substr($iri, strlen($prefix));
	}//end after()

	/**
	 * The app's absolute base URL (`https://host/index.php/apps/openregister`), cut from the `objects.show` route.
	 *
	 * @return string
	 */
	private function base(): string {
		if ($this->base === null) {
			$marker = 'or-sparql-iri-marker';
			$url = $this->urlGenerator->linkToRouteAbsolute(
				'openregister.objects.show',
				['register' => $marker, 'schema' => $marker, 'id' => $marker]
			);
			$cut = strpos($url, self::OBJECTS_PATH . $marker);
			if ($cut === false) {
				$cut = strlen($url);
			}

			$this->base = substr($url, 0, $cut);
		}

		return $this->base;
	}//end base()
}//end class
