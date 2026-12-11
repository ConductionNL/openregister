<?php
/**
 * PartyLinkSeedInterface: linking and unlinking a seeded party on an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Seeded party links, for an area above Processes that ships example or seed data.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-parties-on-its-objects
 */
interface PartyLinkSeedInterface {

	/**
	 * Link a party to an object in a role, as a named linker rather than the session user.
	 *
	 * @param ObjectEntity         $object   The object the party goes on.
	 * @param array<string, mixed> $payload  `partyUuid`, `role`, `validFrom`, `validUntil`, `note`, `primary`.
	 * @param string               $linkedBy Who links the party, such as the app that ships an example set.
	 *
	 * @return string The id of the stored link.
	 *
	 * @throws \Exception 400 for an undeclared kind or role, 404 for an unknown party.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-parties-on-its-objects
	 */
	public function link(ObjectEntity $object, array $payload, string $linkedBy): string;

	/**
	 * Take a party off an object: in the one role named, or in every role.
	 *
	 * @param string               $objectUuid The object uuid.
	 * @param array<string, mixed> $holding    `partyUuid`, and `role` for only that role.
	 *
	 * @return int How many roles went.
	 *
	 * @throws \Exception 404 when the party holds no such role.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function unlink(string $objectUuid, array $holding): int;
}//end interface
