<?php

/**
 * OpenRegister AbsoluteIri
 *
 * Whether a value is an absolute IRI.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/cross-app-semantic-references/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\JsonLd;

/**
 * Whether a value is an absolute IRI.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * semantic reference declaration check (listed in phpmd.xml StaticAccess). Split
 * out of JsonLdContextService, whose isAbsoluteIriValue() delegates here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\JsonLd
 *
 * @spec openspec/changes/cross-app-semantic-references/specs/semantic-schema-references/spec.md
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class AbsoluteIri {

	/**
	 * Whether a value is an absolute IRI (it has a scheme), for callers without
	 * an instance, such as schema-save validation. The same rule as isAbsoluteIri().
	 *
	 * @param mixed $value The candidate value.
	 *
	 * @return bool True when the value is a non-empty string with a scheme.
	 *
	 * @spec openspec/changes/cross-app-semantic-references/specs/semantic-schema-references/spec.md
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function matches(mixed $value): bool {
		if (is_string($value) === false || $value === '') {
			return false;
		}

		return preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $value) === 1;
	}//end matches()
}//end class
