<?php

/**
 * OpenRegister Schema Import — the URL arithmetic of a $ref: base URI, relative resolution and the provider's idRewrite.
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
 * Turns a $ref into the absolute URL it points at.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
class RefUrl {

	/**
	 * The base URI of a document: its $id when it is absolute, else the URL it was fetched from.
	 *
	 * @param array<string, mixed> $document The schema document.
	 * @param string               $fetchUrl The URL the document was fetched from.
	 *
	 * @return string The base URI.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function base(array $document, string $fetchUrl): string {
		$id = $document['$id'] ?? null;
		if (is_string($id) === true && preg_match('#^https?://#i', $id) === 1) {
			return $id;
		}

		return $fetchUrl;
	}//end base()

	/**
	 * Resolve a reference against a base URI (RFC 3986 section 5.2, without the fragment).
	 *
	 * @param string $base The absolute base URI.
	 * @param string $ref  The reference, relative or absolute.
	 *
	 * @return string The absolute URL, fragment removed.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function resolve(string $base, string $ref): string {
		$ref = explode('#', $ref, 2)[0];
		if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $ref) === 1) {
			return $ref;
		}

		$parts = parse_url($base);
		if (str_starts_with($ref, '//') === true) {
			return ($parts['scheme'] ?? 'https') . ':' . $ref;
		}

		return $this->origin(parts: $parts) . $this->normalise(path: $this->joinPath(parts: $parts, ref: $ref));
	}//end resolve()

	/**
	 * The path a relative reference names, before dot-segment removal.
	 *
	 * @param array<string, mixed> $parts The parse_url result of the base.
	 * @param string               $ref   The relative reference.
	 *
	 * @return string The joined path.
	 */
	private function joinPath(array $parts, string $ref): string {
		if (str_starts_with($ref, '/') === true) {
			return $ref;
		}

		return preg_replace('#[^/]*$#', '', (string) ($parts['path'] ?? '/')) . $ref;
	}//end joinPath()

	/**
	 * The scheme, host and port of a parsed URL.
	 *
	 * @param array<string, mixed> $parts The parse_url result.
	 *
	 * @return string The origin.
	 */
	private function origin(array $parts): string {
		return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . $this->port(parts: $parts);
	}//end origin()


	/**
	 * Apply the provider's idRewrite (config.idRewrite.from -> to) to a URL.
	 *
	 * @param string         $url      The URL.
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return string The URL, rewritten when it starts with the 'from' prefix.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function rewrite(string $url, SchemaProvider $provider): string {
		$rule = $provider->config['idRewrite'] ?? null;
		if (is_array($rule) === false) {
			return $url;
		}

		$from = (string) ($rule['from'] ?? '');
		if ($from === '' || str_starts_with($url, $from) === false) {
			return $url;
		}

		return (string) ($rule['to'] ?? '') . substr($url, strlen($from));
	}//end rewrite()

	/**
	 * The ':port' part of a parsed URL, or ''.
	 *
	 * @param array<string, mixed> $parts The parse_url result.
	 *
	 * @return string The port part.
	 */
	private function port(array $parts): string {
		if (isset($parts['port']) === false) {
			return '';
		}

		return ':' . (string) $parts['port'];
	}//end port()

	/**
	 * Remove '.' and '..' segments from a path.
	 *
	 * @param string $path The path.
	 *
	 * @return string The normalised path.
	 */
	private function normalise(string $path): string {
		$out = [];
		foreach (explode('/', $path) as $segment) {
			$out = $this->step(out: $out, segment: $segment);
		}

		return '/' . ltrim(implode('/', $out), '/');
	}//end normalise()

	/**
	 * Apply one path segment: '..' drops the last, '.' is skipped, others are kept.
	 *
	 * @param array<int, string> $out     The segments so far.
	 * @param string             $segment The segment.
	 *
	 * @return array<int, string> The segments.
	 */
	private function step(array $out, string $segment): array {
		if ($segment === '..') {
			array_pop($out);
			return $out;
		}

		if ($segment !== '.') {
			$out[] = $segment;
		}

		return $out;
	}//end step()

}//end class
