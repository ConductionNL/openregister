<?php

/**
 * PortableViewsInterface: a user's saved views as the user migration carries them.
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
 * Saved views as plain fields, read from a stored row and restored as private views.
 *
 * The platform's user migration exports the views a user owns and imports them on
 * another instance; Search keeps the view entity and its store.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
interface PortableViewsInterface {

	/**
	 * The fields of a stored view row that leave with the user.
	 *
	 * @param array<string, mixed> $row A row of the views table.
	 *
	 * @return array{name: string, description: string|null, isDefault: bool, query: array<mixed>, presentation: array<mixed>|null}
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function fields(array $row): array;

	/**
	 * Store the fields of an exported view as a view only its owner sees.
	 *
	 * @param array<string, mixed> $fields The view's name, description, isDefault, query and presentation.
	 * @param string               $owner  The user the view belongs to on this instance.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the view cannot be stored.
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function restorePrivate(array $fields, string $owner): void;
}//end interface
