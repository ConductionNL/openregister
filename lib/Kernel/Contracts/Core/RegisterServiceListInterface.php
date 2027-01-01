<?php

/**
 * RegisterServiceListInterface: listing registers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\RegisterSearch;

/**
 * List registers with filters, paging and the caller's tenancy.
 */
interface RegisterServiceListInterface {

	/**
	 * Find all registers with optional filters and extensions
	 *
	 * Retrieves all registers matching optional filters and search conditions.
	 * Supports pagination via limit and offset parameters.
	 * Extensions can include related entities like schemas, objects, etc.
	 *
	 * @param int|null $limit Maximum number of results to return (null = no limit)
	 * @param int|null $offset Number of results to skip for pagination
	 * @param array<string, mixed>|null $filters Filters to apply (e.g., ['organisation_id' => 1])
	 * @param array<string, mixed>|null $searchConditions Search conditions for advanced filtering
	 * @param array<string, mixed>|null $searchParams Search parameters for query building
	 * @param array<string> $_extend Optional extensions to include in results.
	 * @param bool $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return Register[] Array of found register entities
	 *
	 * @psalm-return array<Register>
	 *
	 * @spec exclude Pure pass-through to RegisterMapper::findAll; no business logic.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 *
	 * @deprecated Since this release; removed in the next major. Call RegisterService::searchRegisters() with a RegisterSearch instead.
	 */
	public function findAll(
		?int $limit = null,
		?int $offset = null,
		?array $filters = [],
		?array $searchConditions = [],
		?array $searchParams = [],
		?array $_extend = [],
		bool $_multitenancy = true,
	): array;

	/**
	 * List registers for a typed search: a page, filters and raw search conditions.
	 *
	 * @param RegisterSearch $search        The page, filters and raw search conditions.
	 * @param bool           $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return Register[] The registers.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flag (tenancy), passed by name.
	 */
	public function searchRegisters(RegisterSearch $search, bool $_multitenancy = true): array;
}//end interface
