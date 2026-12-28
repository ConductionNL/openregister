<?php

/**
 * OpenRegister Handoff Aggregate Status
 *
 * The delivery status an aggregate handoff writes back to each member: `pending` before the payload is
 * sent, then `synced` or `failed` by the receiver's answer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

/**
 * Plans the per-member status write-back of an aggregate handoff.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
 */
final class HandoffAggregateStatus {

	public const PENDING = 'pending';
	public const SYNCED  = 'synced';
	public const FAILED  = 'failed';

	/**
	 * The status for a delivery outcome.
	 *
	 * @param bool|null $accepted True when the receiver accepted, false when it refused or was unreachable, null before sending.
	 *
	 * @return string One of the three status values.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
	 */
	public function statusFor(?bool $accepted): string {
		if ($accepted === null) {
			return self::PENDING;
		}

		if ($accepted === true) {
			return self::SYNCED;
		}

		return self::FAILED;

	}//end statusFor()

	/**
	 * The updates to write: member id to `{statusField: status}`.
	 *
	 * @param HandoffAggregate $aggregate The aggregate block.
	 * @param list<string>     $memberIds The group's members.
	 * @param bool|null        $accepted  The outcome, as in {@see statusFor()}.
	 *
	 * @return array<string, array<string, string>> Empty when the block declares no status field.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
	 */
	public function updates(HandoffAggregate $aggregate, array $memberIds, ?bool $accepted): array {
		if ($aggregate->statusField === null) {
			return [];
		}

		$status  = $this->statusFor(accepted: $accepted);
		$updates = [];
		foreach ($memberIds as $memberId) {
			$updates[$memberId] = [$aggregate->statusField => $status];
		}

		return $updates;

	}//end updates()
}//end class
