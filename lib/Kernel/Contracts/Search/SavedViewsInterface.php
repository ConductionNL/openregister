<?php

/**
 * SavedViewsInterface: the saved views of a user, as Search keeps them.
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
 * The saved views another area reads, as values rather than the Search entity.
 *
 * The platform calendars list a user's views and resolve one by id; Search
 * keeps the store, its access checks and the entity.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
interface SavedViewsInterface {

	/**
	 * The views a user owns or may see as public, in the store's order.
	 *
	 * Reads with the store's own access checks, as listing the views did before.
	 *
	 * @param string $userId The user.
	 *
	 * @return list<SavedView> The views.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function ownedBy(string $userId): array;

	/**
	 * One view by id or uuid, read with the store's access checks.
	 *
	 * @param string $viewId The view id or uuid.
	 *
	 * @return SavedView The view.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no readable view has this id.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function find(string $viewId): SavedView;
}//end interface
