<?php

/**
 * SourceListShape — how a sourced schema's list read is asked and read back.
 *
 * Which query parameters a list read passes on (only those the object-source
 * config declares under `query`), and where the rows sit in the body that
 * comes back (a dot path such as `_embedded.adressen`, or the body itself
 * when it is a list). Pure: it sends nothing and maps nothing.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

/**
 * The declared query of a list read and the rows of its answer.
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */
final class SourceListShape {
	/**
	 * The declared query parameters, taken from the query's filters.
	 *
	 * @param array<string, mixed> $config The object-source config.
	 * @param array<string, mixed> $query  The findAll() query.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public function declaredQuery(array $config, array $query): array {
		$filters = (array)($query['filters'] ?? []);
		$params  = [];
		foreach ((array)($config['query'] ?? []) as $name) {
			$value = ($filters[$name] ?? $query[$name] ?? null);
			if (is_string($name) === true && is_scalar($value) === true && (string)$value !== '') {
				$params[$name] = (string)$value;
			}
		}

		return $params;
	}//end declaredQuery()

	/**
	 * The rows of a list body at a dot path; a body that is itself a list is the rows.
	 *
	 * @param array<mixed> $body The decoded body.
	 * @param string       $path The dot path, e.g. `_embedded.adressen`.
	 *
	 * @return array<int|string, array<string, mixed>>
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public function rows(array $body, string $path): array {
		$node = $body;
		if (array_is_list($body) === false) {
			$node = self::atPath(node: $body, path: $path);
		}

		if (is_array($node) === false) {
			return [];
		}

		return array_filter($node, 'is_array');
	}//end rows()

	/**
	 * The value at a dot path; null when a segment is missing.
	 *
	 * @param array<mixed> $node The decoded body.
	 * @param string       $path The dot path.
	 *
	 * @return mixed
	 */
	private static function atPath(array $node, string $path): mixed {
		foreach (explode('.', $path) as $segment) {
			if (is_array($node) === false || array_key_exists($segment, $node) === false) {
				return null;
			}

			$node = $node[$segment];
		}

		return $node;
	}//end atPath()
}//end class
