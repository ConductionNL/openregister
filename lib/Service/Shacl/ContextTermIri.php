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
		if (is_string($name) === false || isset($context[$name]) === false) {
			return null;
		}

		$term = $context[$name];
		if (is_array($term) === true) {
			$term = ($term['@id'] ?? null);
		}

		if (is_string($term) === false || $term === '') {
			return null;
		}

		$prefix = strstr($term, ':', true);
		if ($prefix !== false && is_string($context[$prefix] ?? null) === true && str_starts_with($term, $prefix.'://') === false) {
			return $context[$prefix].substr($term, (strlen($prefix) + 1));
		}

		return $term;
	}//end of()
}//end class
