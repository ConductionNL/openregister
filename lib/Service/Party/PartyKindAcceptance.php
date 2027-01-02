<?php

/**
 * Whether an object's schema accepts a party's kind and role.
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
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\VocabularyEntries;

/**
 * Refuses a party the object's schema does not accept.
 *
 * A schema that declares `partyKinds` accepts only a party of one of those
 * kinds, and, when that kind names `roles`, only in one of them. A schema
 * that declares none, or no schema at all, accepts every party.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
 */
class PartyKindAcceptance {

	/**
	 * Constructor.
	 *
	 * @param TrustedPartyReaderInterface $parties The party records.
	 */
	public function __construct(
		private readonly TrustedPartyReaderInterface $parties,
	) {
	}//end __construct()

	/**
	 * Refuse a party kind or a role the schema does not accept, naming it.
	 *
	 * A schema that declares no party kinds accepts every kind, which is what
	 * keeps a register written before the party model behaving as it did. The
	 * trusted import (a named linker, no user) finds the party without RBAC, a
	 * request with its caller's rights.
	 *
	 * @param PartyLinkRequest $request  The party being added and its role; a named linker finds the party without RBAC.
	 * @param Schema|null      $schema  The object's schema; none accepts every party.
	 *
	 * @return void
	 *
	 * @throws Exception 400 naming the kind or the role, 404 when the party is unknown.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function assertAccepted(PartyLinkRequest $request, ?Schema $schema): void {
		$kinds = self::declaredKinds(schema: $schema);
		if ($kinds === []) {
			return;
		}

		$definition = $this->definitionOfParty(partyUuid: $request->partyUuid, unscoped: $request->namesLinker());
		$accepted   = self::acceptedKind(kinds: $kinds, kind: $definition->kind());
		$this->assertRoleOfKind(accepted: $accepted, role: $request->role);
	}//end assertAccepted()

	/**
	 * The party kinds the object's schema accepts; none when there is no
	 * schema to read, so every party is accepted.
	 *
	 * @param Schema|null $schema The object's schema.
	 *
	 * @return array<int, array<string, mixed>> The kinds.
	 */
	private static function declaredKinds(?Schema $schema): array {
		if ($schema === null) {
			return [];
		}

		return (new VocabularyEntries())->configuredVocabulary(configuration: $schema->getConfiguration(), config: 'partyKinds');
	}//end declaredKinds()

	/**
	 * The declaration of the party being linked.
	 *
	 * @param string $partyUuid The party's uuid.
	 * @param bool $unscoped Whether to read it without RBAC (a trusted import).
	 *
	 * @return PartyDefinition The declaration.
	 *
	 * @throws Exception 404 when the party is not found, 400 when it is not a party.
	 */
	private function definitionOfParty(string $partyUuid, bool $unscoped): PartyDefinition {
		$party = match ($unscoped) {
			true  => $this->parties->findUnscoped(uuid: $partyUuid),
			false => $this->parties->find(partyUuid: $partyUuid),
		};

		if ($party === null) {
			throw new Exception('Party not found', 404);
		}

		$definition = $this->parties->definitionFor(party: $party);
		if ($definition === null) {
			throw new Exception('Object "' . $partyUuid . '" is not a party: its schema declares no party model', 400);
		}

		return $definition;
	}//end definitionOfParty()

	/**
	 * The first declared kind with the party's kind as its key.
	 *
	 * @param array<int, array<string, mixed>> $kinds The declared kinds.
	 * @param string $kind The party's kind.
	 *
	 * @return array<string, mixed> The accepted kind.
	 *
	 * @throws Exception 400 when no declared kind matches, naming every declared key.
	 */
	private static function acceptedKind(array $kinds, string $kind): array {
		foreach ($kinds as $declared) {
			if ($declared['key'] === $kind) {
				return $declared;
			}
		}

		$keys = array_map(static fn (array $declared): string => $declared['key'], $kinds);
		throw new Exception(
			'Party kind "' . $kind . '" is not one of: ' . implode(', ', $keys),
			400
		);
	}//end acceptedKind()

	/**
	 * Refuse a role the accepted kind does not name; a kind naming none takes any.
	 *
	 * @param array<string, mixed> $accepted The accepted kind entry.
	 * @param string|null $role The role.
	 *
	 * @return void
	 *
	 * @throws Exception 400 naming the kind and its roles.
	 */
	private function assertRoleOfKind(array $accepted, ?string $role): void {
		$roles = self::declaredRoles(accepted: $accepted);
		if ($roles === [] || $role === null || in_array($role, $roles, true) === true) {
			return;
		}

		throw new Exception(
			'Party kind "' . $accepted['key'] . '" holds only the roles: ' . implode(', ', $roles),
			400
		);
	}//end assertRoleOfKind()

	/**
	 * The roles a kind declares; none when it names no list of roles.
	 *
	 * @param array<string, mixed> $accepted The accepted kind.
	 *
	 * @return array<int, mixed> The roles.
	 */
	private static function declaredRoles(array $accepted): array {
		$roles = ($accepted['roles'] ?? null);
		if (is_array($roles) === false) {
			return [];
		}

		return $roles;
	}//end declaredRoles()
}//end class
