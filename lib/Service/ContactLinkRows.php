<?php

/**
 * OpenRegister ContactLinkRows
 *
 * The listed rows of contact links, re-enriched from their vCards when stale.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use OCA\DAV\CardDAV\CardDavBackend;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCP\IURLGenerator;

/**
 * The rows ContactService lists for an object: cached vCard fields, refreshed when stale, plus a Contacts deep-link.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
final class ContactLinkRows {

	/**
	 * Reads phone, organisation and avatar of a vCard.
	 *
	 * @var ContactCardReader
	 */
	private readonly ContactCardReader $cards;

	/**
	 * Constructor.
	 *
	 * @param ContactLinkMapperInterface $contactLinkMapper Stores the re-enriched values.
	 * @param CardDavBackend             $cardDavBackend    Resolves an addressbook's uri.
	 * @param LinkSessionRuntime         $runtime           User session and logger.
	 * @param IURLGenerator              $urlGenerator      Builds the Contacts deep-link.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function __construct(
		private readonly ContactLinkMapperInterface $contactLinkMapper,
		private readonly CardDavBackend $cardDavBackend,
		private readonly LinkSessionRuntime $runtime,
		private readonly IURLGenerator $urlGenerator,
	) {
		$this->cards = new ContactCardReader(cardDavBackend: $cardDavBackend, runtime: $runtime);
	}//end __construct()

	/**
	 * The listed row of one link: re-enriched from the vCard when it has no cached values or is stale.
	 *
	 * A user link is returned as stored: it has no vCard.
	 *
	 * @param ContactLink $link The link row.
	 * @param DateTime    $now  The listing time.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function row(ContactLink $link, DateTime $now): array {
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

		return $this->withDeepLink(link: $link, row: $row);
	}//end row()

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
	 * Add the deep-link to the specific contact in the Contacts app, when it resolves.
	 *
	 * @param ContactLink         $link The link row.
	 * @param array<string,mixed> $row  The serialised row.
	 *
	 * @return array<string,mixed>
	 */
	private function withDeepLink(ContactLink $link, array $row): array {
		$addressbookId = $link->getAddressbookId();
		$contactUid = (string)$link->getContactUid();
		if ($contactUid === '' || $addressbookId === null) {
			return $row;
		}

		$deepLink = $this->buildContactDeepLink(addressbookId: $addressbookId, contactUid: $contactUid);
		if ($deepLink !== null) {
			$row['url'] = $deepLink;
		}

		return $row;
	}//end withDeepLink()

	/**
	 * Build a webroot-aware deep-link to a specific contact.
	 *
	 * Nextcloud Contacts (8.x) opens a contact at
	 * `/apps/contacts/All contacts/{token}` where `token` is the
	 * base64url-encoded `"{uid}~{addressbookUri}"`. The addressbook URI is
	 * resolved from the numeric addressbook id via the CardDAV backend.
	 *
	 * Returns null (record gets no `url`) when the uid is missing or the
	 * addressbook can no longer be resolved, rather than a broken link.
	 *
	 * @param int    $addressbookId The numeric CardDAV addressbook id.
	 * @param string $contactUid    The vCard UID of the contact, not empty.
	 *
	 * @return string|null The deep-link URL, or null when not resolvable.
	 */
	private function buildContactDeepLink(int $addressbookId, string $contactUid): ?string {
		try {
			$addressbookUri = $this->addressbookUri(addressbookId: $addressbookId);
			if ($addressbookUri === null) {
				return null;
			}

			// NC Contacts opens a contact via `atob(routeParam)`, i.e. STANDARD
			// base64 of "{uid}~{addressbookUri}" (matches its own generated
			// links, e.g. base64("admin~z-server-generated--system")). The
			// token is URL-encoded so any `+`/`/`/`=` survive as a single path
			// segment; NC routing decodes it back to standard base64 before atob.
			$token = rawurlencode(base64_encode($contactUid . '~' . $addressbookUri));
			$base = $this->urlGenerator->linkToRoute('contacts.page.index');

			return rtrim($base, '/') . '/' . rawurlencode('All contacts') . '/' . $token;
		} catch (\Throwable $e) {
			$this->runtime->logger->debug('Failed to build contact deep-link: ' . $e->getMessage());
			return null;
		}//end try
	}//end buildContactDeepLink()

	/**
	 * The uri of a CardDAV addressbook, or null when it cannot be resolved or has none.
	 *
	 * @param int $addressbookId The numeric CardDAV addressbook id.
	 *
	 * @return mixed The uri as stored, or null.
	 */
	private function addressbookUri(int $addressbookId): mixed {
		$addressbook = $this->cardDavBackend->getAddressBookById($addressbookId);
		if (is_array($addressbook) === false) {
			return null;
		}

		$addressbookUri = ($addressbook['uri'] ?? null);
		if ($addressbookUri === null || $addressbookUri === '') {
			return null;
		}

		return $addressbookUri;
	}//end addressbookUri()

	/**
	 * The vCard a link row points at; null when it lacks an addressbook id or a vCard uri.
	 *
	 * @param ContactLink $link The link row.
	 *
	 * @return ContactCardRef|null
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function cardRefOf(ContactLink $link): ?ContactCardRef {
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
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function extractVcardFields(?ContactCardRef $card, ?string $contactUid): array {
		return $this->cards->fields(card: $card, contactUid: $contactUid);
	}//end extractVcardFields()
}//end class
