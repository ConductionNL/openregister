<?php

/**
 * OpenRegister Disposal State Rules
 *
 * The disposal rules read from a record's state: frozen, held, already listed, transferable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\DisposalSweep;

/**
 * The rules on a record's own state that keep it off a destruction or transfer list.
 *
 * Moved out of RetentionService, which keeps the public questions
 * (validateNotImmutable(), destructionRefusalIn(), findEligibleForTransfer()).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class DisposalStateRules {

	/**
	 * Why a destruction rule on the record's state refused it.
	 */
	public const REFUSAL_FROZEN = 'record_frozen';
	public const REFUSAL_LEGAL_HOLD = 'legal_hold';
	public const REFUSAL_ALREADY_LISTED = 'already_on_a_list';

	/**
	 * Constructor.
	 *
	 * @param RetentionBlockRules $blockRules The disposal rules read from a retention block alone.
	 */
	public function __construct(
		private readonly RetentionBlockRules $blockRules,
	) {
	}//end __construct()

	/**
	 * The error code of a record in an immutable archival status, or null when it is mutable.
	 *
	 * @param ObjectEntity $object The object to check
	 *
	 * @return string|null OBJECT_DESTROYED, OBJECT_TRANSFERRED or null
	 *
	 * @spec exclude Archival-status immutability guard, moved from RetentionService::validateNotImmutable().
	 */
	public function immutableCode(ObjectEntity $object): ?string {
		$status = (($object->getRetention() ?? [])['archiefstatus'] ?? null);

		// Both spellings of both states. An install that has not written a
		// record since the vocabulary landed still holds the Dutch one, and a
		// guard that stopped recognising `overgebracht` would unlock every
		// transferred record it has.
		if (in_array($status, RecordState::DESTROYED_ALIASES, true) === true) {
			return 'OBJECT_DESTROYED';
		}

		if (in_array($status, RecordState::TRANSFERRED_ALIASES, true) === true) {
			return 'OBJECT_TRANSFERRED';
		}

		return null;
	}//end immutableCode()

	/**
	 * The first rule on the object's state that refuses destruction.
	 *
	 * @param ObjectEntity $object       The object to judge.
	 * @param array        $excludeUuids UUIDs already on a pending destruction list.
	 *
	 * @return string|null REFUSAL_FROZEN, REFUSAL_LEGAL_HOLD, REFUSAL_ALREADY_LISTED, or null.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function destructionRefusal(ObjectEntity $object, array $excludeUuids): ?string {
		// Skip objects in an immutable archival status (destroyed, transferred).
		//
		// ⚠️ THIS IS A BELT OVER BRACES AND NO TEST CAN REDDEN ON IT ALONE: every
		// spelling immutableCode() rejects is already outside ACTIVE_ALIASES, so
		// the retention-block check has excluded the object first. It is kept,
		// and its redundancy named rather than quietly relied on, because the
		// live-state list is the thing most likely to grow: the day a new state
		// counts as live, this line is what stops a transferred record being
		// swept while nobody is looking at this method.
		if ($this->immutableCode(object: $object) !== null) {
			return self::REFUSAL_FROZEN;
		}

		if (((($object->getRetention() ?? [])['legalHold'] ?? [])['active'] ?? false) === true) {
			return self::REFUSAL_LEGAL_HOLD;
		}

		if (in_array($object->getUuid(), $excludeUuids, true) === true) {
			return self::REFUSAL_ALREADY_LISTED;
		}

		return null;
	}//end destructionRefusal()

	/**
	 * Decide whether one object is eligible for e-Depot transfer today.
	 *
	 * A record already transferred has nothing left to hand over and a
	 * destroyed one no longer exists, so both are excluded by state rather than
	 * by requiring the state to be live: a semi-static record is exactly the one
	 * an archivist expects to see on a transfer list.
	 *
	 * @param ObjectEntity  $object The object to judge.
	 * @param DisposalSweep $sweep  Today, and the UUIDs already on an active transfer list.
	 *
	 * @return bool True when every transfer rule is satisfied.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 */
	public function transferable(ObjectEntity $object, DisposalSweep $sweep): bool {
		$retention = ($object->getRetention() ?? []);

		// Every spelling that means keep forever: `bewaren` from a ZGW
		// resultaattype, `blijvend_bewaren` from MDTO and the selectielijst.
		if (in_array(($retention['archiefnominatie'] ?? ''), Appraisal::RETAIN_PERMANENTLY_ALIASES, true) === false) {
			return false;
		}

		// Only an EXPLICIT transferred or destroyed state excludes. An absent,
		// null or empty state means nothing has happened to this record yet,
		// which is exactly the record an archivist expects to see on a transfer
		// list; see {@see RetentionBlockRules::isLive()} for the measurement behind that.
		if (in_array(($retention['archiefstatus'] ?? ''), RecordState::IMMUTABLE_ALIASES, true) === true) {
			return false;
		}

		if ($this->blockRules->isDueAndNotHeld(retention: $retention, today: $sweep->today) === false) {
			return false;
		}

		return (in_array($object->getUuid(), $sweep->excludeUuids, true) === false);
	}//end transferable()
}//end class
