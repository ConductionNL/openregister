<?php

/**
 * CaseItemListingInterface: one role of CaseItemMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\CaseItem
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\CaseItem;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * List and count case-plan items by type and state.
 */
interface CaseItemListingInterface {

	/**
	 * "Which cases are stuck where": rows of one type in one state, paged.
	 *
	 * Filtering, ordering and paging happen in the datastore over the
	 * `(plan_item_type, state)` index. The total is {@see countByTypeAndState()}
	 * over the same predicate, so page and total cannot disagree.
	 *
	 * @param ListQuery $query The page (limit, offset), and the `type` and `state` filters: each
	 *                         restricts to one plan-item type or state, or is null for all.
	 *
	 * @return array<int, CaseItem> The page, oldest first.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
	 */
	public function findByTypeAndState(ListQuery $query): array;

	/**
	 * The total behind {@see findByTypeAndState()}.
	 *
	 * @param string|null $type Restrict to one plan-item type, or null for all.
	 * @param string|null $state Restrict to one state, or null for all.
	 *
	 * @return int The count, computed in the datastore.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-state-is-stored-as-rows-never-as-an-encoded-blob
	 */
	public function countByTypeAndState(?string $type, ?string $state): int;
}//end interface
