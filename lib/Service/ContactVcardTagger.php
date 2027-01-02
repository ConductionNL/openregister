<?php

/**
 * Contact vCard tagger
 *
 * Writes and removes the X-OPENREGISTER-* properties that tie a vCard in the
 * CardDAV backend to an OpenRegister object and role. Split out of ContactService.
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
use Sabre\VObject\Document;
use Sabre\VObject\Reader;

/**
 * Tags and untags the vCards behind contact links.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Sabre\VObject\Reader::read() is a static factory; Sabre
 * provides no injectable alternative in the library.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
class ContactVcardTagger {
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
	 * Tag a vCard with the object it is linked to and, when given, the role.
	 *
	 * @param Document         $vcard     The vCard.
	 * @param ContactPlacement $placement The linked object and the contact's role.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function tag(Document $vcard, ContactPlacement $placement): void {
		$vcard->add('X-OPENREGISTER-OBJECT', $placement->objectUuid);
		if ($placement->role !== null) {
			$vcard->add('X-OPENREGISTER-ROLE', $placement->role);
		}
	}//end tag()

	/**
	 * Replace the role on the vCard of a link, best-effort; a user link has no vCard.
	 *
	 * @param ContactLink $link The link row.
	 * @param string      $role The new role.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function retagRole(ContactLink $link, string $role): void {
		try {
			$card = $this->linkedCard(link: $link);

			if ($card !== false) {
				$vcard = Reader::read($card['carddata']);
				// Remove old role properties.
				$vcard->remove('X-OPENREGISTER-ROLE');
				$vcard->add('X-OPENREGISTER-ROLE', $role);
				$this->cardDavBackend->updateCard($link->getAddressbookId(), $link->getContactUri(), $vcard->serialize());
			}
		} catch (Exception $e) {
			$this->runtime->logger->warning('Failed to update vCard role: ' . $e->getMessage());
		}
	}//end retagRole()

	/**
	 * Remove the X-OPENREGISTER-* properties from the vCard behind a link, best-effort.
	 *
	 * If the vCard is gone or unreadable the cleanup is skipped and logged,
	 * so the link row can still be deleted: orphan link rows would otherwise
	 * only be cleanable via direct DB DELETE.
	 *
	 * @param ContactLink $link   The link being removed.
	 * @param int         $linkId The link ID, for the log context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function untagLinkedCard(ContactLink $link, int $linkId): void {
		try {
			$this->untagCard(link: $link);
		} catch (\Throwable $e) {
			$this->runtime->logger->warning(
				'Failed to clean vCard properties (link row will still be removed): ' . $e->getMessage(),
				[
					'linkId' => $linkId,
					'addressbookId' => $link->getAddressbookId(),
					'contactUri' => $link->getContactUri(),
				]
			);
		}//end try
	}//end untagLinkedCard()

	/**
	 * Remove an object's properties from the vCard behind one of its links, best-effort; a user link has no vCard.
	 *
	 * @param ContactLink $link The link row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function cleanVcardOf(ContactLink $link): void {
		try {
			if ($link->isUserLink() === true) {
				$this->runtime->logger->debug('User link, no vCard to clean: ' . $link->getContactUid());
				return;
			}

			$this->removeObjectProperties(link: $link);
		} catch (Exception $e) {
			$this->runtime->logger->warning(
				'Failed to clean vCard for contact ' . $link->getContactUid() . ': ' . $e->getMessage()
			);
		}
	}//end cleanVcardOf()

	/**
	 * The CardDAV card behind a link; a user link has none.
	 *
	 * @param ContactLink $link The link row.
	 *
	 * @return array<string, mixed>|false The card, or false when the link is a user link or the card is gone.
	 */
	private function linkedCard(ContactLink $link): array|false {
		if ($link->isUserLink() === true) {
			return false;
		}

		return $this->cardDavBackend->getCard((int)$link->getAddressbookId(), (string)$link->getContactUri());
	}//end linkedCard()

	/**
	 * Remove the X-OPENREGISTER-* properties from the vCard behind a link, when it still exists.
	 *
	 * @param ContactLink $link The link being removed.
	 *
	 * @return void
	 */
	private function untagCard(ContactLink $link): void {
		$card = $this->linkedCard(link: $link);
		if ($card === false) {
			return;
		}

		$vcard = Reader::read($card['carddata']);
		$vcard->remove('X-OPENREGISTER-OBJECT');
		$vcard->remove('X-OPENREGISTER-ROLE');
		$this->cardDavBackend->updateCard($link->getAddressbookId(), $link->getContactUri(), $vcard->serialize());
	}//end untagCard()

	/**
	 * Remove the object and role properties from the vCard behind an addressbook link, when the card still exists.
	 *
	 * @param ContactLink $link The addressbook link row.
	 *
	 * @return void
	 */
	private function removeObjectProperties(ContactLink $link): void {
		$card = $this->cardDavBackend->getCard((int)$link->getAddressbookId(), (string)$link->getContactUri());
		if ($card === false) {
			return;
		}

		$vcard = Reader::read($card['carddata']);
		// Remove properties matching this object only.
		$vcard->remove('X-OPENREGISTER-OBJECT');
		$vcard->remove('X-OPENREGISTER-ROLE');
		$this->cardDavBackend->updateCard(
			$link->getAddressbookId(),
			$link->getContactUri(),
			$vcard->serialize()
		);
	}//end removeObjectProperties()
}//end class
