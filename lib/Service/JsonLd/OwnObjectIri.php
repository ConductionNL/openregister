<?php

/**
 * OpenRegister own object IRI reducer
 *
 * Reduces an IRI in this instance's own object pattern, the document IRI
 * `{doc}` or the thing IRI `{doc}#this`, to the object's UUID, so input
 * written against either form names the same object.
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

use OCP\IURLGenerator;

/**
 * Reduces this instance's own object IRIs (with or without `#this`) to a UUID.
 *
 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
 */
class OwnObjectIri {

	/**
	 * The fragment of a thing IRI.
	 *
	 * @var string
	 */
	private const THING_FRAGMENT = '#this';

	/**
	 * Placeholder route parameters used to find the object route's prefix.
	 *
	 * @var array<string, string>
	 */
	private const PROBE = ['register' => 'or-probe-register', 'schema' => 'or-probe-schema', 'id' => 'or-probe-id'];

	/**
	 * The absolute `objects#show` URL up to and including `/` before the register, once computed.
	 *
	 * @var string|null
	 */
	private ?string $prefix = null;

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator $urlGenerator The URL generator (for the instance's own object route).
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * The UUID an own object IRI names, or null when the IRI is not one.
	 *
	 * `{doc}` and `{doc}#this` reduce alike; any other fragment, a query, a
	 * foreign host or a path that is not `{register}/{schema}/{uuid}` gives null.
	 *
	 * @param string $iri The IRI.
	 *
	 * @return string|null The UUID, or null.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
	 */
	public function uuidOf(string $iri): ?string {
		if (str_ends_with($iri, self::THING_FRAGMENT) === true) {
			$iri = substr($iri, 0, -strlen(self::THING_FRAGMENT));
		}

		$segments = $this->routeSegments(document: $iri);
		if ($segments === null) {
			return null;
		}

		return rawurldecode($segments[2]);
	}//end uuidOf()

	/**
	 * The `{register}/{schema}/{uuid}` segments of an own document IRI, or null for any other IRI.
	 *
	 * @param string $document The IRI, without `#this`.
	 *
	 * @return array{0: string, 1: string, 2: string}|null The three segments.
	 */
	private function routeSegments(string $document): ?array {
		if ($this->isOwnDocument(document: $document) === false) {
			return null;
		}

		$segments = explode('/', substr($document, strlen($this->prefix())));
		if (count($segments) !== 3 || in_array('', $segments, true) === true) {
			return null;
		}

		return $segments;
	}//end routeSegments()

	/**
	 * Whether an IRI starts with the instance's object route and has no query or fragment.
	 *
	 * @param string $document The IRI, without `#this`.
	 *
	 * @return bool True when it is in the instance's own document pattern.
	 */
	private function isOwnDocument(string $document): bool {
		$prefix = $this->prefix();

		return $prefix !== '' && str_starts_with($document, $prefix) === true && strpbrk($document, '?#') === false;
	}//end isOwnDocument()

	/**
	 * The instance's object route prefix, derived once from the route itself.
	 *
	 * @return string The prefix, or '' when the route does not hold the probe values.
	 */
	private function prefix(): string {
		if ($this->prefix !== null) {
			return $this->prefix;
		}

		$probe  = $this->urlGenerator->linkToRouteAbsolute('openregister.objects.show', self::PROBE);
		$suffix = '/' . implode('/', self::PROBE);
		$this->prefix = '';
		if (str_ends_with($probe, $suffix) === true) {
			$this->prefix = substr($probe, 0, -strlen($suffix)) . '/';
		}

		return $this->prefix;
	}//end prefix()
}//end class
