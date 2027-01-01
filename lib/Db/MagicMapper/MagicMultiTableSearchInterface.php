<?php

/**
 * Search over several register and schema tables at once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * A search and its count over a set of register/schema pairs.
 *
 * Every method is described on the implementation of MagicCrossTableReaderInterface.
 */
interface MagicMultiTableSearchInterface {

	/**
	 * Search across multiple register+schema tables simultaneously.
	 *
	 * This method performs a cross-table search by:
	 * 1. Querying each register+schema table separately with fuzzy search.
	 * 2. Combining results using array merge (since we can't easily UNION with different schemas).
	 * 3. Sorting by relevance score globally.
	 *
	 * @param array $query Search parameters including _search term.
	 * @param array $registerSchemaPairs Array of ['register' => Register, 'schema' => Schema] pairs.
	 *
	 * @return array Array of ObjectEntity objects from all tables, sorted by relevance.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-cross-table-searches-honour-the-recent-lens-like-one-schema
	 */
	public function searchAcrossMultipleTables(array $query, array $registerSchemaPairs): array;

	/**
	 * Count every row a cross-table search matches, before paging.
	 *
	 * Follows the search's own path, so the total and the rows agree on
	 * every filter: the UNION path is counted with one `SUM` over `COUNT(*)`
	 * arms built from the same WHERE as its search arms (one statement per
	 * UNION_ARM_BATCH_SIZE tables), the sequential path by summing the
	 * single-table count it pages with.
	 *
	 * @param array $query               Search parameters (`_limit` and `_offset` are ignored).
	 * @param array $registerSchemaPairs Array of ['register' => Register, 'schema' => Schema] pairs.
	 *
	 * @return int The number of matching rows across all tables.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-limit-supports-an-explicit-unlimited-value
	 */
	public function countAcrossMultipleTables(array $query, array $registerSchemaPairs): int;
}//end interface
