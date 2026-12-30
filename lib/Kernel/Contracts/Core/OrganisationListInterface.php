<?php

/**
 * Core port role: a page of organisations, ordered by name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * A page of organisations, for a caller outside Core that only lists them (the linked entity
 * service's type list). Core's OrganisationMapper implements it through OrganisationListingInterface.
 *
 * @spec exclude Contract for listing organisations outside Core; no behaviour of its own
 */
interface OrganisationListInterface {

	/**
	 * Find the organisations of one page, ordered by name: the mapper's own findAll().
	 *
	 * @param int        $limit   The page size.
	 * @param int        $offset  The number of organisations to skip.
	 * @param array|null $filters Column => value equality filters.
	 *
	 * @return array<int, object> The organisations.
	 *
	 * @spec exclude Contract for listing organisations outside Core; no behaviour of its own
	 */
	public function findAll(int $limit = 50, int $offset = 0, ?array $filters = []): array;
}//end interface
