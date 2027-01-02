<?php

/**
 * The cache key of the register a schema reference is resolved in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Register;

/**
 * Turns a register in context (the entity, its id, uuid or slug) into the key
 * SaveLookups caches register-scoped schema lookups under.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class RegisterContextKey {

	/**
	 * The cache key of a register in context, or null when it names none.
	 *
	 * @param mixed $register The register: the entity, its id, uuid or slug.
	 *
	 * @return string|null The key.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function keyOf(mixed $register): string|null {
		if ($register instanceof Register) {
			return 'id:' . (string)$register->getId();
		}

		if ((is_int($register) === true || is_string($register) === true) && $register !== '') {
			return 'ref:' . (string)$register;
		}

		return null;
	}//end keyOf()
}//end class
