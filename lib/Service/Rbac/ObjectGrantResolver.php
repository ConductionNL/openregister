<?php

/**
 * Object grant resolver — which objects has this caller been invited to.
 *
 * A per-object grant is a real Nextcloud share on the object's NC folder (design
 * D1 / Q1: `IShare` is Files-bound and cannot target an object, but every object
 * has a folder, created on demand). Core owns the share record — token, expiry,
 * password, mailer, federation handshake, revocation — and OpenRegister owns only
 * the authorization verdict.
 *
 * READ-THROUGH, NEVER CACHED ACROSS REQUESTS (design D2). `IShare` is core state
 * that mutates outside OpenRegister: a user opens the Files share panel and
 * revokes a share, and nothing tells us. A stored copy would be an
 * access-control bug in BOTH directions — a stale grant admits somebody whose
 * share was revoked, and a stale revocation hides an object from somebody
 * entitled to it. So this resolves from `IManager` and memoises for the LIFETIME
 * OF ONE REQUEST only, which is what makes "revocation denies on the next
 * request" true by construction rather than by a cache-invalidation rule
 * somebody has to remember.
 *
 * WHY IT RETURNS UUIDs RATHER THAN ANSWERING PER ROW. The list emitters need the
 * grant set INSIDE a SQL query, and there is no join from a magic table to core's
 * share tables that survives both platforms and the UNION arm. So the caller's
 * grants are resolved ONCE per request and passed into the emitters as a value.
 * That is a per-request resolve, not a per-row one, and both emitters and both
 * PHP paths read the same set.
 *
 * FOLDER SHARES ONLY. A share on a FILE inside an object's folder is a file
 * share: a different concept, already served by
 * {@see \OCA\OpenRegister\Service\ShareLinkService}, and deliberately left alone.
 * Only a share whose node IS the object's folder grants the OBJECT.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCP\Share\IManager;
use OCP\Share\IShare;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves the object UUIDs a caller has been granted, from core's shares.
 */
class ObjectGrantResolver implements ObjectGrantResolverInterface {

	/**
	 * Share types that name a PRINCIPAL, and so can grant an object.
	 *
	 * Link and email shares are deliberately absent: they are bearer
	 * capabilities resolved from a token by whoever presents it, not grants to a
	 * logged-in caller, so they are decided on the public entry point rather
	 * than in this filter. Remote types are here so a federated principal is one
	 * more principal (design D5) rather than a second decision path.
	 *
	 * @var int[]
	 */
	private const PRINCIPAL_SHARE_TYPES = [
		IShare::TYPE_USER,
		IShare::TYPE_GROUP,
		IShare::TYPE_REMOTE,
		IShare::TYPE_REMOTE_GROUP,
	];

	/**
	 * Shares to read per type before giving up.
	 *
	 * Core's own default is 50. A caller with more granted objects than this
	 * would silently stop seeing the rest, so the bound is paged through and a
	 * WARNING is logged when it is actually hit — a silent truncation here reads
	 * as "you have no access", which is indistinguishable from a revoked share.
	 *
	 * @var integer
	 */
	private const PAGE_SIZE = 100;

	/**
	 * Maximum pages per share type.
	 *
	 * @var integer
	 */
	private const MAX_PAGES = 20;

	/**
	 * Per-REQUEST memoisation, keyed by user id. Never persisted (design D2).
	 *
	 * @var array<string, array<string, int>>
	 */
	private array $memoised = [];

	/**
	 * Extension verbs carried by the caller's grants, keyed by object UUID.
	 *
	 * Populated during the same resolve as the bitmask and cleared by the same
	 * `forget()`, so the two can never disagree about which request they belong
	 * to.
	 *
	 * @var array<string, string[]>
	 */
	private array $verbs = [];

