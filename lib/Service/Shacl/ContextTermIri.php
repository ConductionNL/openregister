<?php

/**
 * OpenRegister ContextTermIri
 *
 * Reads a term's absolute IRI from a schema's derived JSON-LD context.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

/**
 * A term's IRI in a derived JSON-LD context: a string term, or the `@id` of an
 * expanded term definition, with a compact IRI expanded through a prefix the
 * context declares.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class ContextTermIri {
	/**
	 * A term's IRI in a derived context, a compact IRI expanded through the context's prefixes.
	 *
	 * @param mixed                $name    The term: a property name or the schema's slug.
	 * @param array<string, mixed> $context The derived context.
	 *
	 * @return string|null The absolute IRI, or null when the context has none for it.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public static function of(mixed $name, array $context): ?string {
		if (is_string($name) === false) {
			return null;
		}

		$term = self::idOf(definition: ($context[$name] ?? null));
		if ($term === null) {
			return null;
		}

		return self::expandCompact(term: $term, context: $context);
	}//end of()

	/**
	 * The IRI a term definition names: the string itself, or an expanded definition's `@id`.
	 *
	 * @param mixed $definition The term definition.
	 *
	 * @return string|null The IRI as written, or null when there is none.
	 */
	private static function idOf(mixed $definition): ?string {
		$id = $definition;
		if (is_array($definition) === true) {
			$id = ($definition['@id'] ?? null);
		}

		if (is_string($id) === true && $id !== '') {
			return $id;
		}

		return null;
	}//end idOf()

	/**
	 * A compact IRI (`prefix:local`) expanded through a prefix the context declares; anything else as it is.
	 *
	 * @param string               $term    The IRI as written.
	 * @param array<string, mixed> $context The derived context.
	 *
	 * @return string The absolute IRI.
	 */
	private static function expandCompact(string $term, array $context): string {
		$prefix = strstr($term, ':', true);
		if ($prefix === false || str_starts_with($term, $prefix.'://') === true) {
			return $term;
		}

		$base = ($context[$prefix] ?? null);
		if (is_string($base) === true) {
			return $base.substr($term, (strlen($prefix) + 1));
		}

		return $term;
	}//end expandCompact()
}//end class
