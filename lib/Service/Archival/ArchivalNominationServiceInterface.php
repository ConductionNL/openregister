<?php

/**
 * ArchivalNominationServiceInterface: what callers outside the component use of ArchivalNominationService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * The archival nomination the archival endpoints run, and the statuses it answers with.
 *
 * Declares only what callers outside the component use; the rest of the
 * class stays its own.
 */
interface ArchivalNominationServiceInterface {

	/**
	 * The nomination was derived and written.
	 */
	public const STATUS_NOMINATED = 'nominated';

	/**
	 * Nothing could decide this record's archival future. Reported, never silent.
	 */
	public const STATUS_UNNOMINATABLE = 'unnominatable';

	/**
	 * The schema does not ask for archiving at all.
	 */
	public const STATUS_NOT_APPLICABLE = 'not_applicable';

	/**
	 * Derive this object's archival future and write it down.
	 *
	 * The object is mutated and returned; persisting it is the caller's job, so
	 * a nomination taken during a write joins that write rather than racing it.
	 *
	 * The trigger written on the block is `closure`: the record reached the end of its business use.
	 *
	 * @param ObjectEntity $object The record whose business use has ended.
	 * @param Schema       $schema Its schema, holding the archive block.
	 *
	 * @return array<string, mixed> The nomination block that was written.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function nominate(ObjectEntity $object, Schema $schema): array;

	/**
	 * Derive this object's archival future again, on request, and write it down.
	 *
	 * The trigger written on the block is `recompute`, with who asked and why.
	 *
	 * @param NominationRecompute $request The record, its schema (holding the archive block), who asked and why.
	 *
	 * @return array<string, mixed> The nomination block that was written.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function recompute(NominationRecompute $request): array;

	/**
	 * Give one record its own selectielijst category, then derive its nomination again.
	 *
	 * The trigger written on the block is `reclassify`, with who asked and why.
	 * A null category removes an earlier assignment.
	 *
	 * @param NominationRecompute $request        The record, its schema, who asked and why.
	 * @param string|null         $classification The category to assign, or null to remove the assignment.
	 *
	 * @return array<string, mixed> The nomination block that was written.
	 *
	 * @throws \OCA\OpenRegister\Exception\ValidationException When the category matches no selectielijst row.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function reclassify(NominationRecompute $request, ?string $classification): array;
	/**
	 * Whether the lifecycle value the object just reached is one its schema calls an end.
	 *
	 * @param Schema $schema The object's schema.
	 * @param string $state  The lifecycle value the object just reached.
	 *
	 * @return bool True when the schema calls this state an end.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function isTerminalState(Schema $schema, string $state): bool;
}//end interface
