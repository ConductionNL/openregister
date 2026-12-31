<?php

/**
 * OpenRegister ReferenceRegister
 *
 * The register a reference property reads its referenced schema in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-3.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

/**
 * Reads the register a reference property names, if any.
 *
 * A class of static functions and nothing else (split out of
 * ReferenceFilterParser so the related-row query applier reaches it without
 * static access to a parser with collaborators).
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-3.2
 */
final class ReferenceRegister {

	/**
	 * The register a reference property reads its referenced schema in, when it names one.
	 *
	 * The same key the save path reads to check a reference (`register` on the
	 * property, or on its `items` for a list of references). Null means the
	 * queried register (D-4).
	 *
	 * @param array<string, mixed> $config The reference property's declaration.
	 *
	 * @return string|null The register id or slug, or null when the property names none.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function of(array $config): string|null {
		foreach ([($config['register'] ?? null), ($config['items']['register'] ?? null)] as $register) {
			if ((is_string($register) === true && trim($register) !== '') || is_int($register) === true) {
				return trim((string)$register);
			}
		}

		return null;
	}//end of()
}//end class
