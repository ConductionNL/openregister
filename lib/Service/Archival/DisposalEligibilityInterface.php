<?php

/**
 * DisposalEligibilityInterface: one role of RetentionServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\DisposalSweep;

/**
 * Which objects are due for disposal: scan for retention, list those eligible for destruction, anonymisation or transfer, and why one is refused.
 *
 * A role of {@see \OCA\OpenRegister\Service\RetentionServiceInterface}, which extends it.
 */
interface DisposalEligibilityInterface {

	/**
	 * Visit every object carrying a retention decision, wherever it lives.
	 *
	 * Delegates to {@see RetentionRowScanner}, which owns the whole question of
	 * WHERE a retention decision is stored: the per-schema magic tables and the
	 * legacy blob table both, paged, with a cap per run. Kept here because both
	 * archival background jobs already ask this service for the sweep.
	 *
	 * @param callable $accept     Predicate answering whether one object is a match.
	 * @param int|null $maxMatches Cap for this run; defaults to the scanner's own.
	 *
	 * @return array{objects: ObjectEntity[], scanned: int, truncated: bool} The matches,
	 *               how many rows were inspected, and whether the cap stopped the run.
	 *
	 * @psalm-param callable(ObjectEntity): bool $accept
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-generate-destruction-lists-via-a-background-job
	 */
	public function scanObjectsWithRetention(callable $accept, ?int $maxMatches = null): array;

	/**
	 * Find objects eligible for destruction.
	 *
	 * Objects whose appraisal is destroy, whose archiefactiedatum has passed,
	 * whose record state is still live, that are not immutable, carry no active
	 * legal hold, and are not already on a pending destruction list.
	 *
	 * @param array $excludeUuids UUIDs to exclude (already on pending lists)
	 *
	 * @return ObjectEntity[] Array of eligible objects
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function findEligibleForDestruction(array $excludeUuids = []): array;

	/**
	 * Find objects a destruction list should carry for anonymising: nominated anonymise, due, live, not held, not listed.
	 *
	 * @param array $excludeUuids UUIDs to exclude (already on pending lists)
	 *
	 * @return ObjectEntity[] Array of eligible objects
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-is-an-archival-action-a-result-type-can-choose-req-aao-001
	 */
	public function findEligibleForAnonymisation(array $excludeUuids = []): array;

	/**
	 * Find objects eligible for transfer to an e-Depot.
	 *
	 * Objects whose appraisal is retain-permanently, whose archiefactiedatum has
	 * passed, whose record state is not already transferred or destroyed, that
	 * carry no active legal hold, and are not already on an active transfer
	 * list.
	 *
	 * @param array $excludeUuids UUIDs to exclude (already on active transfer lists)
	 *
	 * @return ObjectEntity[] Array of eligible objects
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 */
	public function findEligibleForTransfer(array $excludeUuids = []): array;

	/**
	 * The first destruction rule that refuses one object, or null when none does.
	 *
	 * The one rule, read by the daily sweep (through isEligibleForDestruction())
	 * and by an app that asks for a list of its own (DestructionListCreator),
	 * so the two cannot drift apart.
	 *
	 * @param ObjectEntity  $object The object to judge.
	 * @param DisposalSweep $sweep  Today (as Y-m-d) and the UUIDs already on a pending destruction list.
	 *
	 * @return string|null One of the REFUSAL_* reasons, or null when the object may be destroyed.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) One rule per branch; collapsing
	 *              them would hide which rule rejected an object.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function destructionRefusalIn(ObjectEntity $object, DisposalSweep $sweep): ?string;
}//end interface
