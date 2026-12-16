<?php

/**
 * MagicEntityWriterInterface: Inserts, updates and deletes one entity, and says what the last write did.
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

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Db\Entity;

/**
 * Inserts, updates and deletes one entity, and says what the last write did.
 *
 * One role of MagicObjectWriterInterface: a caller that needs only this role types against it.
 */
interface MagicEntityWriterInterface {
	/**
	 * Insert a new object entity with event dispatching.
	 *
	 * @param Entity $entity Entity to insert.
	 * @param Register|null $register Optional register for routing.
	 * @param Schema|null $schema Optional schema for routing.
	 * @param bool $failIfExists Insert-only: refuse instead of updating when the identifier is taken.
	 *
	 * @return ObjectEntity Inserted entity.
	 *
	 * @throws Exception If insertion fails.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Every parameter after $entity must stay optional: the method
	 *                                             overrides QBMapper::insert(Entity) and AbstractObjectMapper::insert().
	 */
	public function insert(Entity $entity, ?Register $register = null, ?Schema $schema = null, bool $failIfExists = false): Entity;

	/**
	 * Hold back the created/updated event of the next insert until announceDeferredInsert() is called.
	 *
	 * One-shot: it applies to the next insert only, not to inserts that insert makes on its way
	 * (cascaded sub-objects). The caller writes its audit row first, so a listener that saves this
	 * same object cannot put its row in the trail ahead of the create row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function deferNextInsertAnnouncement(): void;

	/**
	 * Announce an insert held back by deferNextInsertAnnouncement(), once the caller is done with the row.
	 *
	 * Silent for an object that was not deferred, so the caller can call it from a `finally`.
	 *
	 * @param ObjectEntity $inserted The object the deferred insert returned.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function announceDeferredInsert(ObjectEntity $inserted): void;

	/**
	 * Update an existing object entity with event dispatching.
	 *
	 * @param Entity $entity Entity to update.
	 * @param Register|null $register Optional register for routing.
	 * @param Schema|null $schema Optional schema for routing.
	 * @param ObjectEntity|null $oldEntity Old entity for comparison.
	 *
	 * @return ObjectEntity Updated entity.
	 *
	 * @throws Exception If update fails.
	 */
	public function update(Entity $entity, ?Register $register = null, ?Schema $schema = null, ?ObjectEntity $oldEntity = null): Entity;

	/**
	 * Delete an object entity with event dispatching.
	 *
	 * @param Entity $entity Entity to delete.
	 *
	 * @return ObjectEntity Deleted entity.
	 *
	 * @throws Exception If deletion fails.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * What the last single-object write actually did.
	 *
	 * `create` or `update` — as decided by THIS layer's lookup, which is the
	 * one that ran last and therefore the one that matches the row. A caller
	 * that labelled the operation from its own earlier lookup should prefer
	 * this for anything it records, because between the two lookups a
	 * concurrent writer can turn a create into an update.
	 *
	 * Empty before any write in this request.
	 *
	 * @return string `create`, `update`, or ''.
	 */
	public function getLastWriteAction(): string;
}//end interface
