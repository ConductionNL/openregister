<?php

/**
 * Mapper for contact link entities.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Service\PersonLinkRef;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Class ContactLinkMapper
 *
 * @template-extends QBMapper<ContactLink>
 * @method list<ContactLink> findByObjectUuid(string $objectUuid) FindLinksByObjectUuidTrait, typed for this mapper.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Ten finders split over the role interfaces, plus
 *   newPartyLink(), the blank row the Processes party services take instead of naming the entity.
 */
class ContactLinkMapper extends QBMapper implements ContactLinkMapperInterface {
	// phpcs:ignore Squiz.Commenting.InlineComment.DocBlock -- Psalm only reads @use from a /** */ block.
	/**
	 * @use FindLinksByObjectUuidTrait<ContactLink>
	 */
	use FindLinksByObjectUuidTrait;
	use DeleteLinksByObjectUuidTrait;
	use CountLinksByObjectUuidTrait;
	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: 'openregister_contact_links', entityClass: ContactLink::class);
	}//end __construct()

	/**
	 * A new, unsaved row, for a caller that must not name the entity class.
	 *
	 * @return ContactLink The empty row, ready for insert().
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	#[\Override]
	public function newPartyLink(): ContactLink {
		return new ContactLink();
	}//end newPartyLink()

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
	#[\Override]
	public function find(int $id): ContactLink {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Find contact links by contact UID.
	 *
	 * @param string $contactUid The contact UID from the vCard.
	 *
	 * @return ContactLink[] Array of contact links.
	 */
	#[\Override]
	public function findByContactUid(string $contactUid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('contact_uid', $qb->createNamedParameter($contactUid)))
			->orderBy('linked_at', 'DESC');

		return $this->findEntities(query: $qb);
	}//end findByContactUid()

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
	#[\Override]
	public function findByObjectAndContact(string $objectUuid, string $contactUid): ?ContactLink {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('object_uuid', $qb->createNamedParameter($objectUuid)))
			->andWhere($qb->expr()->eq('contact_uid', $qb->createNamedParameter($contactUid)))
			->setMaxResults(1);

		try {
			return $this->findEntity(query: $qb);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return null;
		}
	}//end findByObjectAndContact()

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
	#[\Override]
	public function findByObjectContactAndRole(PersonLinkRef $ref): ContactLink|null {
		$qb = $this->objectContactQuery(objectUuid: $ref->objectUuid, contactUid: $ref->contactUid);
		$this->applyRoleCondition(qb: $qb, role: $ref->role);

		return $this->findOneOrNull(qb: $qb);
	}//end findByObjectContactAndRole()

	/**
	 * At most one link of one object to one contact, before the role predicate.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param string $contactUid The contact UID.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function objectContactQuery(string $objectUuid, string $contactUid): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('object_uuid', $qb->createNamedParameter($objectUuid)))
			->andWhere($qb->expr()->eq('contact_uid', $qb->createNamedParameter($contactUid)))
			->setMaxResults(1);

		return $qb;
	}//end objectContactQuery()

	/**
	 * The one link a query matches, or null when it matches none.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return ContactLink|null The link.
	 */
	private function findOneOrNull(IQueryBuilder $qb): ContactLink|null {
		try {
			return $this->findEntity(query: $qb);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return null;
		}
	}//end findOneOrNull()

	/**
	 * Match the given role, or a link without a role when the role is null or empty.
	 *
	 * @param IQueryBuilder $qb   The query.
	 * @param string|null   $role The role, or null / '' for "no role".
	 *
	 * @return void
	 */
	private function applyRoleCondition(IQueryBuilder $qb, string|null $role): void {
		if ($role === null || $role === '') {
			$qb->andWhere($qb->expr()->isNull('role'));
			return;
		}

		$qb->andWhere($qb->expr()->eq('role', $qb->createNamedParameter($role)));
	}//end applyRoleCondition()

	/**
	 * Every link that names a Nextcloud user, newest first.
	 *
	 * @param string $userId The user id.
	 *
	 * @return ContactLink[] The links.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
	 */
	public function findByUserId(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('linked_at', 'DESC');

		return $this->findEntities(query: $qb);
	}//end findByUserId()

	/**
	 * Every link that names a party, newest first.
	 *
	 * This is the read behind "an indicator reaches every case of that
	 * party": the objects are found from the party's side, so setting an
	 * indicator writes the party and nothing else.
	 *
	 * @param string $partyUuid The party object's uuid.
	 *
	 * @return ContactLink[] The links.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	#[\Override]
	public function findByPartyUuid(string $partyUuid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('party_uuid', $qb->createNamedParameter($partyUuid)))
			->orderBy('linked_at', 'DESC');

		return $this->findEntities(query: $qb);
	}//end findByPartyUuid()

	/**
	 * Every party link on an object, oldest first.
	 *
	 * @param string $objectUuid The object uuid.
	 *
	 * @return list<ContactLink> The links naming a party.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	#[\Override]
	public function findPartiesForObject(string $objectUuid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('object_uuid', $qb->createNamedParameter($objectUuid)))
			->andWhere($qb->expr()->isNotNull('party_uuid'))
			->orderBy('linked_at', 'ASC');

		return $this->findEntities(query: $qb);
	}//end findPartiesForObject()

	/**
	 * The link marking the party the object is filed against, or null.
	 *
	 * @param string $objectUuid The object uuid.
	 *
	 * @return ContactLink|null The primary party's link.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	#[\Override]
	public function findPrimaryParty(string $objectUuid): ?ContactLink {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('object_uuid', $qb->createNamedParameter($objectUuid)))
			->andWhere($qb->expr()->eq('primary_party', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
			->setMaxResults(1);

		try {
			return $this->findEntity(query: $qb);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end findPrimaryParty()

	/**
	 * Every link whose metadata records that a merge operation moved it.
	 *
	 * The memo lives on the row the merge changed, so reversing a merge is a
	 * read of the rows themselves rather than surgery on the merge snapshot.
	 * The LIKE narrows; the caller decodes the memo and decides, so a row
	 * whose metadata merely contains the id as text is never acted on.
	 *
	 * @param string $operationId The merge operation's uuid.
	 *
	 * @return ContactLink[] The candidate links.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
	 */
	#[\Override]
	public function findByOperationMemo(string $operationId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->like(
					'metadata',
					$qb->createNamedParameter('%' . $this->db->escapeLikeParameter($operationId) . '%')
				)
			);

		return $this->findEntities(query: $qb);
	}//end findByOperationMemo()
}//end class
