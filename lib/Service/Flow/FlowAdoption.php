<?php

/**
 * Makes the calling user a flow's owner: the adoption seam.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use Psr\Log\LoggerInterface;

/**
 * Adopts a flow for the caller: the owner is always the caller, a flow owned
 * by another user is refused rather than taken over, adopting one's own flow
 * is idempotent, and an adoption is logged at info level.
 *
 * @spec openspec/specs/flow-storage/spec.md
 */
class FlowAdoption {

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $mapper The flow table.
	 * @param LoggerInterface     $logger Where the adoption is audited.
	 */
	public function __construct(
		private readonly FlowMapperInterface $mapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Make the user the flow's owner.
	 *
	 * @param Flow        $flow The flow to adopt, already loaded through find().
	 * @param string|null $uid  The calling user, or null without a session.
	 *
	 * @return Flow The stored flow, now owned by the caller.
	 *
	 * @throws FlowAdoptionRefused When there is no acting user, or the flow already belongs to someone else.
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
		$stored = $this->mapper->update($flow);
		$this->logAdoption(stored: $stored, uid: $uid);

		return $stored;
	}//end adopt()

	/**
	 * The adopting user; refused without one, since adoption makes the CALLER the owner.
	 *
	 * @param string|null $uid The calling user, or null without a session.
	 *
	 * @return string The user id.
	 *
	 * @throws FlowAdoptionRefused When there is no acting user.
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
		$this->logger->info(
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
