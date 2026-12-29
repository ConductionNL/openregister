<?php

/**
 * Writes the link of a party on an object: the party side of the link row,
 * as UserLinkWriter is the account side and ContactService the CardDAV side.
 *
 * A party link stores `party:<uuid>` as its contact uid, takes its display
 * name from the party record, and needs no Nextcloud account and no
 * Contacts app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/party-model/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PartyLinkRecordInterface;
use OCA\OpenRegister\Service\PersonLinkRef;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Writes one party link row.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
 */
class PartyLinkWriter {

	/**
	 * Constructor.
	 *
	 * @param ContactLinkMapperInterface $links The link rows.
	 * @param TrustedPartyReaderInterface $parties The party records.
	 * @param IUserSession $session The signed-in user, recorded as the linker.
	 */
	public function __construct(
		private readonly ContactLinkMapperInterface $links,
		private readonly TrustedPartyReaderInterface $parties,
		private readonly IUserSession $session,
	) {
	}//end __construct()

	/**
	 * Write a party link, or refresh the one the party already holds in that role.
	 *
	 * @param PartyLinkRequest $request The object, party, role and named linker; the signed-in user wins over the named linker.
	 *
	 * A trusted import (nobody signed in, a linker named) finds the party
	 * without RBAC, as PartyRoleService accepted it; a signed-in caller finds
	 * it with their own rights.
	 *
	 * @return PartyLinkRecordInterface&\OCP\AppFramework\Db\Entity The link as stored.
	 *
	 * @throws Exception 404 when no party has that uuid, 400 when the object is not a party, 401 when nobody is signed in and no linker is named.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 * @spec openspec/changes/example-set-install-agrees-with-the-store/specs/example-sets/spec.md
	 */
	public function write(PartyLinkRequest $request): PartyLinkRecordInterface {
		$signedIn   = $this->session->getUser();
		$party      = $this->readParty(partyUuid: $request->partyUuid, trusted: ($signedIn === null && $request->namesLinker() === true));
		$definition = $this->definitionOf(party: $party, partyUuid: $request->partyUuid);
		$linker     = $this->linkerOf(signedIn: $signedIn, linkedBy: $request->linkedBy);

		[$link, $isNew] = $this->linkFor(request: $request);
		$this->placeLink(link: $link, request: $request);
		$link->setPartyKind($definition->kind());
		$link->setDisplayName($this->displayNameOf(party: $party, definition: $definition));
		$link->setEmail($this->primaryEmailOf(party: $party, definition: $definition));
		$link->setLinkedBy($linker);

		return $this->store(link: $link, isNew: $isNew);
	}//end write()

	/**
	 * The link the party already holds on the object in this role, or a fresh one.
	 *
	 * @param PartyLinkRequest $request The object, party and role.
	 *
	 * @return array{0: PartyLinkRecordInterface&\OCP\AppFramework\Db\Entity, 1: bool} The link, and whether it is new.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	private function linkFor(PartyLinkRequest $request): array {
		$objectUuid = $request->target->objectUuid;
		$contactUid = PartyLinkRecordInterface::PARTY_UID_PREFIX . $request->partyUuid;
		$existing   = $this->links->findByObjectContactAndRole(
			ref: new PersonLinkRef(objectUuid: $objectUuid, contactUid: $contactUid, role: $request->role)
		);

		return [($existing ?? $this->newLink(objectUuid: $objectUuid, contactUid: $contactUid)), ($existing === null)];
	}//end linkFor()

	/**
	 * Put the link on the request's register, schema, party and role, linked now.
	 *
	 * @param PartyLinkRecordInterface&\OCP\AppFramework\Db\Entity      $link    The link to fill.
	 * @param PartyLinkRequest $request The object, party and role.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	private function placeLink(PartyLinkRecordInterface $link, PartyLinkRequest $request): void {
		$link->setRegisterId($request->target->registerId);
		$link->setSchemaId($request->target->schemaId);
		$link->setPartyUuid($request->partyUuid);
		$link->setRole($request->role);
		$link->setLinkedAt(new DateTime());
	}//end placeLink()

	/**
	 * The party to link: a trusted import reads it without RBAC, anyone else
	 * with their own rights.
	 *
	 * @param string $partyUuid The party object's uuid.
	 * @param bool $trusted Whether nobody is signed in and a linker is named.
	 *
	 * @return ObjectEntity The party.
	 *
	 * @throws Exception 404 when no party has that uuid.
	 */
	private function readParty(string $partyUuid, bool $trusted): ObjectEntity {
		$party = match ($trusted) {
			true  => $this->parties->findUnscoped(uuid: $partyUuid),
			false => $this->parties->find(partyUuid: $partyUuid),
		};
		if ($party === null) {
			throw new Exception('Party not found', 404);
		}

		return $party;
	}//end readParty()

