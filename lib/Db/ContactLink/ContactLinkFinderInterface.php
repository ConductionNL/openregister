<?php

/**
 * ContactLinkFinderInterface: one role of ContactLinkMapperInterface.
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
use OCA\OpenRegister\Service\PersonLinkRef;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Find contact links: by id, by contact, or the one linking an object to a contact (in a role).
 *
 * A role of {@see \OCA\OpenRegister\Db\ContactLinkMapperInterface}, which extends it.
 */
interface ContactLinkFinderInterface {

	/**
	 * One link by its row id.
	 *
	 * QBMapper has no `find()`, and ContactService::unlinkContact(),
	 * updateRole() and the controller's legacy id path all call one: every
	 * unlink of a contact answered 500 with "Call to undefined method
	 * ContactLinkMapper::find()". The service's own tests did not catch it
	 * because the mapper double declared the method with `addMethods(['find'])`
	 * — a double that adds a method the real class lacks can only pass.
	 *
	 * @param int $id The row id.
	 *
	 * @return ContactLink The link.
	 *
	 * @throws DoesNotExistException When no link has that id.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-can-be-updated-and-removed-per-role
	 */
	public function find(int $id): ContactLink;

	/**
	 * Find contact links by contact UID.
	 *
	 * @param string $contactUid The contact UID from the vCard.
	 *
	 * @return ContactLink[] Array of contact links.
	 */
	public function findByContactUid(string $contactUid): array;

	/**
	 * Find the single link for an (objectUuid, contactUid) pair.
	 *
	 * Backs the upsert path in `ContactService::linkContact()` — the DB
	 * already enforces uniqueness via the Tier-2 composite index
	 * `idx_contact_object_uid_uniq`, but reading first lets the service
	 * update the cached vCard fields (phone/org/avatar) and role
	 * in-place instead of failing on the duplicate-key.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param string $contactUid The vCard UID.
	 *
	 * @return ContactLink|null The link, or null when no row exists.
	 */
	public function findByObjectAndContact(string $objectUuid, string $contactUid): ?ContactLink;

	/**
	 * The link of one person on one object in one role, or null.
	 *
	 * The upsert key since people-on-objects: a person may hold several
	 * roles on an object, one row each.
	 *
	 * @param PersonLinkRef $ref The object, the contact uid (`user:<uid>` for a user), and the role, null for a link without one.
	 *
	 * @return ContactLink|null The link.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
	 */
	public function findByObjectContactAndRole(PersonLinkRef $ref): ?ContactLink;
}//end interface
