<?php

/**
 * ObjectRowStoreInterface: one stored object row, read, written back or removed by the mapper itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Db\Entity;

/**
 * One stored object row as the mapper itself reads, updates and deletes it, without the
 * object service around it: a caller that has already done its own access checks and
 * needs the row as stored (a handoff writing provenance relations or undoing a target).
 *
 * Core's MagicMapper implements this port and is bound to it in DbRegistrar;
 * the semantic object handoff (Integrations) types against it.
 *
 * @spec exclude Contract for the semantic object handoff's raw row access; no behaviour of its own
 */
interface ObjectRowStoreInterface extends ObjectReaderFindInterface {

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
	 * @spec exclude Contract for the semantic object handoff's raw row access; no behaviour of its own
	 */
	public function update(Entity $entity, ?Register $register = null, ?Schema $schema = null, ?ObjectEntity $oldEntity = null): Entity;

	/**
	 * Delete an object entity with event dispatching: the mapper's own delete().
	 *
	 * @param Entity $entity The entity to delete.
	 *
	 * @return Entity The deleted entity.
	 *
	 * @spec exclude Contract for the semantic object handoff's raw row access; no behaviour of its own
	 */
	public function delete(Entity $entity): Entity;
}//end interface
