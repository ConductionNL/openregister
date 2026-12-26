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
	 * @param string $register The register slug or uuid.
	 * @param string $schema   The schema slug or uuid.
	 * @param string $uuid     The object uuid.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
	 */
	public function documentIri(string $register, string $schema, string $uuid): string {
		return $this->base() . self::OBJECTS_PATH . rawurlencode($register) . '/' . rawurlencode($schema) . '/' . rawurlencode($uuid);
	}//end documentIri()

	/**
	 * The thing IRI of an object: the subject of its triples.
	 *
	 * @param string $register The register slug or uuid.
	 * @param string $schema   The schema slug or uuid.
	 * @param string $uuid     The object uuid.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
	 */
	public function thingIri(string $register, string $schema, string $uuid): string {
		return $this->documentIri(register: $register, schema: $schema, uuid: $uuid) . self::THING_FRAGMENT;
	}//end thingIri()

	/**
	 * The skolem IRI of a node inside an object, `{doc}#this/adres` for pointer `/adres`.
	 *
	 * @param string $register The register slug or uuid.
	 * @param string $schema   The schema slug or uuid.
	 * @param string $uuid     The object uuid.
	 * @param string $pointer  The JSON pointer of the node (`/adres`, `/contacten/0`).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
	 */
	public function skolemIri(string $register, string $schema, string $uuid, string $pointer): string {
		$segments = array_map('rawurlencode', explode('/', ltrim($pointer, '/')));
		return $this->documentIri(register: $register, schema: $schema, uuid: $uuid) . '#this/' . implode('/', $segments);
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
	 * What an IRI names, or null when it is not an IRI of this instance in one of the forms above.
	 *
	 * @param string $iri The IRI.
	 *
	 * @return IriTarget|null
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
	 */
	public function resolve(string $iri): ?IriTarget {
		$base = $this->base();
		if (str_starts_with($iri, $base . self::REGISTER_PATH) === true) {
			$register = substr($iri, strlen($base . self::REGISTER_PATH));
			if ($register === '' || strpbrk($register, '/#?') !== false) {
				return null;
			}

			return new IriTarget(kind: IriTarget::REGISTER, register: rawurldecode($register));
		}

		if (str_starts_with($iri, $base . self::OBJECTS_PATH) === false) {
			return null;
		}

		return $this->resolveObject(rest: substr($iri, strlen($base . self::OBJECTS_PATH)));
	}//end resolve()

	/**
	 * Resolve the part of an object IRI after `/api/objects/`: `{register}/{schema}/{uuid}[#this[/{pointer}]]`.
	 *
	 * @param string $rest The IRI after the objects path.
	 *
	 * @return IriTarget|null
	 */
	private function resolveObject(string $rest): ?IriTarget {
		$fragment = null;
		$hash = strpos($rest, '#');
		if ($hash !== false) {
			$fragment = substr($rest, $hash + 1);
			$rest = substr($rest, 0, $hash);
		}

		$path = explode('/', $rest);
		if (count($path) !== 3 || in_array('', $path, true) === true || strpbrk($rest, '?') !== false) {
			return null;
		}

		[$register, $schema, $uuid] = array_map('rawurldecode', $path);
		if ($fragment === null || $fragment === 'this') {
			return new IriTarget(kind: IriTarget::THING, register: $register, schema: $schema, uuid: $uuid);
		}

		if (str_starts_with($fragment, 'this/') === false || strlen($fragment) === strlen('this/')) {
			return null;
		}

		$segments = array_map('rawurldecode', explode('/', substr($fragment, strlen('this/'))));
		return new IriTarget(kind: IriTarget::SKOLEM, register: $register, schema: $schema, uuid: $uuid, pointer: '/' . implode('/', $segments));
	}//end resolveObject()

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
