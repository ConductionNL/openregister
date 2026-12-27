<?php
/**
 * PersonalViewRestoreInterface: stores a user's own view when their personal state is restored.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Stores one private view for a user from the portable form an export holds.
 *
 * The user-migration import (Platform) asks for this when it brings a user's saved
 * views along; Search keeps the views and answers, bound in Search's own wiring.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
interface PersonalViewRestoreInterface {

	/**
	 * Store a private view for the owner.
	 *
	 * @param string               $name         The view's name.
	 * @param string|null          $description  The view's description.
	 * @param bool                 $isDefault    Whether it is the owner's default view.
	 * @param array<string, mixed> $query        The stored query, its references already resolved here.
	 * @param array<mixed>|null    $presentation How the view is shown.
	 * @param string               $owner        The user the view belongs to.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the view cannot be stored.
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function restoreView(string $name, ?string $description, bool $isDefault, array $query, ?array $presentation, string $owner): void;
}//end interface
