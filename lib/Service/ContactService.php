<?php

/**
 * ContactService
 *
 * Service that wraps CardDAV vCard operations for linking contacts to OpenRegister objects.
 * Uses dual storage: X-OPENREGISTER-* vCard properties + openregister_contact_links table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use Exception;
use OCA\DAV\CardDAV\CardDavBackend;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCP\IURLGenerator;
use OCP\IUser;
use Sabre\VObject\Document;
use Sabre\VObject\Reader;

/**
 * ContactService manages contact-to-object links via dual storage.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Class exposes get/link/unlink/list for
 * contact-to-object bindings and an internal vCard enrichment path; complexity is distributed across
 * multiple private helpers and is not reducible without splitting the dual-storage
 * (vCard + link table) abstraction.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Depends on ContactLinkMapper, CardDavBackend,
 * IUserSession, LoggerInterface, DateTime, and the Sabre VObject Reader — each is a required
 * integration point for the dual CardDAV+link-table storage strategy.
 * @SuppressWarnings(PHPMD.StaticAccess)             Sabre\VObject\Reader::read() is a static factory; Sabre
 * provides no injectable alternative in the library.
 */
class ContactService implements ContactServiceInterface {

	/**
	 * Reads the phone, organisation and avatar of a linked vCard.
	 *
	 * @var ContactCardReader
	 */
	private readonly ContactCardReader $cards;

	/**
	 * Tags and untags the vCards behind links.
	 *
	 * @var ContactVcardTagger
	 */
	private readonly ContactVcardTagger $tagger;

	/**
	 * Builds the Contacts-app deep link of a listed link.
	 *
	 * @var ContactDeepLinks
	 */
	private readonly ContactDeepLinks $deepLinks;

	/**
	 * The session user's addressbooks.
	 *
	 * @var ContactAddressbooks
	 */
	private readonly ContactAddressbooks $addressbooks;

	/**
	 * Builds and fills link rows.
	 *
	 * @var ContactLinkRows
	 */
	private readonly ContactLinkRows $rows;

	/**
	 * Constructor.
	 *
	 * @param ContactLinkMapperInterface $contactLinkMapper Contact link mapper
	 * @param CardDavBackend $cardDavBackend CardDAV backend
	 * @param LinkSessionRuntime $runtime User session and logger
	 * @param IURLGenerator $urlGenerator URL generator
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContactLinkMapperInterface $contactLinkMapper,
		private readonly CardDavBackend $cardDavBackend,
		private readonly LinkSessionRuntime $runtime,
		IURLGenerator $urlGenerator,
	) {
		$this->cards = new ContactCardReader(cardDavBackend: $cardDavBackend, runtime: $runtime);
		$this->tagger = new ContactVcardTagger(cardDavBackend: $cardDavBackend, runtime: $runtime);
		$this->deepLinks = new ContactDeepLinks(cardDavBackend: $cardDavBackend, urlGenerator: $urlGenerator, runtime: $runtime);
		$this->addressbooks = new ContactAddressbooks(cardDavBackend: $cardDavBackend, runtime: $runtime);
		$this->rows = new ContactLinkRows();
	}//end __construct()

	/**
	 * Get all contact links for an object.
	 *
	 * Each row is the canonical {@see ContactLink::jsonSerialize()} payload
	 * enriched with `phone`, `org`, and `avatarUrl` resolved from the
	 * underlying vCard. The bespoke CnContactsCard surface
	 * (`single-entity` chip) reads `avatarUrl` for the round avatar; the
	 * `detail-page` and tab surfaces use `phone` + `org` to differentiate
	 * organisational vs. personal contacts.
	 *
	 * Enrichment is best-effort:
	 *   * If CardDAV throws or the card no longer exists, the link is
	 *     still returned but `phone` / `org` / `avatarUrl` are `null`.
	 *   * If the vCard is present but lacks any of TEL / ORG / PHOTO,
	 *     the corresponding field is `null`.
	 *   * The cached `phone` / `org` / `avatar_url` columns on the row
	 *     are used as long as the link is younger than
	 *     `ENRICHMENT_TTL_SECONDS`; older rows trigger a fresh vCard
	 *     read + a non-blocking persist of the re-enriched values.
	 *
	 * Idempotent: re-running the enrichment doesn't double-write — the
	 * widened keys are computed fresh each call.
	 *
	 * @param string $objectUuid The object UUID.
	 *
	 * @return array{results: array, total: int}
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	#[\Override]
	public function getContactsForObject(string $objectUuid): array {
		$links = $this->contactLinkMapper->findByObjectUuid($objectUuid);
		$total = $this->contactLinkMapper->countByObjectUuid($objectUuid);

		$now = new DateTime();

		$results = array_map(
			fn (ContactLink $link): array => $this->contactRow(link: $link, now: $now),
			$links
		);

		return ['results' => $results, 'total' => $total];
	}//end getContactsForObject()

	/**
	 * The listed row of one link: re-enriched from the vCard when it has no cached values or is stale.
	 *
	 * A user link is returned as stored: it has no vCard.
	 *
	 * @param ContactLink $link The link row.
	 * @param DateTime    $now  The listing time.
	 *
	 * @return array<string,mixed>
	 */
	private function contactRow(ContactLink $link, DateTime $now): array {
		$row = $link->jsonSerialize();

		// Decide whether to refresh the cached fields. A link
		// without any cached values is always refreshed; a stale
		// link (older than ENRICHMENT_TTL_SECONDS) is refreshed
		// and the updated values are persisted opportunistically.
		$isStale = $this->cards->isStale(link: $link, now: $now);
		$hasCachedValues = $this->cards->hasCachedValues(link: $link);

		if ($link->isUserLink() === true) {
			return $row;
		}

		if ($hasCachedValues === false || $isStale === true) {
			$row = $this->reEnrichedRow(link: $link, row: $row);
		}

		return $this->deepLinks->withDeepLink(link: $link, row: $row);
	}//end contactRow()

