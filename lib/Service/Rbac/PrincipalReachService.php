<?php

/**
 * PrincipalReachService — everything one principal can reach, read from the
 * resolver rather than walked over screens.
 *
 * D-5 IS THE WHOLE DESIGN. "Welke toegang had deze persoon" is the reverse of
 * the query the permission cascade already compiles, and
 * {@see \OCA\OpenRegister\Service\Object\PermissionHandlerInterface} is the one place
 * that answers it: `permittedActionsFor()` says which verbs a principal holds
 * on a schema and `provenanceFor()` says which rule granted each one. Reading
 * those gives one answer that stays true as the rules change. Walking the
 * surfaces gives an answer that is stale the moment a rule moves, and an
 * uitdiensttreding carried out from a stale list leaves access behind.
 *
 * Two sources sit outside the cascade and are read from their own stores: the
 * grants derived from sign-in claims, and the delegations somebody granted.
 * Group membership is listed too, because a rule that names a group is why the
 * principal reaches anything at all, and an administrator about to revoke
 * needs to see the part the revocation will NOT take (ADR-010).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Rbac
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionExplanationInterface;
use OCA\OpenRegister\Service\Object\ProvenanceRequest;
use OCA\OpenRegister\Service\Object\VerbListing;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lists everything a principal can reach, with where each grant comes from.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The listing exists to ask
 * every authority that can grant reach rather than re-derive any of them, so it
 * holds one collaborator per source.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) PrincipalReach is a closed vocabulary,
 * the same shape as DestructionScope and ErasureBucket. Its members are
 * compile-time constants and isRevocable() derives its answer from them, so
 * injecting it would add a collaborator that can never vary.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
class PrincipalReachService implements PrincipalReachListerInterface {
	/**
	 * Why a group-sourced entry is listed but left standing by a revocation.
	 */
	private const GROUP_NOTE = 'Listed, not revoked. Removing an account from a group changes the group '
		. 'and moves every other right it carries, so the revocation leaves it standing.';

	/**
	 * Wire the authorities the listing reads.
	 *
	 * @param PermissionExplanationInterface $permissions The canonical RBAC verdict and its provenance.
	 * @param ReachSources               $sources     The schemas the cascade is asked about, derived grants and delegations.
	 * @param PrincipalDirectory         $directory   Group membership and account lookup.
	 * @param LoggerInterface            $logger      PSR logger.
	 */
	public function __construct(
		private readonly PermissionExplanationInterface $permissions,
		private readonly ReachSources $sources,
		private readonly PrincipalDirectory $directory,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Everything this principal can reach, and where each grant comes from.
	 *
	 * Reads only. Nothing here removes anything, because D-5 says the list is
	 * shown before anything is taken away.
	 *
	 * @param string $principal The account to report on.
	 *
	 * @return array<string, mixed> The reach listing.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	#[\Override]
	public function listFor(string $principal): array {
		$principal = trim($principal);
		return $this->reach(principal: $principal, entries: $this->entriesFor(principal: $principal));
	}//end listFor()

	/**
	 * The reach listing of a principal, with its counts.
	 *
	 * RETAINED IS NOT A ROUNDING ERROR. It is the group-sourced reach a
	 * revocation will leave standing, and an administrator who cannot
	 * see it will believe the act took everything.
	 *
	 * @param string                           $principal The account, trimmed.
	 * @param array<int, array<string, mixed>> $entries   Every entry of its reach.
	 *
	 * @return array<string, mixed> The listing.
	 */
	private function reach(string $principal, array $entries): array {
		$revocable = count(array_filter($entries, static fn (array $entry): bool => $entry['revocable'] === true));
		return [
			'principal' => $principal,
			'exists' => $this->directory->userManager->userExists($principal),
			'generatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
			'total' => count($entries),
			'revocable' => $revocable,
			'retained' => (count($entries) - $revocable),
			'bySource' => $this->countBySource(entries: $entries),
			'entries' => $entries,
		];
	}//end reach()

	/**
	 * Every entry, from every source, in a fixed source order.
	 *
	 * @param string $principal The account.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function entriesFor(string $principal): array {
		return array_merge(
			$this->fromAuthorization(principal: $principal),
			$this->fromGroups(principal: $principal),
			$this->fromDerived(principal: $principal),
			$this->fromDelegations(principal: $principal)
		);
	}//end entriesFor()

	/**
	 * How many entries each source contributed, every source present even at zero.
	 *
	 * @param array<int, array<string, mixed>> $entries The listed entries.
	 *
	 * @return array<string, int> The count per source.
	 */
	private function countBySource(array $entries): array {
		$bySource = array_fill_keys(PrincipalReach::SOURCES, 0);
		foreach ($entries as $entry) {
			$bySource[$entry['source']]++;
		}

		return $bySource;
	}//end countBySource()

	/**
	 * The reach the authorization cascade grants, with the rule that granted it.
	 *
	 * @param string $principal The account.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function fromAuthorization(string $principal): array {
		$entries = [];

		foreach ($this->schemas() as $schema) {
			$actions = $this->actionsOn(schema: $schema, principal: $principal);
			if ($actions === []) {
				continue;
			}

			$request = new ProvenanceRequest(schema: $schema, actions: $actions, userId: $principal, object: null);
			array_push($entries, ...$this->authorizationEntries(request: $request, provenance: $this->provenanceOf(request: $request)));
		}

		return $entries;
	}//end fromAuthorization()

	/**
	 * The verbs the cascade grants the principal on one schema; none when it cannot answer.
	 *
	 * @param Schema $schema    The schema asked about.
	 * @param string $principal The account.
	 *
	 * @return array<int, string> The permitted actions.
	 */
	private function actionsOn(Schema $schema, string $principal): array {
		try {
			return $this->permissions->permittedActionsFor(listing: new VerbListing(schema: $schema, userId: $principal));
		} catch (Throwable $e) {
			$this->warnUnreadable(what: 'the permitted actions on a schema', context: ['schema' => $schema->getId(), 'error' => $e->getMessage()]);
			return [];
		}
	}//end actionsOn()

	/**
	 * The rule that granted each action; empty when the resolver cannot say.
	 *
	 * @param ProvenanceRequest $request The schema, the permitted actions and the account.
	 *
	 * @return array<string, mixed> The provenance per action.
	 */
	private function provenanceOf(ProvenanceRequest $request): array {
		try {
			return $this->permissions->provenanceFor(request: $request);
		} catch (Throwable $e) {
			$this->warnUnreadable(what: 'the provenance of a grant', context: ['schema' => $request->schema->getId(), 'error' => $e->getMessage()]);
			return [];
		}
	}//end provenanceOf()

	/**
	 * One entry per verb the cascade grants on one schema, in the order of the actions.
	 *
	 * @param ProvenanceRequest    $request    The schema and the granted verbs.
	 * @param array<string, mixed> $provenance The rule that granted each verb; a verb without one gets null.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function authorizationEntries(ProvenanceRequest $request, array $provenance): array {
		$entries = [];
		foreach ($request->actions as $action) {
			$entries[] = $this->authorizationEntry(request: $request, action: $action, grantedBy: ($provenance[$action] ?? null));
		}

		return $entries;
	}//end authorizationEntries()

	/**
	 * One action a schema's rules allow the principal.
	 *
	 * `grantedBy` is the rule that decided, straight from the resolver. Without
	 * it an administrator is told they can act and not why, and cannot tell
	 * which rule to change.
	 *
	 * @param ProvenanceRequest $request   The schema and the actions asked about.
	 * @param string            $action    The action.
	 * @param mixed             $grantedBy The rule that allowed it, or null.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function authorizationEntry(ProvenanceRequest $request, string $action, mixed $grantedBy): array {
		return [
			'source' => PrincipalReach::SOURCE_AUTHORIZATION,
			'revocable' => PrincipalReach::isRevocable(PrincipalReach::SOURCE_AUTHORIZATION),
			'schema' => $request->schema->getId(),
			'schemaTitle' => $request->schema->getTitle(),
			'action' => $action,
			'grantedBy' => $grantedBy,
		];
	}//end authorizationEntry()

	/**
	 * The groups the principal belongs to, which rules then name.
	 *
	 * @param string $principal The account.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function fromGroups(string $principal): array {
		$user = $this->directory->userManager->get($principal);
		if ($user === null) {
			return [];
		}

		return array_map(
			static fn (string $groupId): array => self::groupEntry(groupId: $groupId),
			array_values($this->directory->groupManager->getUserGroupIds($user))
		);
	}//end fromGroups()

	/**
	 * One group the principal belongs to.
	 *
	 * @param string $groupId The group.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private static function groupEntry(string $groupId): array {
		return [
			'source' => PrincipalReach::SOURCE_GROUP,
			'revocable' => PrincipalReach::isRevocable(PrincipalReach::SOURCE_GROUP),
			'group' => $groupId,
			'note' => self::GROUP_NOTE,
		];
	}//end groupEntry()

	/**
	 * The grants derived from the claims this account signed in with.
	 *
	 * @param string $principal The account.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function fromDerived(string $principal): array {
		try {
			$grants = $this->sources->derived->grantsFor(userId: $principal);
		} catch (Throwable $e) {
			$this->warnUnreadable(what: 'the derived grants', context: ['principal' => $principal, 'error' => $e->getMessage()]);
			return [];
		}

		return array_map(self::derivedEntry(...), array_values($grants));
	}//end fromDerived()

	/**
	 * One derived grant as a reach entry.
	 *
	 * @param array<string, mixed> $grant The derived grant.
	 *
	 * @return array{source: string, revocable: bool, grant: array<string, mixed>}
	 */
	private static function derivedEntry(array $grant): array {
		return [
			'source' => PrincipalReach::SOURCE_DERIVED,
			'revocable' => PrincipalReach::isRevocable(PrincipalReach::SOURCE_DERIVED),
			'grant' => $grant,
		];
	}//end derivedEntry()

	/**
	 * The delegations this principal holds, excluding the ones already gone.
	 *
	 * @param string $principal The account.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function fromDelegations(string $principal): array {
		try {
			$held = $this->sources->delegations->findHeldBy(principal: $principal);
		} catch (Throwable $e) {
			$this->warnUnreadable(what: 'the delegations held', context: ['principal' => $principal, 'error' => $e->getMessage()]);
			return [];
		}

		return $this->liveDelegationEntries(held: $held);
	}//end fromDelegations()

	/**
	 * The entries of the delegations that are live now.
	 *
	 * A delegation that has lapsed or been revoked is not reach. Listing
	 * it would inflate the count an administrator acts on and make the
	 * revocation report removals that removed nothing.
	 *
	 * @param array<int, DelegationGrant> $held The delegations the principal holds.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function liveDelegationEntries(array $held): array {
		$entries = [];
		$now     = new DateTime();
		foreach ($held as $grant) {
			if ($grant->isLiveAt($now) === true) {
				$entries[] = $this->delegationEntry(grant: $grant);
			}
		}

		return $entries;
	}//end liveDelegationEntries()

	/**
	 * One live delegation the principal holds.
	 *
	 * @param DelegationGrant $grant The delegation.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function delegationEntry(DelegationGrant $grant): array {
		return [
			'source' => PrincipalReach::SOURCE_DELEGATION,
			'revocable' => PrincipalReach::isRevocable(PrincipalReach::SOURCE_DELEGATION),
			'uuid' => $grant->getUuid(),
			'actingAs' => $grant->getActingAs(),
			'scope' => ($grant->getScope() ?? []),
			'expiresAt' => $grant->getExpiresAt()?->format(DATE_ATOM),
		];
	}//end delegationEntry()

	/**
	 * Log that a source could not be read.
	 *
	 * @param string               $what    What could not be read, as it reads in the message.
	 * @param array<string, mixed> $context The account or schema asked about, and the failure's message.
	 *
	 * @return void
	 */
	private function warnUnreadable(string $what, array $context): void {
		$this->logger->warning(message: '[PrincipalReach] Could not read ' . $what, context: $context);
	}//end warnUnreadable()

	/**
	 * Every schema the cascade can be asked about.
	 *
	 * @return array<int, Schema> The schemas.
	 */
	private function schemas(): array {
		try {
			return $this->sources->schemaMapper->findAll();
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[PrincipalReach] Could not list the schemas, so the reach cannot be answered',
				context: ['error' => $e->getMessage()]
			);
			return [];
		}
	}//end schemas()
}//end class
