<?php

/**
 * ConfigurationListingInterface: one role of ConfigurationMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Db\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * List configurations: filtered and paged, or one listing page.
 *
 * A role of {@see \OCA\OpenRegister\Db\ConfigurationMapperInterface}, which extends it.
 */
interface ConfigurationListingInterface {

	/**
	 * Find all configurations.
	 *
	 * @param integer|null $limit            The limit of the results.
	 * @param integer|null $offset           The offset of the results.
	 * @param array|null   $filters          The filters to apply.
	 * @param array|null   $searchConditions Array of search conditions.
	 * @param array|null   $searchParams     Array of search parameters.
	 * @param boolean      $_multitenancy    Whether to apply multitenancy filtering.
	 *
	 * @return Configuration[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) An interface contract other apps implement and call by name.
	 *
	 * @deprecated Since this release; removed in the next major. Call findListing() with a ListQuery instead;
	 *             the raw SQL search conditions have no replacement.
	 */
	public function findAll(
		?int $limit = null, ?int $offset = null, ?array $filters = [],
		?array $searchConditions = [], ?array $searchParams = [], bool $_multitenancy = true,
	): array;

	/**
	 * The configurations of one listing, newest first.
	 *
	 * @param ListQuery $query         The page and the column filters; unbounded for all rows.
	 * @param boolean   $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return Configuration[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 *
	 * @spec exclude ADR-011 ListQuery variant of findAll(), no capability of its own
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) An interface contract other apps implement and call by name.
	 */
	public function findListing(ListQuery $query, bool $_multitenancy = true): array;
}//end interface