	/**
	 * Re-read phone, org and avatar from the vCard into the row, persisting them best-effort.
	 *
	 * @param ContactLink         $link The link row.
	 * @param array<string,mixed> $row  The serialised row.
	 *
	 * @return array<string,mixed>
	 */
	private function reEnrichedRow(ContactLink $link, array $row): array {
		$vfields = $this->extractVcardFields(
			card: $this->cardRefOf(link: $link),
			contactUid: $link->getContactUid()
		);

		$this->persistReEnriched(link: $link, vfields: $vfields);

		$row['phone'] = $vfields['phone'];
		$row['org'] = $vfields['org'];
		$row['avatarUrl'] = $vfields['avatarUrl'];
		return $row;
	}//end reEnrichedRow()

	/**
	 * Persist the freshened values + bump linkedAt so the next read can rely on the cache.
	 *
	 * Best-effort; a DB failure here doesn't break the list call.
	 *
	 * @param ContactLink          $link    The link row.
	 * @param array<string, mixed> $vfields The freshened phone, org and avatar.
	 *
	 * @return void
	 */
	private function persistReEnriched(ContactLink $link, array $vfields): void {
		try {
			$link->setPhone($vfields['phone']);
			$link->setOrg($vfields['org']);
			$link->setAvatarUrl($vfields['avatarUrl']);
			$this->contactLinkMapper->update($link);
		} catch (\Throwable $e) {
			$this->runtime->logger->debug(
				'Failed to persist re-enriched vCard fields: ' . $e->getMessage()
			);
		}
	}//end persistReEnriched()

	/**
	 * The vCard a link row points at; null when it lacks an addressbook id or a vCard uri.
	 *
	 * @param ContactLink $link The link row.
	 *
	 * @return ContactCardRef|null
	 */
	private function cardRefOf(ContactLink $link): ?ContactCardRef {
		$addressbookId = $link->getAddressbookId();
		$contactUri = $link->getContactUri();
		if ($addressbookId === null || $contactUri === null) {
			return null;
		}

		return new ContactCardRef(addressbookId: $addressbookId, contactUri: $contactUri);
	}//end cardRefOf()

