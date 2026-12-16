<?php

/**
 * EmailLinkWritesInterface: one role of EmailLinkMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\EmailLink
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

namespace OCA\OpenRegister\Db\EmailLink;

use OCA\OpenRegister\Db\EmailLink;
use OCP\AppFramework\Db\Entity;

/**
 * Store and remove email links.
 *
 * A role of {@see \OCA\OpenRegister\Db\EmailLinkMapperInterface}, which extends it.
 */
interface EmailLinkWritesInterface {

	/**
	 * Insert one row.
	 *
	 * @param Entity $entity The row to insert.
	 *
	 * @return EmailLink The inserted row, with its id.
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Delete one row.
	 *
	 * @param Entity $entity The row to delete.
	 *
	 * @return EmailLink The deleted row.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * Delete a link by its primary key on a per-object basis.
	 *
	 * The object_uuid guard prevents a UI mistake (or a malicious
	 * client) from deleting a row that belongs to a different object.
	 *
	 * @param string $objectUuid The object UUID owning the link.
	 * @param int $linkId The link primary key.
	 *
	 * @return int Number of rows deleted (0 or 1).
	 */
	public function deleteByObjectAndId(string $objectUuid, int $linkId): int;

	/**
	 * Delete all links of an object.
	 *
	 * @param string $objectUuid The object UUID.
	 *
	 * @return int Number of deleted rows.
	 *
	 * @spec exclude shared link-mapper plumbing, not a capability of its own
	 */
	public function deleteByObjectUuid(string $objectUuid): int;
}//end interface
