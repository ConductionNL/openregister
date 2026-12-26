<?php

/**
 * Core port role: the stored object rows the linked entity service reads, updates and looks up by linked entity.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Db\Entity;

/**
 * The object rows of the magic tables as the linked entity service (Integrations) needs them:
 * one row by uuid, the row written back after a link changed, the rows that link to an entity,
 * and the subset of uuids the current user may read.
 *
 * Core's MagicMapper implements this port and is bound to it in DbRegistrar.
 *
 * @spec exclude Contract for the linked entity service's raw row access; no behaviour of its own
 */
interface LinkedObjectRowsInterface extends ObjectReaderFindInterface {

	/**
	 * Update an object entity with event dispatching: the mapper's own update().
	 *
	 * @param Entity            $entity    The entity to update.
	 * @param Register|null     $register  Optional register for routing.
	 * @param Schema|null       $schema    Optional schema for routing.
	 * @param ObjectEntity|null $oldEntity Old entity for comparison.
	 *
	 * @return Entity The updated entity.
	 *
	 * @spec exclude Contract for the linked entity service's raw row access; no behaviour of its own
	 */
	public function update(Entity $entity, ?Register $register = null, ?Schema $schema = null, ?ObjectEntity $oldEntity = null): Entity;

	/**
	 * The objects of a schema's magic table that hold an entity id in a linked type column.
	 *
	 * @param Schema $schema     The schema whose magic table to search.
	 * @param string $columnName The linked type column (for example `_mail`).
	 * @param string $entityId   The entity id to look for.
	 *
	 * @return array<int, ObjectEntity> The linking objects.
	 *
	 * @spec exclude Contract for the linked entity service's raw row access; no behaviour of its own
	 */
	public function findByLinkedEntity(Schema $schema, string $columnName, string $entityId): array;

	/**
	 * The subset of uuids in one register and schema table that the current user may read.
	 *
	 * @param int           $registerId The register the table belongs to.
	 * @param int           $schemaId   The schema the table belongs to.
	 * @param array<string> $uuids      The uuids to test.
	 *
	 * @return array<int, string> The readable uuids.
	 *
	 * @spec exclude Contract for the linked entity service's raw row access; no behaviour of its own
	 */
	public function filterReadableUuids(int $registerId, int $schemaId, array $uuids): array;
}//end interface
