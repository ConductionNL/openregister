<?php

/**
 * Post-commit arming and report of one ensure call.
 *
 * Arms the timers of the active items and reports what the object holds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

use DateTimeImmutable;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;

/**
 * Arms the deadlines after the ensure commit and builds the result.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */
final class CasePlanEnsureArming {

	/**
	 * Constructor.
	 *
	 * @param CasePlanItemTimers|null $timers Arms the due and expiry timers of an item ensured as active.
	 */
	public function __construct(
		private readonly ?CasePlanItemTimers $timers = null,
	) {

	}//end __construct()

	/**
	 * After the commit: arm the timers and report what the object now holds.
	 *
	 * An item inserted in a state it carries goes through no state machine, so
	 * no `CaseItemTransitionedEvent` reaches the timer listener, and an
	 * item that is active with a `dueAt` or `expiresAt` (a statutory one
	 * above all) would never get its timer. Done after the commit, like the
	 * listener: a refused arm is logged and, for a statutory expiry, marked
	 * for the re-arm pass, and never undoes the ensure. An item that already
	 * existed and is active was armed when it became active, unless that arm
	 * failed earlier and a resumed ensure is the only thing that looks at it
	 * again: its statutory expiry is marked, and the re-arm pass arms it or
	 * drops the marker when a timer is already running.
	 *
	 * @param CaseEnsureRun $run The anchoring object, the ensuring identity and what the write did.
	 * @param array<int, CaseItem> $rows What the object now holds.
	 *
	 * @return array{created: array<int, string>, existing: array<int, string>, items: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	public function settle(CaseEnsureRun $run, array $rows): array {
		$created = $run->created;
		$active = array_filter($rows, static fn (CaseItem $row): bool => $row->getState() === CaseItem::STATE_ACTIVE);
		$isNew = static fn (CaseItem $row): bool => in_array((string)$row->getItemKey(), $created, true);
		$this->armEntered(rows: array_filter($active, $isNew), actor: (string)$run->insertion->actor);
		$this->markStatutory(rows: array_filter($active, static fn (CaseItem $row): bool => $isNew($row) === false));

		return [
			'created' => $created,
			'existing' => $run->kept,
			'items' => array_map(static fn (CaseItem $row): array => $row->jsonSerialize(), $rows),
		];
	}//end settle()

	/**
	 * Arm the deadlines of the active items this call created.
	 *
	 * @param array<int, CaseItem> $rows The active rows this call created.
	 * @param string $actor The ensuring identity.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private function armEntered(array $rows, string $actor): void {
		foreach ($rows as $row) {
			$this->timers?->onEntered(item: $row, act: new FlowTimerAct(actor: $actor, now: new DateTimeImmutable()));
		}
	}//end armEntered()

	/**
	 * Mark the statutory expiry of the active items that already existed, for the re-arm pass.
	 *
	 * @param array<int, CaseItem> $rows The active rows that already existed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private function markStatutory(array $rows): void {
		foreach ($rows as $row) {
			$this->timers?->markIfStatutory(item: $row);
		}
	}//end markStatutory()

}//end class
