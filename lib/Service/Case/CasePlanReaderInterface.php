<?php

/**
 * CasePlanReaderInterface: reading case plans: stuck items, one plan, enableable items.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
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

namespace OCA\OpenRegister\Service\Case;

use OCA\OpenRegister\Exception\CaseAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Reads case plans with the caller's own rights.
 */
interface CasePlanReaderInterface {

	/**
	 * Plan items that have not moved, for administrators.
	 *
	 * @param ListQuery   $query The page, and the `type` and `state` filters (either null for any).
	 * @param string|null $uid   The reading identity.
	 *
	 * @return array<string, mixed> results, total, limit, offset.
	 *
	 * @throws CaseAccessDeniedException For a non-administrator.
	 */
	public function findStuck(ListQuery $query, ?string $uid): array;

	/**
	 * The plan anchored on an object.
	 *
	 * @param string      $objectUuid The anchoring object.
	 * @param string|null $uid        The reading identity.
	 *
	 * @return array<string, mixed> objectUuid, items, audit, settings.
	 *
	 * @throws DoesNotExistException When there is no plan, OR the caller may not see the object.
	 */
	public function getPlan(string $objectUuid, ?string $uid): array;

	/**
	 * The discretionary items a caller may enable now.
	 *
	 * @param string      $objectUuid The anchoring object.
	 * @param string|null $uid        The reading identity.
	 *
	 * @return array<int, array<string, mixed>> The enableable items.
	 *
	 * @throws DoesNotExistException When there is no plan or the caller may not see it.
	 */
	public function enableableItems(string $objectUuid, ?string $uid): array;
}//end interface
