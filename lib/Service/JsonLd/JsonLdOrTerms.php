<?php

/**
 * OpenRegister JSON-LD `or:` terms
 *
 * How OpenRegister's own data lands in the `or:` vocabulary of a JSON-LD
 * document: data properties with `@self` dropped and other `@`-keys escaped
 * under `or:raw#`, the `@self` envelope lifted into `or:` terms, and the
 * pagination of a collection as `or:` terms with the next-page link.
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

/**
 * The `or:` terms of a JSON-LD document: escaped data keys, and lifted `@self` metadata.
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
final class JsonLdOrTerms {

	/**
	 * The escape prefix used for data keys that begin with `@` (other than the
	 * injected `@context`/`@id`/`@type`), so the document stays valid JSON-LD.
	 *
	 * @var string
	 */
	public const RAW_PREFIX = 'or:raw#';

	/**
	 * The data properties of a rendered object: `@self` dropped (it is lifted
	 * to `or:` terms) and other `@`-keys escaped under the raw prefix.
	 *
	 * @param array<string, mixed> $renderedObject The rendered object.
	 *
	 * @return array<int|string, mixed> The properties to copy onto the node, in order.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public function data(array $renderedObject): array {
		$properties = [];
		foreach ($renderedObject as $key => $value) {
			if ($key === '@self') {
				// Replaced by the lifted or: terms; never emitted.
				continue;
			}

			if ($this->isReservedKey(key: $key) === true) {
				$properties[self::RAW_PREFIX . ltrim((string)$key, '@')] = $value;
				continue;
			}

			$properties[$key] = $value;
		}

		return $properties;
	}//end data()

	/**
	 * Lift the `@self` envelope into `or:`-prefixed JSON-LD terms. The `uri`
	 * key is excluded (it is the document node's `@id`); null/empty values are skipped.
	 *
	 * @param array<string, mixed> $self The `@self` envelope.
	 *
	 * @return array<string, mixed> The lifted `or:` terms.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public function lifted(array $self): array {
		$lifted = [];
		foreach ($self as $key => $value) {
			// The uri is the document's @id, not duplicated; empty values are skipped.
			if ($key === 'uri' || $this->isEmptyMetadata(value: $value) === true) {
				continue;
			}

			$lifted['or:' . $key] = $value;
		}

		return $lifted;
	}//end lifted()

	/**
	 * Whether a `@self` value is empty (null, empty string or empty array).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True when the value is left off the node.
	 */
	private function isEmptyMetadata(mixed $value): bool {
		return $value === null || $value === '' || $value === [];
	}//end isEmptyMetadata()

	/**
	 * Whether a data key is a reserved JSON-LD keyword that must be escaped to
	 * avoid colliding with the injected keywords.
	 *
	 * @param int|string $key The data key.
	 *
	 * @return bool True when the key must be escaped.
	 */
	private function isReservedKey(int|string $key): bool {
		return is_string($key) === true && str_starts_with($key, '@') === true;
	}//end isReservedKey()
}//end class
