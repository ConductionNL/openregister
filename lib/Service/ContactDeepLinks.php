<?php

/**
 * Contact deep links
 *
 * Builds the webroot-aware link that opens a linked contact in the Nextcloud
 * Contacts app. Split out of ContactService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\DAV\CardDAV\CardDavBackend;
use OCA\OpenRegister\Db\ContactLink;
use OCP\IURLGenerator;

/**
 * Adds the Contacts-app deep link to a listed contact link row.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
class ContactDeepLinks {
	/**
	 * Constructor.
	 *
	 * @param CardDavBackend     $cardDavBackend CardDAV backend
	 * @param IURLGenerator      $urlGenerator   URL generator
	 * @param LinkSessionRuntime $runtime        User session and logger
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CardDavBackend $cardDavBackend,
		private readonly IURLGenerator $urlGenerator,
		private readonly LinkSessionRuntime $runtime,
	) {
	}//end __construct()

	/**
	 * Add the deep-link to the specific contact in the Contacts app, when it resolves.
	 *
	 * @param ContactLink         $link The link row.
	 * @param array<string,mixed> $row  The serialised row.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function withDeepLink(ContactLink $link, array $row): array {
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
}//end class
