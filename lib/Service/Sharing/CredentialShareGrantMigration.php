<?php

/**
 * OpenRegister credential share list to object grants
 *
 * Moves the bespoke `sharedWith[]` list of a brokered credential onto the
 * per-object grant primitive (object-level-sharing-and-private-scope 8.3).
 *
 * The broker already reads both (Guard 1c reads the list, Guard 1d the grant),
 * so a credential shared either way is admitted. This writes, for every entry
 * of every credential's list, the grant that admits the same principal: a share
 * on the credential's folder carrying the extension verb `use`. Once every
 * list has its grants, retiring the list (8.5) changes no verdict.
 *
 * Acts as the credential's owner, because only the owner (or an administrator)
 * may grant on an object and a grant records who let the principal in. Every
 * grant it makes carries {@see self::NOTE}, which is how a rollback tells them
 * from grants a person made by hand.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Rbac\GrantRequest;
use OCA\OpenRegister\Service\Rbac\GrantTerms;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCP\IUserManager;
use OCP\IUserSession;
use Throwable;

/**
 * Write the object grants that a credential's share list stands for, or take them back.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
 */
class CredentialShareGrantMigration {
	/**
	 * The broker's register slug (CredentialBrokerService::REGISTER), named here so Core does not reach up into Integrations.
	 *
	 * @var string
	 */
	public const REGISTER = 'credential-broker';

	/**
	 * The broker's credential schema slug (CredentialBrokerService::SCHEMA).
	 *
	 * @var string
	 */
	public const SCHEMA = 'brokeredcredential';

	/**
	 * The note on every grant this migration makes; the rollback revokes only grants carrying it.
	 *
	 * @var string
	 */
	public const NOTE = 'Moved from the credential share list';

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects  Reads the credential objects.
	 * @param ObjectSharingServiceInterface $sharing  Lists, makes and revokes grants.
	 * @param IUserSession              $session  Holds the account the migration acts as.
	 * @param IUserManager              $users    Finds the owner's account.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ObjectSharingServiceInterface $sharing,
		private readonly IUserSession $session,
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * Why this process may not act as the credentials' owners, or '' when it may.
	 *
	 * Only the command line acts as another account, and never while somebody
	 * is signed in: their session would otherwise be swapped mid-request.
	 *
	 * @return string The refusal, or ''.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 */
	public function refusal(): string {
		$signedIn = $this->session->getUser();
		if ($signedIn !== null) {
			return 'the migration does not act as an owner while "'.$signedIn->getUID().'" is signed in';
		}

		return '';
	}//end refusal()

