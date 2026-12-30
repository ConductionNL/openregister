<?php

/**
 * PartyLinkPresenceInterface: whether a party holds a role on an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * Answers whether one party is linked to one object in one role.
 *
 * Configuration's example sets check that a party link they wrote is still
 * there; Integrations stores the contact links and binds this port in its own map.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-parties-on-its-objects
 */
interface PartyLinkPresenceInterface {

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
	public function isLinked(string $objectUuid, string $partyUuid, string $role): bool;
}//end interface
