<?php

/**
 * Contact card reader
 *
 * Reads the fields OpenRegister caches on a contact link from its vCard in
 * the CardDAV backend: the first phone number, the primary organisation and
 * an avatar URL (a PHOTO uri, inline bytes as a data URL, or the Contacts
 * app's per-uid route). Split out of ContactService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use OCA\DAV\CardDAV\CardDavBackend;
use OCA\OpenRegister\Db\ContactLink;
use Sabre\VObject\Document;
use Sabre\VObject\Parameter;
use Sabre\VObject\Property;
use Sabre\VObject\Reader;

/**
 * Reads the cached fields of a linked vCard.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
class ContactCardReader {
	/**
	 * Enrichment TTL for cached vCard fields.
	 *
	 * `getContactsForObject()` re-reads the vCard (phone/org/avatar)
	 * when the cached link row is older than this. The cached values
	 * still take precedence so the serialised payload remains stable
	 * on the hot path; the re-enrichment back-fills only when CardDAV
	 * disagrees with the cache, and the update is best-effort.
	 *
	 * @var int Seconds. Defaults to 24h.
	 */
	private const ENRICHMENT_TTL_SECONDS = 86400;

	/**
	 * Constructor.
	 *
	 * @param CardDavBackend     $cardDavBackend The CardDAV backend the cards are read from.
	 * @param LinkSessionRuntime $runtime        The session and logger of the contact links.
	 */
	public function __construct(
		private readonly CardDavBackend $cardDavBackend,
		private readonly LinkSessionRuntime $runtime,
	) {
	}//end __construct()

	/**
	 * Resolve the supplementary vCard fields (`phone`, `org`, `avatarUrl`)
	 * for a link row.
	 *
	 * Returns a defaults-shaped array even when the lookup fails so the
	 * caller never sees missing keys.
	 *
	 * @param ContactCardRef|null $card       The vCard (e.g. `jan.vcf` in an
	 *                                        addressbook); null when the row
	 *                                        lacks an id or uri.
	 * @param string|null         $contactUid The vCard UID (used to build a
	 *                                        fallback avatar route when PHOTO
	 *                                        is absent).
	 *
	 * @return array{phone: ?string, org: ?string, avatarUrl: ?string}
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function fields(?ContactCardRef $card, ?string $contactUid): array {
		$defaults = ['phone' => null, 'org' => null, 'avatarUrl' => null];

		// No CardDAV coordinates: still emit a fallback avatar URL when
		// there is a uid, so the chip can render an initials placeholder.
		if ($this->hasCardCoordinates(card: $card) === false) {
			$defaults['avatarUrl'] = $this->contactPhotoRoute(contactUid: $contactUid);
			return $defaults;
		}

		return $this->fieldsFromCard(
			vcard: $this->readCard(addressbookId: $card->addressbookId, contactUri: $card->contactUri),
			contactUid: $contactUid
		);
	}//end fields()

	/**
	 * The phone, organisation and avatar URL of a parsed vCard; all null
	 * when the card could not be read.
	 *
	 * Without an embedded PHOTO the Contacts app's per-uid avatar route is
	 * used; it 404s when the contact has no photo, which the UI treats as
	 * "use the initials placeholder".
	 *
	 * @param Document|null $vcard      The parsed vCard, or null.
	 * @param string|null   $contactUid The vCard UID.
	 *
	 * @return array{phone: ?string, org: ?string, avatarUrl: ?string}
	 */
	private function fieldsFromCard(?Document $vcard, ?string $contactUid): array {
		if ($vcard === null) {
			return ['phone' => null, 'org' => null, 'avatarUrl' => null];
		}

		return [
			'phone' => $this->firstPhone(vcard: $vcard),
			'org' => $this->primaryOrganisation(vcard: $vcard),
			'avatarUrl' => $this->photoUrl(vcard: $vcard) ?? $this->contactPhotoRoute(contactUid: $contactUid),
		];
	}//end fieldsFromCard()

	/**
	 * Whether there is a vCard reference with a non-empty vCard uri.
	 *
	 * @param ContactCardRef|null $card The vCard reference.
	 *
	 * @return bool
	 */
	private function hasCardCoordinates(?ContactCardRef $card): bool {
		return $card !== null && $card->contactUri !== '';
	}//end hasCardCoordinates()

	/**
	 * Fetch and parse a vCard, or null when it cannot be read.
	 *
	 * @param int    $addressbookId The CardDAV addressbook id.
	 * @param string $contactUri    The vCard uri.
	 *
	 * @return Document|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Sabre\VObject\Reader::read() is a static factory; Sabre offers no instance to inject.
	 */
	private function readCard(int $addressbookId, string $contactUri): ?Document {
		$cardData = $this->fetchCardData(addressbookId: $addressbookId, contactUri: $contactUri);
		if ($cardData === null) {
			return null;
		}

		try {
			return Reader::read($cardData);
		} catch (\Throwable $e) {
			$this->runtime->logger->debug('vCard parse failed for enrichment: ' . $e->getMessage());
			return null;
		}
	}//end readCard()

	/**
	 * The raw vCard data of a card, or null when the backend has none.
	 *
	 * @param int    $addressbookId The CardDAV addressbook id.
	 * @param string $contactUri    The vCard uri.
	 *
	 * @return mixed The `carddata` value, or null.
	 */
	private function fetchCardData(int $addressbookId, string $contactUri): mixed {
		try {
			$card = $this->cardDavBackend->getCard($addressbookId, $contactUri);
		} catch (\Throwable $e) {
			$this->runtime->logger->debug('vCard lookup failed for enrichment: ' . $e->getMessage());
			return null;
		}

		if ($card === false || isset($card['carddata']) === false) {
			return null;
		}

		return $card['carddata'];
	}//end fetchCardData()

	/**
	 * The first non-empty TEL value of a vCard.
	 *
	 * @param Document $vcard The parsed vCard.
	 *
	 * @return string|null
	 */
	private function firstPhone(Document $vcard): ?string {
		foreach ($vcard->select('TEL') as $entry) {
			$value = (string) $entry;
			if ($value !== '') {
				return $value;
			}
		}

		return null;
	}//end firstPhone()

	/**
	 * The primary organisation name of a vCard ORG (`Acme;Engineering` gives `Acme`).
	 *
	 * @param Document $vcard The parsed vCard.
	 *
	 * @return string|null
	 */
	private function primaryOrganisation(Document $vcard): ?string {
		if (isset($vcard->ORG) === false) {
			return null;
		}

		$primary = trim(explode(';', (string) $vcard->ORG)[0]);
		if ($primary === '') {
			return null;
		}

		return $primary;
	}//end primaryOrganisation()

	/**
	 * The avatar URL an embedded PHOTO gives: a URL or data URL as is,
	 * inline image bytes wrapped as a base64 data URL.
	 *
	 * Sabre classifies vCard 3.0 PHOTO bodies without `VALUE=URI` as
	 * Binary, so the raw mime-dir value decides the shape.
	 *
	 * @param Document $vcard The parsed vCard.
	 *
	 * @return string|null
	 */
	private function photoUrl(Document $vcard): ?string {
		if (isset($vcard->PHOTO) === false) {
			return null;
		}

		$photo = $vcard->PHOTO;
		$rawValue = $this->photoRawValue(photo: $photo);
		if ($rawValue === '') {
			return null;
		}

		if (preg_match('#^(https?://|data:)#i', $rawValue) === 1) {
			return $rawValue;
		}

		return 'data:' . $this->photoMediaType(photo: $photo) . ';base64,' . $rawValue;
	}//end photoUrl()

	/**
	 * The raw mime-dir value of a PHOTO, else its string value.
	 *
	 * @param Property $photo The PHOTO property.
	 *
	 * @return string
	 */
	private function photoRawValue(Property $photo): string {
		$rawValue = (string) $photo->getRawMimeDirValue();
		if ($rawValue === '') {
			$rawValue = (string) $photo;
		}

		return $rawValue;
	}//end photoRawValue()

	/**
	 * The media type of an inline PHOTO, from its TYPE parameter (default JPEG).
	 *
	 * @param Property $photo The PHOTO property.
	 *
	 * @return string
	 */
	private function photoMediaType(Property $photo): string {
		$type = $photo['TYPE'];
		if ($type instanceof Parameter === false || (string) $type->getValue() === '') {
			return 'image/jpeg';
		}

		return 'image/' . strtolower((string) $type->getValue());
	}//end photoMediaType()

	/**
	 * The Contacts app's per-uid avatar route, or null without a uid.
	 *
	 * @param string|null $contactUid The vCard UID.
	 *
	 * @return string|null
	 */
	private function contactPhotoRoute(?string $contactUid): ?string {
		if ($contactUid === null || $contactUid === '') {
			return null;
		}

		return '/index.php/apps/contacts/photo/' . rawurlencode($contactUid);
	}//end contactPhotoRoute()

	/**
	 * Whether the link's cached fields are older than the enrichment TTL, or were never stamped.
	 *
	 * @param ContactLink $link The link row.
	 * @param DateTime    $now  The listing time.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function isStale(ContactLink $link, DateTime $now): bool {
		$linkedAt = $link->getLinkedAt();
		return (
			$linkedAt === null
			|| ($now->getTimestamp() - $linkedAt->getTimestamp()) > self::ENRICHMENT_TTL_SECONDS
		);
	}//end isStale()

	/**
	 * Whether the link carries any cached vCard field.
	 *
	 * @param ContactLink $link The link row.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function hasCachedValues(ContactLink $link): bool {
		return (
			$link->getPhone() !== null
			|| $link->getOrg() !== null
			|| $link->getAvatarUrl() !== null
		);
	}//end hasCachedValues()

	/**
	 * The text of a vCard property, or null when the card does not have it.
	 *
	 * @param Document $vcard    The parsed vCard.
	 * @param string   $property The property name, such as FN or EMAIL.
	 *
	 * @return string|null The first value of the property.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function text(Document $vcard, string $property): ?string {
		if (isset($vcard->$property) === false) {
			return null;
		}

		return (string) $vcard->$property;
	}//end text()
}//end class
