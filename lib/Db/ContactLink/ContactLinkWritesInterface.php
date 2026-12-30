<?php

/**
 * ContactLinkWritesInterface: one role of ContactLinkMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\ContactLink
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

namespace OCA\OpenRegister\Db\ContactLink;

use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PartyLinkRecordInterface;
use OCP\AppFramework\Db\Entity;

/**
 * Store, change and remove one contact link.
 *
 * A role of {@see \OCA\OpenRegister\Db\ContactLinkMapperInterface}, which extends it.
 */
interface ContactLinkWritesInterface {

	/**
	 * A new, unsaved row, for a caller that must not name the entity class.
	 *
	 * @return PartyLinkRecordInterface&Entity The empty row, ready for insert().
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function newPartyLink(): PartyLinkRecordInterface&Entity;

	/**
	 * Insert one row.
	 *
	 * @param Entity $entity The row to insert.
	 *
	 * @return ContactLink The inserted row, with its id.
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Update one row.
	 *
	 * @param Entity $entity The row to update.
	 *
	 * @return ContactLink The updated row.
	 */
	public function update(Entity $entity): Entity;

	/**
	 * Delete one row.
	 *
	 * @param Entity $entity The row to delete.
	 *
	 * @return ContactLink The deleted row.
	 */
	public function delete(Entity $entity): Entity;
}//end interface
