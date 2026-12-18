<?php
/**
 * ObjectPartyLinksInterface: the party links on an object.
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

use OCA\OpenRegister\Kernel\Contracts\ContactLinkInterface;

/**
 * Reads the links that name a party on an object.
 *
 * The party services (Processes) read who holds a role on an object; Integrations
 * stores the contact links and binds its mapper in its own map.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
 */
interface ObjectPartyLinksInterface {

	/**
	 * Every party link on an object, oldest first.
	 *
	 * @param string $objectUuid The object uuid.
	 *
	 * @return array<int, ContactLinkInterface> The links naming a party.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function findPartiesForObject(string $objectUuid): array;
}//end interface
