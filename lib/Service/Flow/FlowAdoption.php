<?php

/**
 * FlowAdoption
 *
 * Adoption of an ownerless flow for {@see FlowService::adopt()}: the acting
 * user becomes its owner. A flow that already belongs to someone else is
 * refused, because adoption is not a takeover; adopting your own flow again
 * changes nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;

/**
 * Makes the acting user the owner of an ownerless flow.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
final class FlowAdoption {

	/**
	 * Constructor.
	 *
	 * @param FlowDefinitionStore $definitions The flow table.
	 * @param FlowServicePlatform $platform    The log.
	 */
	public function __construct(
		private readonly FlowDefinitionStore $definitions,
		private readonly FlowServicePlatform $platform,
	) {
	}//end __construct()

	/**
	 * Make the CALLING user the flow's owner — the adoption seam.
	 *
	 * An imported flow deliberately arrives `enabled=false, owner=null`
	 * ({@see \OCA\OpenRegister\Listener\SchemaFlowImportListener}): a schema
	 * save is not a person volunteering to run a graph, and
	 * `Flow::canDispatch()` fails closed on the missing owner. That design is
	 * right — but until this method existed it had no counterpart: `owner` is
	 * not among `applyEditableFields()`'s allowlist (correctly, so a payload
	 * cannot hand a flow to an arbitrary uid), no occ command sets it, and the
	 * only route from "shipped" to "runnable" on a live instance was raw SQL.
	 * "Inert until somebody makes it theirs" needs a deliberate act to exist.
	 *
	 * The owner is ALWAYS the caller, never a uid from a request body —
	 * adoption is a volunteering, and volunteering somebody else defeats the
	 * reason ownership exists. A flow already owned by another user is refused
	 * rather than taken over: a silent takeover would re-point whose identity
	 * existing subscriptions run as, which is the exact move the import path
	 * refuses on upgrade. Adopting a flow one already owns is idempotent.
	 *
	 * Enabling stays SEPARATE, deliberately: publishing answers "which graph",
	 * adoption answers "whose identity", enabling answers "may it run" — and
	 * collapsing the last two would make viewing a shipped flow's checkbox a
	 * consent to run it.
	 *
	 * The adoption is audited out loud (who, which flow, when) at info level:
	 * an ownership change is the fact an operator reads back after a run did
	 * something surprising.
	 *
	 * @param Flow        $flow The flow to adopt — already loaded through `find()`,
	 *                          so the organisation guard has been applied.
	 * @param string|null $uid  The acting user, null when nobody is signed in.
	 *
	 * @return Flow The stored flow, now owned by the caller.
	 *
	 * @throws FlowAdoptionRefused When there is no acting user, or the flow
	 *                             already belongs to someone else.
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	public function adopt(Flow $flow, ?string $uid): Flow {
		$uid = self::actingUser(uid: $uid);
		if ($this->alreadyAdoptedBy(flow: $flow, uid: $uid) === true) {
			return $flow;
		}

		$flow->setOwner($uid);
		$flow->setUpdated(new DateTime());
		$stored = $this->definitions->mapper->update($flow);
		$this->logAdoption(stored: $stored, uid: $uid);

		return $stored;
	}//end adopt()

	/**
	 * The signed-in user who adopts the flow; adopting makes them its owner, so there must be one.
	 *
	 * @param string|null $uid The acting user's id, or null when nobody is signed in.
	 *
	 * @return string The acting user's id.
	 *
	 * @throws FlowAdoptionRefused When nobody is signed in.
	 */
	private static function actingUser(?string $uid): string {
		if ($uid === null) {
			throw new FlowAdoptionRefused(
				reason: FlowAdoptionRefused::REASON_NO_ACTING_USER,
				message: 'Adopting a flow makes YOU its owner, so it needs a signed-in user.'
			);
		}

		return $uid;
	}//end actingUser()

	/**
	 * Whether the flow already belongs to this user; refused when it belongs to someone else.
	 *
	 * @param Flow   $flow The flow to adopt.
	 * @param string $uid  The adopting user.
	 *
	 * @return bool True when it is already theirs, false when it has no owner.
	 *
	 * @throws FlowAdoptionRefused When another user owns it.
	 */
	private function alreadyAdoptedBy(Flow $flow, string $uid): bool {
		$current = trim((string)($flow->getOwner() ?? ''));
		if ($current === '' || $current === $uid) {
			return $current === $uid;
		}

		throw new FlowAdoptionRefused(
			reason: FlowAdoptionRefused::REASON_ALREADY_OWNED,
			message: sprintf('This flow already belongs to "%s". Adoption is not a takeover.', $current)
		);
	}//end alreadyAdoptedBy()

	/**
	 * Audit an adoption out loud: who, which flow.
	 *
	 * @param Flow   $stored The adopted flow as stored.
	 * @param string $uid    The new owner.
	 *
	 * @return void
	 */
	private function logAdoption(Flow $stored, string $uid): void {
		$this->platform->logger->info(
			message: '[FlowService] Flow "' . (string)$stored->getUuid() . '" ("' . (string)$stored->getName()
				. '", app "' . (string)$stored->getApp() . '") was ADOPTED by "' . $uid
				. '": it now has an owner and will dispatch once enabled.',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'flow' => (string)$stored->getUuid(),
				'adoptedBy' => $uid,
				'previousOwner' => null,
			]
		);
	}//end logAdoption()
}//end class
