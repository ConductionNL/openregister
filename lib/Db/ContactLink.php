<?php

/**
 * ContactLink entity for linking CardDAV contacts to OpenRegister objects.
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
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use JsonSerializable;
use OCA\OpenRegister\Db\ContactLink\ContactLinkFieldTypes;
use OCA\OpenRegister\Db\ContactLink\ContactLinkJson;
use OCA\OpenRegister\Db\ContactLink\ContactLinkSnapshot;
use OCA\OpenRegister\Kernel\Contracts\ContactLinkInterface;
use OCP\AppFramework\Db\Entity;

/**
 * Class ContactLink
 *
 * @method string getObjectUuid()
 * @method void setObjectUuid(string $objectUuid)
 * @method int getRegisterId()
 * @method void setRegisterId(int $registerId)
 * @method int|null getSchemaId()
 * @method void setSchemaId(?int $schemaId)
 * @method string getContactUid()
 * @method void setContactUid(string $contactUid)
 * @method int getAddressbookId()
 * @method void setAddressbookId(int $addressbookId)
 * @method string getContactUri()
 * @method void setContactUri(string $contactUri)
 * @method string|null getDisplayName()
 * @method void setDisplayName(?string $displayName)
 * @method string|null getEmail()
 * @method void setEmail(?string $email)
 * @method string|null getPhone()
 * @method void setPhone(?string $phone)
 * @method string|null getOrg()
 * @method void setOrg(?string $org)
 * @method string|null getAvatarUrl()
 * @method void setAvatarUrl(?string $avatarUrl)
 * @method string|null getRole()
 * @method void setRole(?string $role)
 * @method string|null getMetadata()
 * @method void setMetadata(?string $metadata)
 * @method string getLinkedBy()
 * @method void setLinkedBy(string $linkedBy)
 * @method DateTime getLinkedAt()
 * @method void setLinkedAt(DateTime $linkedAt)
 * @method string|null getUserId()
 * @method void setUserId(?string $userId)
 * @method DateTime|null getValidFrom()
 * @method void setValidFrom(?DateTime $validFrom)
 * @method DateTime|null getValidUntil()
 * @method void setValidUntil(?DateTime $validUntil)
 * @method string|null getNote()
 * @method void setNote(?string $note)
 * @method string|null getPartyUuid()
 * @method void setPartyUuid(?string $partyUuid)
 * @method string|null getPartyKind()
 * @method void setPartyKind(?string $partyKind)
 * @method bool|null getPrimaryParty()
 * @method void setPrimaryParty(?bool $primaryParty)
 *
 * @psalm-suppress PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 *
 * @SuppressWarnings(PHPMD.TooManyFields) One field per column of the link table; the four
 *                                        people-on-objects columns (user, validity, note) took it past fifteen.
 */
class ContactLink extends Entity implements JsonSerializable, ContactLinkInterface {

	/**
	 * The object uuid.
	 *
	 * @var string|null
	 */
	protected ?string $objectUuid = null;

	/**
	 * The register id.
	 *
	 * @var integer|null
	 */
	protected ?int $registerId = null;

	/**
	 * The schema id. Tier-2 addition — lets the consumer-side picker /
	 * Tab figure out which register/schema scope it's in without an
	 * extra round-trip.
	 *
	 * @var integer|null
	 */
	protected ?int $schemaId = null;

	/**
	 * The contact uid.
	 *
	 * @var string|null
	 */
	protected ?string $contactUid = null;

	/**
	 * The addressbook id.
	 *
	 * @var integer|null
	 */
	protected ?int $addressbookId = null;

	/**
	 * The contact uri.
	 *
	 * @var string|null
	 */
	protected ?string $contactUri = null;

	/**
	 * The display name.
	 *
	 * @var string|null
	 */
	protected ?string $displayName = null;

	/**
	 * The email.
	 *
	 * @var string|null
	 */
	protected ?string $email = null;

	/**
	 * The cached primary phone number. Tier-2 — populated at link time
	 * + refreshed by `ContactService::getContactsForObject()` when the
	 * link is older than the 24h enrichment TTL.
	 *
	 * @var string|null
	 */
	protected ?string $phone = null;

	/**
	 * The cached primary organisation. Tier-2.
	 *
	 * @var string|null
	 */
	protected ?string $org = null;

	/**
	 * The cached avatar URL (PHOTO from the vCard, or the per-uid
	 * Contacts route as a fallback). Tier-2.
	 *
	 * @var string|null
	 */
	protected ?string $avatarUrl = null;

	/**
	 * The role.
	 *
	 * @var string|null
	 */
	protected ?string $role = null;

	/**
	 * Free-form JSON-encoded extension bag for provider-specific
	 * payloads (per ADR-019 §AD-6). Tier-2.
	 *
	 * @var string|null
	 */
	protected ?string $metadata = null;

	/**
	 * The linked by.
	 *
	 * @var string|null
	 */
	protected ?string $linkedBy = null;