	/**
	 * The vCard fields cached on a link: phone, organisation and avatar (see ContactCardReader).
	 *
	 * @param ContactCardRef|null $card       The vCard, or null when the link has no card coordinates.
	 * @param string|null         $contactUid The vCard UID, for the avatar fallback route.
	 *
	 * @return array{phone: string|null, org: string|null, avatarUrl: string|null} The fields.
	 */
	private function extractVcardFields(?ContactCardRef $card, ?string $contactUid): array {
		return $this->cards->fields(card: $card, contactUid: $contactUid);
	}//end extractVcardFields()

	/**
	 * Tag an existing vCard with its object and role, and save the link row of it.
	 *
	 * Tier-2: the call is idempotent — if a link row already exists for
	 * `(objectUuid, contactUid)` (enforced by the
	 * `idx_contact_object_uid_uniq` index) the row is updated in-place
	 * with the freshened cached fields and the new role.
	 *
	 * @param ContactCardRef   $card      The vCard to link.
	 * @param ContactPlacement $placement Where it is linked, and in what role.
	 *
	 * @return ContactLink The created or updated link.
	 *
	 * @throws Exception If the contact does not exist (404), or nobody is logged in.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function linkCard(ContactCardRef $card, ContactPlacement $placement): ContactLink {
		$found = $this->requireCard(card: $card);
		$user = $this->requireUser();

		$vcard = Reader::read($found['carddata']);
		$fields = $this->linkFields(vcard: $vcard, card: $card);

		$this->tagger->tag(vcard: $vcard, placement: $placement);

		$this->cardDavBackend->updateCard($card->addressbookId, $card->contactUri, $vcard->serialize());

		$existing = $this->existingLink(objectUuid: $placement->objectUuid, contactUid: $fields['contactUid']);
		$link = $existing ?? $this->rows->newLink(objectUuid: $placement->objectUuid, contactUid: $fields['contactUid']);
		$this->rows->place(link: $link, placement: $placement);

		$this->rows->applyLinkFields(link: $link, fields: $fields);
		$link->setRole($placement->role);
		$this->rows->stampLinkedBy(link: $link, uid: $user->getUID());

		return $this->saveLink(link: $link, existing: $existing);
	}//end linkCard()

	/**
	 * The fields a link row caches from its vCard: UID, coordinates, name, email, phone, org and avatar.
	 *
	 * Tier-2: the widened payload (phone / org / avatar) lets the row serve
	 * future list calls without round-tripping CardDAV.
	 *
	 * @param Document       $vcard The parsed vCard.
	 * @param ContactCardRef $card  Where the vCard lives.
	 *
	 * @return array<string, int|string|null> The fields, keyed contactUid, addressbookId, contactUri, displayName,
	 *                                         email, phone, org and avatarUrl.
	 */
	private function linkFields(Document $vcard, ContactCardRef $card): array {
		$contactUid = $this->cards->text(vcard: $vcard, property: 'UID') ?? '';
		$vfields = $this->extractVcardFields(card: $card, contactUid: $contactUid);

		return [
			'contactUid' => $contactUid,
			'addressbookId' => $card->addressbookId,
			'contactUri' => $card->contactUri,
			'displayName' => $this->cards->text(vcard: $vcard, property: 'FN'),
			'email' => $this->cards->text(vcard: $vcard, property: 'EMAIL'),
			'phone' => $vfields['phone'],
			'org' => $vfields['org'],
			'avatarUrl' => $vfields['avatarUrl'],
		];
	}//end linkFields()

	/**
	 * The CardDAV row of a vCard that must exist.
	 *
	 * @param ContactCardRef $card The vCard.
	 *
	 * @return array The card row, with its `carddata`.
	 *
	 * @throws Exception If the contact does not exist (404).
	 */
	private function requireCard(ContactCardRef $card): array {
		$found = $this->cardDavBackend->getCard($card->addressbookId, $card->contactUri);
		if ($found === false) {
			throw new Exception('Contact not found', 404);
		}

		return $found;
	}//end requireCard()

