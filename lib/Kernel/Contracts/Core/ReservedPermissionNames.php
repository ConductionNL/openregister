<?php
/**
 * ReservedPermissionNames: the names of an authorization block that no declared action may take.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\Rbac\PermissionVocabularyInterface;

/**
 * The canonical verbs and the control keys of an authorization block, as Core's permission catalogue defines them.
 *
 * The declared actions of other areas (a `selfAssign` action of Processes) read these to refuse a name
 * that is already a verb or a setting. The values are the catalogue's own constants, so there is one list.
 *
 * @spec openspec/specs/declared-actions/spec.md
 */
final class ReservedPermissionNames {

	/**
	 * Whether a key is a canonical verb or a control key.
	 *
	 * @param string $key The declared key.
	 *
	 * @return bool True when the key is reserved.
	 *
	 * @spec openspec/specs/declared-actions/spec.md
	 */
	public static function isReserved(string $key): bool {
		return isset(PermissionVocabularyInterface::CANONICAL[$key]) === true
			|| in_array($key, PermissionVocabularyInterface::CONTROL_KEYS, true) === true;
	}//end isReserved()
}//end class
