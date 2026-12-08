<?php

/**
 * Whether a resolved authorization block, possibly narrowed by a token grant, declares a rule of its own.
 *
 * Split out of TokenGrantNarrower, which narrows blocks per request; this check reads only the block, so the
 * permission handler and the magic mapper's RBAC handler reach it statically, as with the other stateless
 * helpers listed in phpmd.xml.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Reads a narrowed authorization block.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class NarrowedAuthorization {

	/**
	 * Whether a block has no rule of its own once the token marker is set aside.
	 *
	 * A block that holds only the token marker is open: the marker's verb
	 * ceiling limits the verbs, the block stays open. A grant that permits no
	 * verb writes closed rules, so this never opens it.
	 *
	 * @param array<string, mixed>|null $authorization The resolved, possibly narrowed block.
	 *
	 * @return bool True when the block has no rule of its own.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public static function declaresNoRules(?array $authorization): bool {
		if (is_array($authorization) === true) {
			unset($authorization[TokenGrantNarrower::MARKER]);
		}

		return empty($authorization) === true;
	}//end declaresNoRules()

	/**
	 * Whether the absent-authorization default refuses this caller.
	 *
	 * An unmarked schema (no rule of its own, after the register cascade) requires an
	 * authenticated caller: an anonymous one gets nothing. Before this default flipped
	 * it was open to everybody; a surface that means to be anonymous declares the
	 * `public` group for the verb, or opts in with `public: true`.
	 *
	 * @param array<string, mixed>|null $authorization The resolved, possibly narrowed block.
	 * @param string|null               $userId        The caller; null for an anonymous one.
	 *
	 * @return bool True when the default, not a declared rule, refuses the caller.
	 *
	 * @spec openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller
	 */
	public static function defaultRefusesAnonymous(?array $authorization, ?string $userId): bool {
		return $userId === null && self::declaresNoRules(authorization: $authorization) === true;
	}//end defaultRefusesAnonymous()
}//end class