	/**
	 * The logged-in user.
	 *
	 * @return IUser
	 *
	 * @throws Exception If nobody is logged in.
	 */
	private function requireUser(): IUser {
		$user = $this->runtime->userSession->getUser();
		if ($user === null) {
			throw new Exception('No user logged in');
		}

		return $user;
	}//end requireUser()

	/**
	 * Update the existing link row, or insert the new one.
	 *
	 * @param ContactLink      $link     The link to save.
	 * @param ContactLink|null $existing The row it was loaded from, or null for a new row.
	 *
	 * @return ContactLink
	 */
	private function saveLink(ContactLink $link, ?ContactLink $existing): ContactLink {
		if ($existing !== null) {
			return $this->contactLinkMapper->update($link);
		}

		return $this->contactLinkMapper->insert($link);
	}//end saveLink()

	/**
	 * The link row of a contact on an object, when the contact has a UID and is linked already.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param string $contactUid The vCard UID, empty when the card has none.
	 *
	 * @return ContactLink|null The existing link.
	 */
	private function existingLink(string $objectUuid, string $contactUid): ?ContactLink {
		if ($contactUid === '') {
			return null;
		}

		return $this->contactLinkMapper->findByObjectAndContact(objectUuid: $objectUuid, contactUid: $contactUid);
	}//end existingLink()

	/**
	 * Create a new contact and link it to an object.
	 *
	 * Creates a vCard in the user's first addressbook and inserts the link row of it.
	 * Tier-2: persists `phone` / `org` straight from the caller-supplied payload. The
	 * avatar URL falls back to the per-uid Contacts route (no PHOTO is set on
	 * freshly-created vCards yet).
	 *
	 * @param ContactPlacement $placement Where it is linked, and in what role.
	 * @param array            $data      Contact data: `fullName` or `displayName`, `email`, `phone`, `org`.
	 *
	 * @return ContactLink The created link.
	 *
	 * @throws Exception If no user or addressbook.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	#[\Override]
	public function createAndLinkContact(ContactPlacement $placement, array $data): ContactLink {
		$user = $this->requireUser();
		$addressbook = $this->addressbooks->requireUserAddressbook();

		$contact = ['uid' => strtoupper(bin2hex(random_bytes(16)))] + $this->rows->newContactFields(data: $data);
		$contactUri = $contact['uid'] . '.vcf';

		$this->cardDavBackend->createCard(
			$addressbook['id'],
			$contactUri,
			(new NewContactCard())->text(placement: $placement, contact: $contact)
		);

		$link = $this->rows->newContactLink(
			placement: $placement,
			contact: $contact + ['addressbookId' => $addressbook['id'], 'contactUri' => $contactUri]
		);
		$this->rows->stampLinkedBy(link: $link, uid: $user->getUID());

		return $this->contactLinkMapper->insert($link);
	}//end createAndLinkContact()

	/**
	 * Update the role on a contact-object link.
	 *
	 * @param int         $linkId     The link ID.
	 * @param string      $role       The new role.
	 * @param string|null $objectUuid When given, the object the link must belong to.
	 *
	 * @return ContactLink The updated link.
	 *
	 * @throws Exception If the link isn't found, or belongs to another object (404).
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function updateRole(int $linkId, string $role, ?string $objectUuid = null): ContactLink {
		return $this->assignRole(link: $this->findLinkOf(linkId: $linkId, objectUuid: $objectUuid), role: $role);
	}//end updateRole()

	/**
	 * Give a contact link a new role, on the vCard (best effort) and on the link row.
	 *
	 * @param ContactLink $link The link, already resolved within the caller's object.
	 * @param string      $role The new role.
	 *
	 * @return ContactLink The updated link.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function assignRole(ContactLink $link, string $role): ContactLink {
		$this->tagger->retagRole(link: $link, role: $role);
		$link->setRole($role);

		return $this->contactLinkMapper->update($link);
	}//end assignRole()

	/**
	 * Remove a contact link.
	 *
	 * Idempotent: tolerates a missing or corrupt vCard so the link row
	 * can always be cleaned. If the underlying vCard has been removed
	 * from the addressbook (e.g. user deleted the contact via NC
	 * Contacts), the CardDAV custom-property cleanup is skipped and the
	 * link row is still dropped. Any Throwable from the cleanup path is
	 * caught and logged at warning level — the link row deletion
	 * proceeds regardless so orphan rows are recoverable through this
	 * path rather than only via direct DB DELETE.
	 *
	 * @param int         $linkId     The link ID.
	 * @param string|null $objectUuid When given, the object the link must belong to.
	 *
	 * @return void
	 *
	 * @throws Exception If the link row isn't found, or belongs to another object (404).
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	#[\Override]
	public function unlinkContact(int $linkId, ?string $objectUuid = null): void {
		$link = $this->findLinkOf(linkId: $linkId, objectUuid: $objectUuid);

		$this->tagger->untagLinkedCard(link: $link, linkId: $linkId);

		$this->contactLinkMapper->delete($link);
	}//end unlinkContact()

	/**
	 * A link by id, optionally only when it belongs to the given object.
	 *
	 * @param int         $linkId     The link ID.
	 * @param string|null $objectUuid When given, the object the link must belong to.
	 *
	 * @return ContactLink The link.
	 *
	 * @throws Exception If the link isn't found, or belongs to another object (404).
	 */
	private function findLinkOf(int $linkId, ?string $objectUuid): ContactLink {
		try {
			$link = $this->contactLinkMapper->find($linkId);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			throw new Exception('Contact link not found', 404);
		}

		if ($objectUuid !== null && $link->getObjectUuid() !== $objectUuid) {
			throw new Exception('Contact link not found', 404);
		}

		return $link;
	}//end findLinkOf()

