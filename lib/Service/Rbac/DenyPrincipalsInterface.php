<?php

/**
 * The contract callers of DenyResolver type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The principals of a caller, and the entry that names one of them.
 */
interface DenyPrincipalsInterface {

	/**
	 * The principal names a deny entry may use to reach one caller.
	 *
	 * @param string|null $userId     The caller, or null when anonymous.
	 * @param string[]    $userGroups The caller's group IDs.
	 *
	 * @return string[] The principal names, deduplicated.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function principalsFor(?string $userId, array $userGroups): array;

	/**
	 * Whether one deny entry names one of these principals.
	 *
	 * @param mixed    $entry      A single deny entry.
	 * @param string[] $principals The caller's principal names.
	 *
	 * @return string|null The principal the entry named, or null when it names none.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function entryNames(mixed $entry, array $principals): ?string;
}//end interface
