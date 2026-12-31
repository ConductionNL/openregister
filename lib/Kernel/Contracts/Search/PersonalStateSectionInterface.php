<?php
/**
 * PersonalStateSectionInterface: one section of a user's personal state in a user migration.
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
 * A section of what one user personally holds, as the user migrator carries it.
 *
 * The migrator writes and reads the archive; the area that keeps the state
 * answers for its own section: Search for the saved views, Notifications for
 * the watches. A row is portable: register and schema references travel as
 * slugs, because ids are local to an instance, and the row holds plain values
 * only, so the archive reads the same whichever instance wrote it.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
interface PersonalStateSectionInterface {

	/**
	 * The user's rows of this section, oldest first, in the shape the archive holds them.
	 *
	 * @param string $userId The user.
	 *
	 * @return list<array<string, mixed>> The portable rows; none for an empty user id.
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function export(string $userId): array;

	/**
	 * Restore one row of the archive for the user on this instance.
	 *
	 * @param string               $userId The user on this instance.
	 * @param array<string, mixed> $row    One row as export() wrote it.
	 *
	 * @return bool Whether the row was restored; false when this instance cannot hold it
	 *              (a register or schema it does not have) or it could not be stored.
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
	 */
	public function restore(string $userId, array $row): bool;
}//end interface
