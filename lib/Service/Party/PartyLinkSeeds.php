<?php
/**
 * PartyLinkSeeds: the party engine's seed port for links.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Party
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Processes\PartyLinkSeedInterface;

/**
 * Links and unlinks seeded parties for the areas above Processes, keeping PartyHolding inside.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-parties-on-its-objects
 */
class PartyLinkSeeds implements PartyLinkSeedInterface {

	/**
	 * Constructor.
	 *
	 * @param PartyRoleService $roles Links and unlinks parties in their roles.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PartyRoleService $roles,
	) {
	}//end __construct()

	/**
	 * Link a party as a named linker.
	 *
	 * @param ObjectEntity         $object   The object.
	 * @param array<string, mixed> $payload  The link fields.
	 * @param string               $linkedBy Who links.
	 *
	 * @return string The link id.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-parties-on-its-objects
	 */
	#[\Override]
	public function link(ObjectEntity $object, array $payload, string $linkedBy): string {
		return (string) $this->roles->importParty(object: $object, payload: $payload, linkedBy: $linkedBy)->getId();
	}//end link()

	/**
	 * Take a party off an object.
	 *
	 * @param string               $objectUuid The object uuid.
	 * @param array<string, mixed> $holding    `partyUuid`, optional `role`.
	 *
	 * @return int How many roles went.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	#[\Override]
	public function unlink(string $objectUuid, array $holding): int {
		$role = $holding['role'] ?? null;
		if ($role !== null) {
			$role = (string) $role;
		}

		return $this->roles->removeParty(
			objectUuid: $objectUuid,
			holding: new PartyHolding(partyUuid: (string) ($holding['partyUuid'] ?? ''), role: $role)
		);
	}//end unlink()
}//end class
