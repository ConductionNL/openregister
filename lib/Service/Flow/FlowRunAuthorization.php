<?php

/**
 * May this principal run THIS flow — asked in one place, by every run path.
 *
 * 🔴 THE CONTROL WAS DECLARED WHERE NOTHING READS IT. `flow_register.json`
 * declares `scope: private` on the `flow` schema, and a reader takes from that
 * what `ObjectScopeResolver` means: owner, administrators and invited
 * principals only. But flows live in the native `openregister_flows` table —
 * `MigrateRegisterFlowsToTable` drained the register into it precisely because
 * "every subsystem reads the table; nothing reads the register" — so the
 * declaration governs a store the run path never touches. A control that is
 * declared where nothing reads it is worse than an absent one, because it
 * reports success.
 *
 * What was actually protecting a run: `flow.run`, seeded `@authenticated`, plus
 * an organisation check. On the single-organisation instance that is the common
 * case, that is **any signed-in user running any flow**. `FlowRunController`'s
 * own docblock says so in those words (or#3643) and answers it for `test()`
 * alone; `retry()` and the MCP tool required neither.
 *
 * 🔑 A SHARE IS THE BAR, NOT A RIGHT (Ruben, 5 Dec 2026). Running a flow
 * that is not yours takes a `run` share on it (shared-credentials-and-flows,
 * group 6); `flow.update` used to be the bar and let every editor run every
 * flow. The upgrade shares each existing flow with exactly the groups that
 * held `flow.update` (run) and `flow.read` (read), so nobody lost a flow.
 *
 * 🔴 AND AN UNOWNED FLOW IS REFUSED TO EVERYONE. `Flow::canDispatch()` already
 * returns false for one: an imported flow arrives inert on purpose and adoption
 * is the deliberate act that makes it somebody's. A run request against it can
 * only fail — except on `test()`, which executes synchronously and would run
 * it. Refusing at the door makes every path agree with the engine.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/flow-runs-honour-their-declaration/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowViewer;
use OCP\IUser;
use Throwable;

/**
 * The one per-flow run decision.
 *
 * @spec openspec/changes/flow-runs-honour-their-declaration/specs/flow-engine/spec.md
 */
class FlowRunAuthorization implements FlowRunAuthorizationInterface {

	/**
	 * The right that lets a caller adopt (and so see) a flow nobody owns yet.
	 *
	 * @var string
	 */
	public const RIGHT = 'flow.update';

	/**
	 * Refused: the flow belongs to nobody, so the engine would not dispatch it.
	 *
	 * @var string
	 */
	public const NO_OWNER = 'no-owner';

	/**
	 * Refused: the caller neither owns it nor may edit flows.
	 *
	 * @var string
	 */
	public const NOT_YOURS = 'not-yours';

	/**
	 * Refused: the decision could not be made at all.
	 *
	 * @var string
	 */
	public const UNDECIDABLE = 'undecidable';

	/**
	 * Allowed.
	 *
	 * @var string
	 */
	public const ALLOWED = 'allowed';

	/**
	 * Constructor.
	 *
	 * @param FlowAccess|null $access The rights matrix; absent means undecidable.
	 */
	public function __construct(
		private readonly ?FlowAccess $access = null,
	) {
	}//end __construct()

	/**
	 * Why this caller may not run this flow, or {@see self::ALLOWED}.
	 *
	 * Returns a REASON rather than a boolean, because the four refusals want
	 * four different messages: "sign in", "nobody owns this flow yet", "this is
	 * not yours", and "this instance cannot decide". Collapsing them to false
	 * would send three of those callers to the wrong place.
	 *
	 * @param Flow|null $flow The flow being run.
	 *
	 * @return string The verdict.
	 *
	 * @spec openspec/changes/flow-runs-honour-their-declaration/specs/flow-engine/spec.md
	 */
	public function verdictFor(?Flow $flow): string {
		if ($this->access === null || $flow === null) {
			// No way to decide is a refusal, never an allow. Same posture as
			// the existing guards on this subsystem.
			return self::UNDECIDABLE;
		}

		$user = $this->signedInUser(access: $this->access);
		if (is_string($user) === true) {
			return $user;
		}

		return $this->verdictForSignedIn(user: $user, flow: $flow);
	}//end verdictFor()

	/**
	 * The verdict for a signed-in caller: an unowned flow is refused before anything else.
	 *
	 * @param IUser $user The signed-in user.
	 * @param Flow  $flow The flow being run.
	 *
	 * @return string The verdict.
	 */
	private function verdictForSignedIn(IUser $user, Flow $flow): string {
		// 🔴 THE UNOWNED CHECK COMES BEFORE THE ADMIN BYPASS, and the order is
		// the whole of it. An unowned flow must be refused even to an
		// administrator, because the engine will not dispatch one either —
		// letting an admin through would give them a run that can only fail,
		// and on `test()`, which executes synchronously, a run of a flow
		// nobody has taken responsibility for. It also stops an empty owner
		// string matching an empty uid further down.
		$owner = trim((string)$flow->getOwner());
		if ($owner === '') {
			return self::NO_OWNER;
		}

		return $this->verdictForOwnedFlow(owner: $owner, user: $user, flow: $flow);
	}//end verdictForSignedIn()

	/**
	 * The signed-in user, or the verdict when there is none (NO_SESSION) or it cannot be told (UNDECIDABLE).
	 *
	 * @param FlowAccess $access The access seam.
	 *
	 * @return IUser|string The user, or the verdict.
	 */
	private function signedInUser(FlowAccess $access): IUser|string {
		try {
			$user = $access->currentUser();
		} catch (Throwable $e) {
			return self::UNDECIDABLE;
		}

		if ($user === null) {
			return self::NO_SESSION;
		}

		return $user;
	}//end signedInUser()

