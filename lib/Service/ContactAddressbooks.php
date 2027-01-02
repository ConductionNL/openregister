<?php

/**
 * Contact addressbooks
 *
 * The current user's CardDAV addressbooks, and which contact links they may
 * see through them. Split out of ContactService.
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

use Exception;
use OCA\DAV\CardDAV\CardDavBackend;
use OCA\OpenRegister\Db\ContactLink;

/**
 * Resolves the session user's addressbooks and scopes contact links to them.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
class ContactAddressbooks {
	/**
	 * Constructor.
	 *
	 * @param CardDavBackend     $cardDavBackend CardDAV backend
	 * @param LinkSessionRuntime $runtime        User session and logger
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CardDavBackend $cardDavBackend,
		private readonly LinkSessionRuntime $runtime,
	) {
	}//end __construct()

	/**
	 * The user's addressbook a new contact is created in.
	 *
	 * @return array The addressbook.
	 *
	 * @throws Exception When the user has none.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function requireUserAddressbook(): array {
		$addressbook = $this->findUserAddressbook();
		if ($addressbook === null) {
			throw new Exception('No addressbook found');
		}

		return $addressbook;
	}//end requireUserAddressbook()

	/**
	 * Collect the addressbook IDs owned by the current session user.
	 *
	 * Used to scope contact-link reads to the caller's own addressbooks so a
	 * user cannot resolve links for contacts they do not own.
	 *
	 * @return array<int, int> Addressbook IDs, or [] when anonymous / none.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function currentUserAddressbookIds(): array {
		$user = $this->runtime->userSession->getUser();
		if ($user === null) {
			return [];
		}

		$principal = 'principals/users/' . $user->getUID();
		$addressbooks = $this->cardDavBackend->getAddressBooksForUser($principal);

		return array_map(
			static function (array $addressbook): int {
				return (int)$addressbook['id'];
			},
			$addressbooks
		);
	}//end currentUserAddressbookIds()

	/**
	 * The link rows the caller may see: user links, and links into the caller's own addressbooks.
	 *
	 * @param array<int, ContactLink> $links          The contact's links.
	 * @param array<int, int>         $allowedBookIds The caller's addressbooks.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public static function visibleLinkRows(array $links, array $allowedBookIds): array {
		return array_values(
			array_map(
				static function (ContactLink $link): array {
					return $link->jsonSerialize();
				},
				array_filter(
					$links,
					static fn (ContactLink $link): bool => self::isVisibleLink(link: $link, allowedBookIds: $allowedBookIds)
				)
			)
		);
	}//end visibleLinkRows()

	/**
	 * Whether the caller may see a link: a user link, or one into the caller's own addressbooks.
	 *
	 * @param ContactLink     $link           The link.
	 * @param array<int, int> $allowedBookIds The caller's addressbooks.
	 *
	 * @return bool
	 */
	private static function isVisibleLink(ContactLink $link, array $allowedBookIds): bool {
		if ($link->isUserLink() === true) {
			return true;
		}

		return in_array((int)$link->getAddressbookId(), $allowedBookIds, true);
	}//end isVisibleLink()

	/**
	 * Find the user's default addressbook.
	 *
	 * @return array|null Addressbook data or null.
	 */
	private function findUserAddressbook(): ?array {
		$user = $this->runtime->userSession->getUser();
		if ($user === null) {
			return null;
		}

		$principal = 'principals/users/' . $user->getUID();
		$addressbooks = $this->cardDavBackend->getAddressBooksForUser($principal);

		if (empty($addressbooks) === true) {
			return null;
		}

		// Return first addressbook.
		return $addressbooks[0];
	}//end findUserAddressbook()
}//end class