	/**
	 * The linked at.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $linkedAt = null;

	/**
	 * The Nextcloud user id when the link names a user rather than a
	 * contact (people-on-objects). A user link stores `user:<uid>` as its
	 * contact uid so every lookup keyed on that column keeps working.
	 *
	 * @var string|null
	 */
	protected ?string $userId = null;

	/**
	 * First day the person holds the role, or null for an open start.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $validFrom = null;

	/**
	 * Last day the person holds the role, or null for an open end.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $validUntil = null;

	/**
	 * A free note on the link (why this person, in this role).
	 *
	 * @var string|null
	 */
	protected ?string $note = null;

	/**
	 * The uuid of the party object when the link names a party rather than
	 * an account or a vCard (party-roles-beyond-the-requester). A party link
	 * stores `party:<uuid>` as its contact uid, so every lookup keyed on that
	 * column keeps working.
	 *
	 * @var string|null
	 */
	protected ?string $partyUuid = null;

	/**
	 * The kind the party had when the role was given, so a listing and a
	 * refusal read the kind without loading every party.
	 *
	 * @var string|null
	 */
	protected ?string $partyKind = null;

	/**
	 * Whether this party is the one the object is filed against. At most one
	 * link per object carries it; replacing it is an authorised act.
	 *
	 * @var boolean|null
	 */
	protected ?bool $primaryParty = null;

	/**
	 * The prefix of a user link's contact uid.
	 */
	public const USER_UID_PREFIX = 'user:';

	/**
	 * The prefix of a party link's contact uid.
	 */
	public const PARTY_UID_PREFIX = 'party:';

	/**
	 * Constructor.
	 */
	public function __construct() {
		foreach (ContactLinkFieldTypes::TYPES as $fieldName => $type) {
			$this->addType(fieldName: $fieldName, type: $type);
		}
	}//end __construct()

	/**
	 * The snapshot of this link a merge absorbs: where it sat and how it was held.
	 *
	 * @return array<string, mixed> The snapshot.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
	 */
	public function snapshot(): array {
		return (new ContactLinkSnapshot())->of(link: $this);
	}//end snapshot()

	/**
	 * Take the fields of an absorbed snapshot back; the caller names the party it is held by.
	 *
	 * @param array<string, mixed> $absorbed The absorbed snapshot.
	 *
	 * @return self This row, without its contact uid and party uuid.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
	 */
	public function restoreSnapshot(array $absorbed): self {
		(new ContactLinkSnapshot())->restore(restored: $this, absorbed: $absorbed);
		return $this;
	}//end restoreSnapshot()

	/**
	 * Whether the link names a Nextcloud user rather than a contact.
	 *
	 * @return bool True for a user link.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
	 */
	public function isUserLink(): bool {
		return $this->userId !== null && $this->userId !== '';
	}//end isUserLink()

	/**
	 * Whether the link names a party record rather than an account or a vCard.
	 *
	 * @return bool True for a party link.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function isPartyLink(): bool {
		return $this->partyUuid !== null && $this->partyUuid !== '';
	}//end isPartyLink()

	/**
	 * The contact uid a party link is stored under.
	 *
	 * @param string $partyUuid The party object's uuid.
	 *
	 * @return string The uid, `party:<uuid>`.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public static function partyUid(string $partyUuid): string {
		return self::PARTY_UID_PREFIX . $partyUuid;
	}//end partyUid()

	/**
	 * Whether today lies inside the validity window; an unset bound is open.
	 *
	 * @param DateTime|null $today The day to test, today when null.
	 *
	 * @return bool True when the person holds the role on that day.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
	 */
	public function isActiveOn(DateTime|null $today = null): bool {
		$day = ($today ?? new DateTime('today'))->format('Y-m-d');
		if ($this->validFrom !== null && $this->validFrom->format('Y-m-d') > $day) {
			return false;
		}

		if ($this->validUntil !== null && $this->validUntil->format('Y-m-d') < $day) {
			return false;
		}

		return true;
	}//end isActiveOn()

	/**
	 * JSON serialization.
	 *
	 * The Tier-2 widened payload (phone / org / avatarUrl) is emitted
	 * here directly; the `ContactService` keeps these fields fresh by
	 * re-enriching from the vCard when the cached row is older than
	 * 24 hours.
	 *
	 * Since people-on-objects it also carries `kind`, `userId`, the
	 * validity window and `active`.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
	 */
	#[\Override]
	public function jsonSerialize(): array {
		$values = get_object_vars($this);
		$values['fieldTypes'] = $this->getFieldTypes();

		return (new ContactLinkJson())->serialise(values: $values, derived: ['kind' => $this->kind(), 'active' => $this->isActiveOn()]);
	}//end jsonSerialize()

	/**
	 * The kind of person the link names.
	 *
	 * @return string `party`, `user` or `contact`.
	 */
	private function kind(): string {
		if ($this->isPartyLink() === true) {
			return 'party';
		}

		if ($this->isUserLink() === true) {
			return 'user';
		}

		return 'contact';
	}//end kind()
}//end class
