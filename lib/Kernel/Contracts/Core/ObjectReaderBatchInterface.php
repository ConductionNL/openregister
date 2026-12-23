<?php

/**
 * Core port role: several objects at once: by ids, by uuids and by relation.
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

use OCA\OpenRegister\Db\MagicMapper\LinkedEntityRef;
use OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;

/**
 * Several objects at once: by ids, by uuids and by relation.
 *
 * A role of ObjectReaderInterface, implemented by Db/MagicMapper; type a caller
 * against the role it uses instead of the whole reader.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectReaderBatchInterface {

	/**
	 * Several objects by id or uuid.
	 *
	 * @param array<int, int|string> $ids The ids or uuids.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findMultiple(array $ids): array;

	/**
	 * The objects with these uuids, every stored column filled, wherever they live; deleted objects left out.
	 *
	 * @param array<int, string> $uuids The uuids.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findStoredAcrossAllMagicTables(array $uuids): array;

	/**
	 * The objects with these uuids, every stored column filled, wherever they live; deleted objects included.
	 *
	 * @param array<int, string> $uuids The uuids.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findStoredAcrossAllMagicTablesIncludingDeleted(array $uuids): array;

	/**
	 * The objects whose indexed `_relations` column holds this uuid, across every table.
	 *
	 * @param string $uuid The uuid referenced.
	 *
	 * @return list<ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findByRelationUsingRelationsColumn(string $uuid): array;

	/**
	 * The objects of one register+schema table whose relation field points at any of the uuids.
	 *
	 * @param RegisterSchemaRef   $ref    The register and schema ids.
	 * @param RelationBatchLookup $lookup The uuids and the relation field(s) to match.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findByRelationBatchIn(RegisterSchemaRef $ref, RelationBatchLookup $lookup): array;

	/**
	 * The objects of a schema whose link column holds an entity id.
	 *
	 * @param Schema          $schema The schema.
	 * @param LinkedEntityRef $link   The column and the entity id.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function findLinkedTo(Schema $schema, LinkedEntityRef $link): array;
}//end interface