	/**
	 * Unlink a contact from a specific object by contact uid.
	 *
	 * Convenience overload of `unlinkContact(int $linkId)` for callers
	 * that hold the vCard's UID (e.g. the REST destroy endpoint, which
	 * routes on `{contactUid}` because the link id isn't visible in the
	 * URL). Resolves the link row via
	 * `ContactLinkMapper::findByObjectAndContact()` and delegates to the
	 * id-based path; tolerates missing rows + missing vCards exactly
	 * the same way.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param string $contactUid The vCard UID.
	 *
	 * @return void
	 *
	 * @throws Exception If no row is found for the (objectUuid, contactUid) pair.
	 *
	 * @spec exclude Thin (objectUuid,contactUid)->linkId overload; resolves the row then delegates to the
	 *              already-specced unlinkContact (contacts-actions#task-1).
	 */
	public function unlinkContactByUid(string $objectUuid, string $contactUid): void {
		$link = $this->contactLinkMapper->findByObjectAndContact(
			objectUuid: $objectUuid,
			contactUid: $contactUid
		);
		if ($link === null) {
			throw new Exception('Contact link not found', 404);
		}

		$this->unlinkContact(linkId: $link->getId());
	}//end unlinkContactByUid()

	/**
	 * Find all objects linked to a contact.
	 *
	 * @param string $contactUid The contact UID.
	 *
	 * @return array Array of contact links with object UUIDs and roles.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	#[\Override]
	public function getObjectsForContact(string $contactUid): array {
		// IDOR guard: only surface object links for contacts that live in the
		// caller's own addressbooks. Without this any authenticated user could
		// pass an arbitrary (enumerable CardDAV) contact UID and learn which
		// OpenRegister objects reference contacts belonging to other users.
		$allowedBookIds = $this->addressbooks->currentUserAddressbookIds();
		if ($this->runtime->userSession->getUser() === null) {
			return [];
		}

		$links = $this->contactLinkMapper->findByContactUid($contactUid);

		return ContactAddressbooks::visibleLinkRows(links: $links, allowedBookIds: $allowedBookIds);
	}//end getObjectsForContact()

	/**
	 * Delete all contact links for an object (cleanup).
	 *
	 * @param string $objectUuid The object UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function deleteLinksForObject(string $objectUuid): void {
		$links = $this->contactLinkMapper->findByObjectUuid($objectUuid);

		foreach ($links as $link) {
			$this->tagger->cleanVcardOf(link: $link);
		}//end foreach

		$this->contactLinkMapper->deleteByObjectUuid($objectUuid);
	}//end deleteLinksForObject()
}//end class