	/**
	 * The party declaration of the party's schema.
	 *
	 * @param ObjectEntity $party The party.
	 * @param string $partyUuid The party object's uuid, for the refusal.
	 *
	 * @return PartyDefinition The declaration.
	 *
	 * @throws Exception 400 when the object is not a party.
	 */
	private function definitionOf(ObjectEntity $party, string $partyUuid): PartyDefinition {
		$definition = $this->parties->definitionFor(party: $party);
		if ($definition === null) {
			throw new Exception('Object "' . $partyUuid . '" is not a party: its schema declares no party model', 400);
		}

		return $definition;
	}//end definitionOf()

	/**
	 * Who links: the signed-in user, else the named linker.
	 *
	 * @param IUser|null $signedIn The signed-in user.
	 * @param string|null $linkedBy The named linker.
	 *
	 * @return string The linker's uid.
	 *
	 * @throws Exception 401 when nobody is signed in and no linker is named.
	 */
	private function linkerOf(?IUser $signedIn, ?string $linkedBy): string {
		$linker = ($signedIn?->getUID() ?? $linkedBy);
		if ($linker === null || $linker === '') {
			throw new Exception('No user logged in', 401);
		}

		return $linker;
	}//end linkerOf()

	/**
	 * Insert a new row, or update the one the party already held.
	 *
	 * @param PartyLinkRecordInterface&\OCP\AppFramework\Db\Entity $link The row.
	 * @param bool $isNew Whether the row is new.
	 *
	 * @return PartyLinkRecordInterface&\OCP\AppFramework\Db\Entity The link as stored.
	 */
	private function store(PartyLinkRecordInterface $link, bool $isNew): PartyLinkRecordInterface {
		if ($isNew === true) {
			return $this->links->insert($link);
		}

		return $this->links->update($link);
	}//end store()

	/**
	 * A fresh, non-primary link row for the object and party.
	 *
	 * @param string $objectUuid The object uuid.
	 * @param string $contactUid The party's contact uid.
	 *
	 * @return PartyLinkRecordInterface&\OCP\AppFramework\Db\Entity The unsaved row.
	 */
	private function newLink(string $objectUuid, string $contactUid): PartyLinkRecordInterface {
		$link = $this->links->newPartyLink();
		$link->setObjectUuid($objectUuid);
		$link->setContactUid($contactUid);
		$link->setPrimaryParty(false);

		return $link;
	}//end newLink()

	/**
	 * The name to show for a party: the declared name property, else the
	 * object's own name, else the uuid, so a chip is never blank.
	 *
	 * @param ObjectEntity $party The party.
	 * @param PartyDefinition $definition The declaration.
	 *
	 * @return string The display name.
	 */
	private function displayNameOf(ObjectEntity $party, PartyDefinition $definition): string {
		$property = $definition->nameProperty();
		if ($property !== null) {
			$value = trim((string)($party->getObject()[$property] ?? ''));
			if ($value !== '') {
				return $value;
			}
		}

		$name = trim((string)($party->getName() ?? ''));
		if ($name !== '') {
			return $name;
		}

		return (string)($party->getUuid() ?? '');
	}//end displayNameOf()

	/**
	 * The party's correspondence e-mail, cached on the link so a listing needs
	 * no second read; null when the party holds none.
	 *
	 * @param ObjectEntity $party The party.
	 * @param PartyDefinition $definition The declaration.
	 *
	 * @return string|null The address.
	 */
	private function primaryEmailOf(ObjectEntity $party, PartyDefinition $definition): ?string {
		$preferred = $this->parties->addressesOfKind(party: $party, selection: new PartyAddressSelection(kind: 'correspondence', definition: $definition));
		if ($preferred === []) {
			$preferred = $this->parties->addresses(party: $party, definition: $definition);
		}

		foreach ($preferred as $address) {
			if ($address['type'] === 'email') {
				return $address['value'];
			}
		}

		return null;
	}//end primaryEmailOf()
}//end class
