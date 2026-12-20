<?php

/**
 * Core port role: the objects of one table or search, one page.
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

use OCA\OpenRegister\Db\MagicMapper\MagicListRequest;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * The objects of one table or search, one page.
 *
 * A role of ObjectReaderInterface, implemented by Db/MagicMapper; type a caller
 * against the role it uses instead of the whole reader.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectReaderListingInterface {

	/**
	 * The objects of one schema, one page.
	 *
	 * @param int       $schemaId The schema id.
	 * @param ListQuery $listing  The page, filters and order.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findBySchemaListed(int $schemaId, ListQuery $listing): array;

	/**
	 * Every object of one table, one page.
	 *
	 * @param RegisterSchema $table   The table.
	 * @param ListQuery      $listing The page; unbounded by default.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findAllInRegisterSchemaTable(RegisterSchema $table, ListQuery $listing=new ListQuery(limit: ListQuery::UNBOUNDED)): array;

	/**
	 * The objects of one register+schema table a listing request selects.
	 *
	 * @param MagicListRequest $request The table, the listing and the ids to narrow to.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findAllListed(MagicListRequest $request): array;

	/**
	 * A search over the tables the query names; a count when the query asks for one.
	 *
	 * @param MagicSearchRequest $search The query, ids and uses filter.
	 *
	 * @return array<int, ObjectEntity>|int
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function searchBy(MagicSearchRequest $search): array|int;
}//end interface