	/**
	 * Which ancestor each INHERITED grant came from, keyed by object UUID.
	 *
	 * Populated by the same resolve as the map above and cleared by the same
	 * `forget()`, so the two cannot disagree about which request they describe.
	 * An object absent from this map holds a DIRECT grant, which is what makes
	 * the two distinguishable in the audit (REQ-RIC-004).
	 *
	 * @var array<string, string>
	 */
	private array $inheritedFrom = [];

	/**
	 * Object UUIDs whose grant is marked as not travelling to descendants.
	 *
	 * Keyed by object and cleared by the same `forget()` as the maps above,
	 * for the same reason: this decides an authorization answer and a stale
	 * entry is wrong in both directions.
	 *
	 * @var array<string, bool>
	 */
	private array $notInheritable = [];

	/**
	 * Reads what a share declares about a grant; stateless, made on first use.
	 *
	 * @var ShareGrantAttributes|null
	 */
	private ?ShareGrantAttributes $shareAttributes = null;

	/**
	 * Keeps the shares that are on their object's stored folder; made on first use.
	 *
	 * @var StoredFolderShares|null
	 */
	private ?StoredFolderShares $storedFolderShares = null;

	/**
	 * Says when the caller certainly holds no grant; made on first use.
	 *
	 * @var ShareGrantProbe|null
	 */
	private ?ShareGrantProbe $probe = null;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 * @param ContainerInterface $container App container the share manager is resolved from on demand.
	 * @param HierarchyGrantExpander|null $hierarchy Expands a grant down every declared hierarchy. Nullable and
	 *                                               last so adding it is not a fatal at an existing construction
	 *                                               site; absent means nothing is inherited, which scopes.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
		private readonly ?HierarchyGrantExpander $hierarchy = null,
	) {
	}//end __construct()

	/**
	 * The reader of what a share declares about a grant.
	 *
	 * @return ShareGrantAttributes The reader.
	 */
	private function shareAttributes(): ShareGrantAttributes {
		return $this->shareAttributes ??= new ShareGrantAttributes();
	}//end shareAttributes()

	/**
	 * The object UUIDs granted to a caller, mapped to the permission bitmask.
	 *
	 * @param string|null $userId The caller, or null when anonymous.
	 *
	 * @return array<string, int> Object UUID => core permission bitmask.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function grantedObjectUuids(?string $userId): array {
		// An anonymous caller holds no principal grants. A link or email
		// capability is decided from its token on the public entry point, not
		// here — see PRINCIPAL_SHARE_TYPES.
		if ($userId === null || $userId === '') {
			return [];
		}

		if (array_key_exists($userId, $this->memoised) === true) {
			return $this->memoised[$userId];
		}

		$this->memoised[$userId] = $this->resolve(userId: $userId);

		return $this->memoised[$userId];
	}//end grantedObjectUuids()

	/**
	 * Resolve a caller's grants from core's share manager, uncached.
	 *
	 * @param string $userId The caller.
	 *
	 * @return array<string, int> Object UUID => core permission bitmask.
	 */
	private function resolve(string $userId): array {
		$manager = $this->shareManager();
		if ($manager === null) {
			// Fail CLOSED: an unreachable share manager means "no grants", which
			// hides objects rather than exposing them. It must never fall
			// through to an open result.
			$this->logger->error(
				message: '[ObjectGrantResolver] Share manager unreachable; treating the caller as holding no grants',
				context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId]
			);
			return [];
		}

		// MOST READERS HOLD NO GRANT. One query over the share table settles
		// that before the twelve share-manager reads below. The probe only ever
		// answers "certainly none"; any doubt sends the caller through the full
		// walk, so the walk stays the one place a grant is admitted.
		$this->probe ??= new ShareGrantProbe(container: $this->container);
		if ($this->probe->mayHoldGrants(userId: $userId, shareTypes: self::PRINCIPAL_SHARE_TYPES) === false) {
			return $this->expandDownHierarchies(granted: []);
		}

		$run = new ShareGrantRun(manager: $manager, userId: $userId);
		foreach (self::PRINCIPAL_SHARE_TYPES as $shareType) {
			$run->shareType = $shareType;
			$this->collectForType(run: $run);
		}

		// THE ISSUER KEEPS WHAT THEY ISSUED (D-3). A grant the caller issued
		// conveys its access to the caller too, read from the grant itself
		// (core records the issuer as `sharedBy`) and through the same
		// folder check, so revoking the grant takes the issuer's access with
		// it. Nothing is inferred from any other row.
		$run->issued = true;
		foreach (self::PRINCIPAL_SHARE_TYPES as $shareType) {
			$run->shareType = $shareType;
			$this->collectForType(run: $run);
		}

		$this->admitCandidates(run: $run);

		return $this->expandDownHierarchies(granted: $run->granted);
	}//end resolve()

	/**
	 * Expand a direct grant map down every declared hierarchy.
	 *
	 * @param array<string, int> $granted The caller's direct grants.
	 *
	 * @return array<string, int> The grants including inherited ones.
	 */
	private function expandDownHierarchies(array $granted): array {
		// A GRANT ON A PARENT REACHES ITS CHILDREN (ledger row Q13.23). The
		// expansion happens HERE, on the map, rather than at each decision,
		// because this map is the one funnel every path takes: the per-object
		// check reads it through `isGranted()` and both list emitters read it
		// through `grantedObjectUuidsFor()`. Expanding it once is the only
		// placement where a list and an object read cannot disagree, which is
		// exactly what the change's D-3 is about and is not a theoretical
		// worry: the two are compiled by different code into different
		// languages.
		//
		// It runs BEFORE the memo is written, so the expansion is paid once per
		// request like everything else here, and `forget()` drops it with the
		// rest.
		// Only the grants that TRAVEL seed the descent. A grant marked as not
		// inheritable still admits the object it was written on; it simply
		// stops there, which is what lets an access review finish.
		$seeds = array_diff_key($granted, $this->notInheritable);

		$expanded = $this->hierarchy?->expand(granted: $granted, seeds: $seeds);
		if ($expanded === null) {
			return $granted;
		}

		$this->inheritedFrom = ($this->inheritedFrom + $expanded['sources']);

		return $expanded['granted'];
	}//end expandDownHierarchies()

	/**
	 * Which ancestor a grant came from, or null when it was written on the object.
	 *
	 * The provenance the discovery endpoint and the scope audit report
	 * (REQ-RIC-004). An administrator looking at a descendant sees access they
	 * cannot otherwise explain and cannot remove, because the grant is not on
	 * the object in front of them; naming the ancestor is what turns that into
	 * an answer.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return string|null The ancestor's UUID, or null for a direct grant.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function inheritedFrom(string $objectUuid): ?string {
		return ($this->inheritedFrom[$objectUuid] ?? null);
	}//end inheritedFrom()

	/**
	 * Whether the caller holds any grant at all.
	 *
	 * The list emitters use this to decide whether the grant branch is worth
	 * emitting, and `MagicSearchHandler` uses it to force the organisation
	 * filter on — a grant must never widen the tenant edge (design D3c).
	 *
	 * @param string|null $userId The caller.
	 *
	 * @return bool True when at least one object is granted to this caller.
	 */
	#[\Override]
	public function hasAnyGrant(?string $userId): bool {
		return empty($this->grantedObjectUuids(userId: $userId)) === false;
	}//end hasAnyGrant()

	/**
	 * The core permission bit an action requires, or null when it has none.
	 *
	 * Core's bitmask has five verbs. An OpenRegister action outside that set —
	 * a custom verb like ZGW's `besluit_nemen` — has NO bit, and a grant
	 * therefore cannot admit it: it returns null and the caller fails closed.
	 * That is the conservative direction and it matches design Q5, where RBAC
	 * grants visibility only and an extension verb is enforced at the endpoint
	 * that performs it.
	 *
	 * The table itself lives in {@see PermissionBit}, so the hierarchy expander
	 * can reach the SAME answer without an instance of this service. ONE table,
	 * not two: a second copy of this map is a second answer to "which bit is
	 * update", and the day they disagree an inherited grant carries a verb the
	 * ancestor never had.
	 *
	 * @param string $action The action being decided.
	 *
	 * @return integer|null The required bit, or null when the action has none.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function permissionFor(string $action): ?int {
		return PermissionBit::forAction(action: $action);
	}//end permissionFor()

	/**
	 * The object UUIDs granted to a caller FOR ONE ACTION.
	 *
	 * A grant carries a permission, and until this existed every grant admitted
	 * every action — a read-only invitation silently allowed delete. The list
	 * emitters use this so the grant branch only ever names rows the caller may
	 * reach for the action being filtered.
	 *
	 * @param string|null $userId The caller.
	 * @param string $action The action being decided.
	 *
	 * @return array<string, int> Object UUID => permission bitmask.
	 */
	#[\Override]
	public function grantedObjectUuidsFor(?string $userId, string $action): array {
		$required = $this->permissionFor(action: $action);
		if ($required === null) {
			return [];
		}

		$granted = [];
		foreach ($this->grantedObjectUuids(userId: $userId) as $uuid => $permissions) {
			if (($permissions & $required) === $required) {
				$granted[$uuid] = $permissions;
			}
		}

		return $granted;
	}//end grantedObjectUuidsFor()

	/**
	 * Whether one object is granted to the caller for one action.
	 *
	 * @param GrantLookup $lookup The caller and the object's UUID.
	 * @param string      $action The action being decided.
	 *
	 * @return bool True when a grant exists that carries the action's permission.
	 */
	#[\Override]
	public function isGranted(GrantLookup $lookup, string $action = 'read'): bool {
		return $this->namesAnObject(objectUuid: $lookup->objectUuid) === true
			&& array_key_exists((string)$lookup->objectUuid, $this->grantedObjectUuidsFor(userId: $lookup->userId, action: $action));
	}//end isGranted()

	/**
	 * Whether a uuid names an object at all; no grant answers for a missing one.
	 *
	 * @param string|null $objectUuid The object.
	 *
	 * @return bool False for null and for the empty string.
	 */
	private function namesAnObject(?string $objectUuid): bool {
		return $objectUuid !== null && $objectUuid !== '';
	}//end namesAnObject()

	/**
	 * Forget the memoised grants.
	 *
	 * For tests, and for the one production case that needs it: code that
	 * creates or revokes a grant and then re-decides within the SAME request.
	 *
	 * @param string|null $userId Only this caller, or null for everybody.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function forget(?string $userId = null): void {
		if ($userId === null) {
			$this->memoised = [];
			$this->verbs = [];
			$this->inheritedFrom = [];
			$this->notInheritable = [];
			return;
		}

		unset($this->memoised[$userId]);

		// The verb map is keyed by OBJECT, not by user, so a per-user forget
		// cannot prune it precisely. Clearing it wholly is the safe direction:
		// it is rebuilt on the next resolve, and a stale verb would admit.
		// The inherited-from map is keyed by object for the same reason and is
		// cleared for the same one.
		$this->verbs = [];
		$this->inheritedFrom = [];
		$this->notInheritable = [];
	}//end forget()

	/**
	 * Page through one share type, adding folder shares to the grant map.
	 *
	 * @param ShareGrantRun $run The manager, the caller, the share type, and the grant map it fills.
	 *
	 * @return void
	 */
	private function collectForType(ShareGrantRun $run): void {
		$page = 0;
		while ($page < self::MAX_PAGES) {
			if ($this->absorbPage(run: $run, shares: $this->readPage(run: $run, page: $page)) === false) {
				return;
			}

			$page++;
		}

		$this->warnPagingBound(run: $run);
	}//end collectForType()

	/**
	 * Say that the paging bound was hit, so some grants of this type were not read.
	 *
	 * @param ShareGrantRun $run The run: its share type.
	 *
	 * @return void
	 */
	private function warnPagingBound(ShareGrantRun $run): void {
		$this->logger->warning(
			message: '[ObjectGrantResolver] Hit the share paging bound; some grants were NOT read',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'shareType' => $run->shareType,
				'bound' => (self::PAGE_SIZE * self::MAX_PAGES),
			]
		);
	}//end warnPagingBound()

	/**
	 * Add one page of shares to the run's candidates, and say whether another page may follow.
	 *
	 * @param ShareGrantRun $run    The run whose grant map takes the shares.
	 * @param IShare[]      $shares The page.
	 *
	 * @return bool True when the page was full, so the next one must be read.
	 */
	private function absorbPage(ShareGrantRun $run, array $shares): bool {
		if (empty($shares) === true) {
			return false;
		}

		foreach ($shares as $share) {
			$uuid = $this->shareAttributes()->objectUuidOf(share: $share);
			if ($uuid !== null) {
				$run->candidates[] = [$uuid, $share];
			}
		}

		return count($shares) >= self::PAGE_SIZE;
	}//end absorbPage()

	/**
	 * Read one page of one share type, or nothing when the read failed.
	 *
	 * @param ShareGrantRun $run  The manager, the caller and the share type.
	 * @param integer       $page Zero-based page number.
	 *
	 * @return IShare[] The shares, empty when the type must be skipped.
	 */
	private function readPage(ShareGrantRun $run, int $page): array {
		try {
			if ($run->issued === true) {
				// Only shares this caller initiated: not reshares of their
				// objects by others, which are those others' grants.
				return $run->manager->getSharesBy(
					$run->userId,
					$run->shareType,
					null,
					false,
					self::PAGE_SIZE,
					($page * self::PAGE_SIZE)
				);
			}

			return $run->manager->getSharedWith(
				$run->userId,
				$run->shareType,
				null,
				self::PAGE_SIZE,
				($page * self::PAGE_SIZE)
			);
		} catch (Throwable $e) {
			$this->warnUnreadableType(run: $run, error: $e);
			return [];
		}
	}//end readPage()

	/**
	 * Say that the shares of one type could not be read, so the type is skipped.
	 *
	 * @param ShareGrantRun $run   The run: its share type.
	 * @param Throwable     $error Why the read failed.
	 *
	 * @return void
	 */
	private function warnUnreadableType(ShareGrantRun $run, Throwable $error): void {
		$this->logger->warning(
			message: '[ObjectGrantResolver] Could not read shares for a type; skipping it',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'shareType' => $run->shareType,
				'exception' => $error->getMessage(),
			]
		);
	}//end warnUnreadableType()

	/**
	 * Grant each candidate share whose node is the folder stored for its object.
	 *
	 * @param ShareGrantRun $run The run whose candidates are checked and whose grant map takes them.
	 *
	 * @return void
	 */
	private function admitCandidates(ShareGrantRun $run): void {
		$this->storedFolderShares ??= new StoredFolderShares(logger: $this->logger, container: $this->container);
		foreach ($this->storedFolderShares->admitted(candidates: $run->candidates) as [$uuid, $share]) {
			$this->absorbShare(uuid: $uuid, share: $share, run: $run);
		}
	}//end admitCandidates()

	/**
	 * Add one share to the grant map for the object it was admitted on.
	 *
	 * @param string        $uuid  The object the share grants.
	 * @param IShare        $share The share.
	 * @param ShareGrantRun $run   The run whose grant map takes the share.
	 *
	 * @return void
	 */
	private function absorbShare(string $uuid, IShare $share, ShareGrantRun $run): void {
		// A caller may hold several grants on one object (directly and
		// through a group). The widest wins, which is how core itself
		// composes overlapping shares.
		$existing = ($run->granted[$uuid] ?? 0);
		$run->granted[$uuid] = ($existing | $share->getPermissions());

		// Extension verbs ride in IShare's attribute bag (ADR-010), not
		// in the permission integer, because core's bitmask has no room
		// for a verb it does not define. Unioned across overlapping
		// grants for the same reason the bitmask is.
		$verbs = $this->shareAttributes()->verbsOf(share: $share);
		if (empty($verbs) === false) {
			$this->verbs[$uuid] = array_values(
				array_unique(array_merge(($this->verbs[$uuid] ?? []), $verbs))
			);
		}

		// A grant may be marked as NOT INHERITABLE, and then it stops at
		// the object it was written on (ledger row 13.41). The default
		// is inheritable, because that is what every grant written
		// before this existed meant and silently changing them would
		// remove access nobody asked to remove.
		//
		// A single non-inheritable grant on an object is enough to hold
		// the object back, even where an overlapping grant says
		// nothing: the two together are an administrator who wrote
		// "not below here" once, and the widest-wins rule that composes
		// the BITMASK must not quietly overrule that.
		if ($this->shareAttributes()->inheritableOf(share: $share) === false) {
			$this->notInheritable[$uuid] = true;
		}
	}//end absorbShare()

	/**
	 * Whether a grant carries one EXTENSION verb for this caller.
	 *
	 * Core's bitmask has five verbs and OpenRegister has more concepts than
	 * that — `use` a credential, `run` a flow. ADR-010 puts those in the share's
	 * attribute bag rather than widening the RBAC vocabulary, and this is the
	 * read side of it.
	 *
	 * Deliberately SEPARATE from {@see isGranted()}. That method answers for the
	 * five core verbs and refuses everything else, which is what keeps the RBAC
	 * evaluator finite and reviewable. An extension verb is asked for by the
	 * endpoint that performs the action, and only there.
	 *
	 * @param GrantLookup $lookup The caller and the object.
	 * @param string      $verb   The extension verb, e.g. `use`.
	 *
	 * @return bool True when a grant to this caller carries that verb.
	 */
	#[\Override]
	public function grantCarriesVerb(GrantLookup $lookup, string $verb): bool {
		return $this->namesAnObject(objectUuid: $lookup->objectUuid) === true
			&& in_array($verb, $this->verbsHeldOn(userId: $lookup->userId, objectUuid: (string)$lookup->objectUuid), true);
	}//end grantCarriesVerb()

	/**
	 * The extension verbs a caller's grants carry on one object.
	 *
	 * @param string|null $userId The caller.
	 * @param string $objectUuid The object.
	 *
	 * @return string[] The verbs, empty when the object is not granted.
	 */
	private function verbsHeldOn(?string $userId, string $objectUuid): array {
		// Force the resolve — that is what populates the verb map.
		$granted = $this->grantedObjectUuids(userId: $userId);
		if (array_key_exists($objectUuid, $granted) === false) {
			return [];
		}

		return ($this->verbs[$objectUuid] ?? []);
	}//end verbsHeldOn()

	/**
	 * Whether this object's grant travels to its descendants.
	 *
	 * Read by the scopes surface beside the provenance, so an access review can
	 * say of every grant either where it came from or that it is explicitly
	 * local (ledger row 13.41).
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return bool True unless the grant is marked as local.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function isInheritable(string $objectUuid): bool {
		return (array_key_exists($objectUuid, $this->notInheritable) === false);
	}//end isInheritable()

	/**
	 * Resolve core's share manager lazily.
	 *
	 * Mirrors {@see \OCA\OpenRegister\Service\ShareLinkService::getShareManager()}:
	 * constructor-injecting `IManager` pulls the whole Files sharing stack into
	 * every construction of this class, including boot paths that never share
	 * anything.
	 *
	 * @return IManager|null The manager, or null when unreachable.
	 */
	private function shareManager(): ?IManager {
		try {
			$manager = $this->container->get(IManager::class);
			if (($manager instanceof IManager) === true) {
				return $manager;
			}

			return null;
		} catch (Throwable $e) {
			return null;
		}
	}//end shareManager()
}//end class
