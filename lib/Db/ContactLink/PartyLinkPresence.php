<?php

/**
 * PartyLinkPresence: whether a party holds a role on an object, read from the contact links.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\ContactLink
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\ContactLink;

use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PartyLinkPresenceInterface;
use OCA\OpenRegister\Service\PersonLinkRef;

/**
 * Looks up the party's link row by object, party contact uid and role.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ContactLink::partyUid is the link table's own key for a party.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-parties-on-its-objects
 */
final class PartyLinkPresence implements PartyLinkPresenceInterface {

	/**
	 * Constructor.
	 *
	 * @param ContactLinkMapperInterface $links The contact link rows.
	 */
	public function __construct(
		private readonly ContactLinkMapperInterface $links,
	) {
	}//end __construct()

	/**
	 * Whether the party is linked to the object in the role.
	 *
	 * @param string $objectUuid The object's uuid.
	 * @param string $partyUuid  The party object's uuid.
	 * @param string $role       The role the link holds.
	 *
	 * @return bool True when such a link exists.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-parties-on-its-objects
	 */
	#[\Override]
	public function isLinked(string $objectUuid, string $partyUuid, string $role): bool {
		return $this->links->findByObjectContactAndRole(
			ref: new PersonLinkRef(
				objectUuid: $objectUuid,
				contactUid: ContactLink::partyUid(partyUuid: $partyUuid),
				role: $role
			)
		) !== null;
	}//end isLinked()
}//end class
