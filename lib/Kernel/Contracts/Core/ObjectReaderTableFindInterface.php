<?php

/**
 * Core port role: one object by an identifier request, in one table or in every table.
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

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;

/**
 * One object by an identifier request, in one table or in every table.
 *
 * A role of ObjectReaderInterface, implemented by Db/MagicMapper; type a caller
 * against the role it uses instead of the whole reader.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectReaderTableFindInterface {

	/**
	 * One object by id, uuid, slug or uri, in one table or across all of them.
	 *
	 * @param MagicIdentifierFind $find  The identifier, deleted flag and register scope.
	 * @param RegisterSchema|null $table The table to read, or null for every table.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findObject(MagicIdentifierFind $find, ?RegisterSchema $table=null): ObjectEntity;

	/**
	 * One object in one table.
	 *
	 * @param RegisterSchema      $table The table.
	 * @param MagicIdentifierFind $find  The identifier and deleted flag.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findInTable(RegisterSchema $table, MagicIdentifierFind $find): ObjectEntity;
}//end interface
