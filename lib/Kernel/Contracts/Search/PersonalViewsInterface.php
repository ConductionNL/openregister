<?php

/**
 * PersonalViewsInterface: the views one user holds, read and restored as plain values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Search;

/**
 * The user migration reads and restores a user's own views without the Search entity.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
interface PersonalViewsInterface {

	/**
	 * The views the user owns, oldest first; none for an empty user id.
	 *
	 * @param string $userId The owner.
	 *
	 * @return list<array{name: string|null, description: string|null, isDefault: bool|null, query: array<mixed>|null, presentation: array<mixed>|null}>
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function ownedBy(string $userId): array;

	/**
	 * Store a private view for the owner; a failure throws.
	 *
	 * @param string               $owner The owner on this instance.
	 * @param array<string, mixed> $view  Name, description, isDefault, query (local ids) and presentation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function storePrivate(string $owner, array $view): void;
}//end interface
