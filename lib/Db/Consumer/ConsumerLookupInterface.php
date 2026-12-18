<?php

/**
 * ConsumerLookupInterface: one role of ConsumerMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Consumer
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

namespace OCA\OpenRegister\Db\Consumer;

use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Find, list and count API consumers.
 */
interface ConsumerLookupInterface {

	/**
	 * Find a Consumer by its ID.
	 *
	 * @param int $id The ID of the Consumer
	 *
	 * @return Consumer The found Consumer entity
	 */
	public function find(int $id): Consumer;

	/**
	 * Find all Consumers with optional filtering and pagination.
	 *
	 * @param int|null $limit Maximum number of results to return
	 * @param int|null $offset Number of results to skip
	 * @param array|null $filters Associative array of filters
	 *
	 * @return array An array of Consumer entities
	 *
	 * @spec exclude Persistence primitive: builds the ListQuery and delegates to findPage().
	 */
	public function findAll(
		?int $limit = null,
		?int $offset = null,
		?array $filters = [],
	): array;

	/**
	 * One page of Consumers, narrowed by column filters.
	 *
	 * @param ListQuery $query The page (unbounded for every row) and the column filters.
	 *
	 * @return Consumer[] The matching Consumer entities.
	 *
	 * @spec exclude Persistence primitive: a paged column-filter read with no behaviour of its own.
	 */
	public function findPage(ListQuery $query): array;

	/**
	 * Get the total count of all consumers.
	 *
	 * @return int The total number of consumers in the database.
	 */
	public function getTotalCallCount(): int;
}//end interface