	/**
	 * Every brokered credential, read without RBAC or tenant filtering.
	 *
	 * @return ObjectEntity[] The credentials.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 */
	public function credentials(): array {
		$rows = $this->objects->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: self::SCHEMA),
			filters: ['_limit' => false],
			_rbac: false,
			_multitenancy: false
		);

		if (is_array($rows) === false) {
			return [];
		}

		return array_values(array_filter($rows, static fn ($row) => $row instanceof ObjectEntity));
	}//end credentials()

	/**
	 * Write (or with $apply false, count) the grants one credential's share list stands for.
	 *
	 * An entry naming the owner is skipped: the owner holds the credential already, and the
	 * grant guard refuses a grant to the one granting it. An entry that already has a grant
	 * of the same type to the same principal is left alone, so a second run writes nothing.
	 *
	 * @param ObjectEntity $credential The credential.
	 * @param bool         $apply      Whether to write.
	 *
	 * @return array<int, array{principal: string, outcome: string}> One line per entry.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 */
	public function migrate(ObjectEntity $credential, bool $apply): array {
		$entries = self::shareEntries(credential: $credential);
		if ($entries === []) {
			return [];
		}

		$owner = (string)$credential->getOwner();
		if ($this->hasOwnerAccount(owner: $owner) === false) {
			return self::allOutcome(lines: self::entryLines(entries: $entries), outcome: 'skipped: the credential has no owner account to grant as');
		}

		return $this->asOwner(
			owner: $owner,
			operation: fn (): array => $this->grantEntries(pass: $this->pass(credential: $credential, apply: $apply), entries: $entries)
		);
	}//end migrate()

	/**
	 * The valid entries of a credential's share list.
	 *
	 * @param ObjectEntity $credential The credential.
	 *
	 * @return array<int, array{type: string, id: string, permission: string|null}> The entries.
	 */
	private static function shareEntries(ObjectEntity $credential): array {
		return (new SharePrincipalDeriver())->validEntries(
			sharedWith: ($credential->getObject()[SharePrincipalDeriver::PROP_SHARED_WITH] ?? null)
		);
	}//end shareEntries()

	/**
	 * A migration pass over one credential, reading what is already granted as the current account.
	 *
	 * @param ObjectEntity $credential The credential.
	 * @param bool         $apply      Whether to write.
	 *
	 * @return CredentialGrantPass The pass.
	 */
	private function pass(ObjectEntity $credential, bool $apply): CredentialGrantPass {
		return new CredentialGrantPass(
			credential: $credential,
			owner: (string)$credential->getOwner(),
			present: $this->grantedPrincipals(credential: $credential),
			apply: $apply
		);
	}//end pass()

	/**
	 * One line per share entry, with no outcome yet.
	 *
	 * @param array<int, array{type: string, id: string, permission: string|null}> $entries The share entries.
	 *
	 * @return array<int, array{principal: string, outcome: string}> The lines.
	 */
	private static function entryLines(array $entries): array {
		return array_map(static fn (array $entry): array => ['principal' => $entry['type'].':'.$entry['id'], 'outcome' => ''], $entries);
	}//end entryLines()

	/**
	 * Grant (or count) every entry, as the owner.
	 *
	 * @param CredentialGrantPass                                               $pass    The credential, its owner, what is granted and whether to write.
	 * @param array<int, array{type: string, id: string, permission: string|null}> $entries The share entries.
	 *
	 * @return array<int, array{principal: string, outcome: string}> One line per entry.
	 */
	private function grantEntries(CredentialGrantPass $pass, array $entries): array {
		$lines = [];
		foreach ($entries as $entry) {
			$lines[] = ['principal' => $entry['type'].':'.$entry['id'], 'outcome' => $this->migrateEntry(pass: $pass, entry: $entry)];
		}

		return $lines;
	}//end grantEntries()

	/**
	 * Whether the owner names an existing account the migration can act as.
	 *
	 * @param string $owner The owner's uid.
	 *
	 * @return bool True when it does.
	 */
	private function hasOwnerAccount(string $owner): bool {
		return $owner !== '' && $this->users->get($owner) !== null;
	}//end hasOwnerAccount()

	/**
	 * Revoke (or with $apply false, count) the grants this migration made on one credential.
	 *
	 * @param ObjectEntity $credential The credential.
	 * @param bool         $apply      Whether to write.
	 *
	 * @return array<int, array{principal: string, outcome: string}> One line per grant it made.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 */
	public function rollBack(ObjectEntity $credential, bool $apply): array {
		$owner = (string)$credential->getOwner();
		if ($this->hasOwnerAccount(owner: $owner) === false) {
			return [];
		}

		return $this->asOwner(
			owner: $owner,
			operation: fn (): array => $this->revokeMigrated(credential: $credential, apply: $apply)
		);
	}//end rollBack()

	/**
	 * Revoke (or count) every grant this migration made on the credential, as the owner.
	 *
	 * @param ObjectEntity $credential The credential.
	 * @param bool         $apply      Whether to write.
	 *
	 * @return array<int, array{principal: string, outcome: string}> One line per grant it made.
	 */
	private function revokeMigrated(ObjectEntity $credential, bool $apply): array {
		$lines = [];
		foreach ($this->migratedGrants(credential: $credential) as $grant) {
			$outcome = 'would revoke';
			if ($apply === true) {
				$outcome = $this->revokeOne(credential: $credential, shareId: (string)$grant['id']);
			}

			$lines[] = ['principal' => self::principalOf(grant: $grant), 'outcome' => $outcome];
		}

		return $lines;
	}//end revokeMigrated()

	/**
	 * The grants on the credential that carry this migration's note and an id.
	 *
	 * @param ObjectEntity $credential The credential.
	 *
	 * @return array<int, array<string, mixed>> The grants.
	 */
	private function migratedGrants(ObjectEntity $credential): array {
		return array_values(
			array_filter(
				$this->sharing->listGrants(object: $credential),
				static fn (array $grant): bool => ($grant['note'] ?? null) === self::NOTE && isset($grant['id']) === true
			)
		);
	}//end migratedGrants()

	/**
	 * A grant's principal as `type:id`.
	 *
	 * @param array<string, mixed> $grant The grant.
	 *
	 * @return string The principal.
	 */
	private static function principalOf(array $grant): string {
		return (string)($grant['type'] ?? '').':'.(string)($grant['sharedWith'] ?? '');
	}//end principalOf()

	/**
	 * Grant one entry, or say why not.
	 *
	 * @param CredentialGrantPass                                     $pass  The credential, its owner, what is granted and whether to write.
	 * @param array{type: string, id: string, permission: string|null} $entry The share entry.
	 *
	 * @return string The outcome.
	 */
	private function migrateEntry(CredentialGrantPass $pass, array $entry): string {
		$skip = $pass->skipReason(entry: $entry);
		if ($skip !== '') {
			return $skip;
		}

		if ($pass->apply === false) {
			return 'would grant use';
		}

		try {
			$this->sharing->grantWithTerms(object: $pass->credential, request: self::useRequest(entry: $entry));
		} catch (Throwable $e) {
			return 'failed: '.$e->getMessage();
		}

		return 'granted use';
	}//end migrateEntry()

	/**
	 * The request granting `use` to one entry's principal, noted as this migration's.
	 *
	 * @param array{type: string, id: string, permission: string|null} $entry The share entry.
	 *
	 * @return GrantRequest The request.
	 */
	private static function useRequest(array $entry): GrantRequest {
		return new GrantRequest(
			type: $entry['type'],
			shareWith: $entry['id'],
			terms: new GrantTerms(permissions: 1, verbs: ['use'], note: self::NOTE)
		);
	}//end useRequest()

	/**
	 * Revoke one grant, or say why it failed.
	 *
	 * @param ObjectEntity $credential The credential.
	 * @param string       $shareId    The grant's full share id.
	 *
	 * @return string The outcome.
	 */
	private function revokeOne(ObjectEntity $credential, string $shareId): string {
		try {
			$this->sharing->revoke(object: $credential, shareId: $shareId);
		} catch (Throwable $e) {
			return 'failed: '.$e->getMessage();
		}

		return 'revoked';
	}//end revokeOne()

	/**
	 * The principals that already hold a direct grant on the credential, as `type:id`.
	 *
	 * @param ObjectEntity $credential The credential.
	 *
	 * @return array<string, true> The principals.
	 */
	private function grantedPrincipals(ObjectEntity $credential): array {
		$present = [];
		foreach ($this->sharing->listGrants(object: $credential) as $grant) {
			if (($grant['inherited'] ?? false) === true) {
				continue;
			}

			$present[self::principalOf(grant: $grant)] = true;
		}

		return $present;
	}//end grantedPrincipals()

	/**
	 * Every line with the same outcome.
	 *
	 * @param array<int, array{principal: string, outcome: string}> $lines   The lines.
	 * @param string                                                $outcome The outcome.
	 *
	 * @return array<int, array{principal: string, outcome: string}> The lines.
	 */
	private static function allOutcome(array $lines, string $outcome): array {
		return array_map(static fn (array $line): array => ['principal' => $line['principal'], 'outcome' => $outcome], $lines);
	}//end allOutcome()

	/**
	 * Run one operation as the owner's account, and put the previous user back however it ends.
	 *
	 * @param string   $owner     The owner's uid.
	 * @param callable $operation The operation.
	 *
	 * @return array<int, array{principal: string, outcome: string}> What the operation returns.
	 */
	private function asOwner(string $owner, callable $operation): array {
		$previous = $this->session->getUser();
		$this->session->setVolatileActiveUser($this->users->get($owner));
		try {
			return $operation();
		} finally {
			$this->session->setVolatileActiveUser($previous);
		}
	}//end asOwner()
}//end class