	/**
	 * The verdict once the flow is known to have an owner and a caller.
	 *
	 * The three ways in stay in their order: administrator, then the owner
	 * themselves, then a `run` share (Ruben, 5 Dec 2026: reading and running a
	 * flow belong to its owner and whoever it is shared with; administrators
	 * keep access). Each lookup that throws is UNDECIDABLE rather than a
	 * refusal with a reason, because a check that could not run has not
	 * decided anything.
	 *
	 * @param string $owner The flow's owner uid, already trimmed and non-empty.
	 * @param IUser  $user  The signed-in caller.
	 * @param Flow   $flow  The flow, for its share list.
	 *
	 * @return string The verdict.
	 *
	 * @spec openspec/changes/flow-runs-honour-their-declaration/specs/flow-engine/spec.md
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	private function verdictForOwnedFlow(string $owner, IUser $user, Flow $flow): string {
		$adminVerdict = $this->adminVerdict();
		if ($adminVerdict !== null) {
			return $adminVerdict;
		}

		if ($owner === $user->getUID()) {
			return self::ALLOWED;
		}

		return $this->shareVerdict(user: $user, flow: $flow);
	}//end verdictForOwnedFlow()

	/**
	 * ALLOWED for an administrator, UNDECIDABLE when that cannot be told, else null.
	 *
	 * @return string|null The verdict, or null to keep deciding.
	 */
	private function adminVerdict(): ?string {
		try {
			if ($this->access->callerIsAdmin() === true) {
				return self::ALLOWED;
			}
		} catch (Throwable $e) {
			return self::UNDECIDABLE;
		}

		return null;
	}//end adminVerdict()

	/**
	 * ALLOWED when the flow is shared with the caller to run, UNDECIDABLE when that cannot be told.
	 *
	 * A `read` share is visibility only and is refused here: `run` is not an
	 * object RBAC verb, so this is the one place it is enforced (design D10).
	 *
	 * @param IUser $user The caller, not the flow's owner.
	 * @param Flow  $flow The flow.
	 *
	 * @return string The verdict.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	private function shareVerdict(IUser $user, Flow $flow): string {
		try {
			$groups = $this->access->groupIdsOf(user: $user);
		} catch (Throwable $e) {
			return self::UNDECIDABLE;
		}

		$viewer = new FlowViewer(uid: $user->getUID(), groupIds: $groups, seesUnowned: false);
		if ($viewer->mayRun(flow: $flow) === true) {
			return self::ALLOWED;
		}

		return self::NOT_YOURS;
	}//end shareVerdict()

	/**
	 * The visibility rule for the calling user, or null for an administrator.
	 *
	 * Fails CLOSED: no way to tell who is asking yields a viewer that sees
	 * nothing, never a missing restriction.
	 *
	 * @return FlowViewer|null The caller's viewer; null means every flow.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public function viewer(): ?FlowViewer {
		if ($this->access === null) {
			return self::nobody();
		}

		try {
			return $this->viewerOf(access: $this->access, user: $this->access->currentUser());
		} catch (Throwable $e) {
			return self::nobody();
		}
	}//end viewer()

	/**
	 * The viewer that sees nothing: no uid, no groups, no unowned flows.
	 *
	 * @return FlowViewer
	 */
	private static function nobody(): FlowViewer {
		return new FlowViewer(uid: '', groupIds: [], seesUnowned: false);
	}//end nobody()

	/**
	 * The viewer of a signed-in caller: null (every flow) for an administrator, else their uid, groups and right.
	 *
	 * @param FlowAccess $access The access seam.
	 * @param IUser|null $user   The signed-in user, or null.
	 *
	 * @return FlowViewer|null
	 */
	private function viewerOf(FlowAccess $access, ?IUser $user): ?FlowViewer {
		if ($user === null) {
			return self::nobody();
		}

		if ($access->callerIsAdmin() === true) {
			return null;
		}

		return new FlowViewer(
			uid: $user->getUID(),
			groupIds: $access->groupIdsOf(user: $user),
			seesUnowned: $access->may(user: $user, action: self::RIGHT)
		);
	}//end viewerOf()

	/**
	 * Whether this caller may run this flow.
	 *
	 * @param Flow|null $flow The flow.
	 *
	 * @return bool True when they may.
	 *
	 * @spec openspec/changes/flow-runs-honour-their-declaration/specs/flow-engine/spec.md
	 */
	public function mayRun(?Flow $flow): bool {
		return ($this->verdictFor(flow: $flow) === self::ALLOWED);
	}//end mayRun()

	/**
	 * The sentence a refused caller reads.
	 *
	 * @param string $verdict The verdict.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/changes/flow-runs-honour-their-declaration/specs/flow-engine/spec.md
	 */
	public function messageFor(string $verdict): string {
		if ($verdict === self::NO_SESSION) {
			return 'Running a flow needs a signed-in user.';
		}

		if ($verdict === self::NO_OWNER) {
			return 'This flow has no owner, so it cannot run. Adopt it first.';
		}

		if ($verdict === self::NOT_YOURS) {
			return 'This flow is not yours and is not shared with you to run.';
		}

		if ($verdict === self::UNDECIDABLE) {
			return 'Flow authorization is unavailable, so the run is refused.';
		}

		return '';
	}//end messageFor()
}//end class
